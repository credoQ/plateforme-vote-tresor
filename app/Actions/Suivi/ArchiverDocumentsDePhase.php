<?php

namespace App\Actions\Suivi;

use App\Actions\Documents\LienVerification;
use App\Actions\Documents\LignesExport;
use App\Actions\Documents\TableauPdf;
use App\Actions\Scrutins\DecouperCirconscriptions;
use App\Jobs\Suivi\PreparerArchivePhase;
use App\Models\Export;
use App\Models\Phase;
use App\Models\Scrutin;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Archive ZIP des documents d'une phase, un PDF par scrutin (module 08) :
 * - listes électorales : la liste de chaque scrutin, et, dans un dossier à part, les agents de chaque zone de vote
 *   sans scrutin (aucune femme en service, R22) ;
 * - candidates : la liste des candidates de chaque scrutin.
 *
 * Un PDF de scrutin porte le QR code de vérification en ligne. L'archive se prépare en file d'attente, par paquets,
 * et rejoint « Mes exports » de son auteur (PreparerExports) : téléchargeable deux heures, puis supprimée.
 */
class ArchiverDocumentsDePhase
{
    /**
     * @var array<string, string>
     */
    public const TYPES = [Export::LISTES => 'Listes électorales', Export::CANDIDATES => 'Candidates'];

    public const PAQUET = 10;

    public function __construct(
        private DecouperCirconscriptions $decouper,
        private LignesExport $lignesExport,
        private TableauPdf $tableauPdf,
        private LienVerification $lien,
        private PreparerExports $exports,
    ) {}

    /**
     * Lance la préparation de l'archive.
     *
     * @return int Nombre de documents à préparer (0 : la phase n'a pas encore de scrutin, rien n'est lancé).
     */
    public function lancer(User $auteur, Phase $phase, string $type): int
    {
        if (! isset(self::TYPES[$type])) {
            throw new InvalidArgumentException("Type d'archive inconnu : {$type}.");
        }

        $plan = $this->plan($phase, $type);
        if ($plan === []) {
            return 0;
        }

        $export = $this->exports->creer(
            $auteur,
            $type,
            self::TYPES[$type].' · '.$phase->libelle.' '.$phase->edition->annee,
            ($type === Export::LISTES ? 'listes-electorales' : 'candidates').'-'.Str::slug($phase->libelle).'-'.$phase->edition->annee.'.zip',
            count($plan),
            $phase,
        );

        PreparerArchivePhase::dispatch($export->id, $type, $plan);

        return count($plan);
    }

    /**
     * Dernière archive de ce type de l'auteur pour la phase, à suivre sur l'écran qui l'a lancée.
     */
    public function derniere(int $auteur, Phase $phase, string $type): ?Export
    {
        return $this->exports->derniere($auteur, $type, $phase);
    }

    /**
     * Prépare un paquet de documents (tâche PreparerArchivePhase), puis assemble l'archive après le dernier.
     *
     * @param  list<array{scrutin: int|null, libelle: string, structures: list<int>, chemin: string}>  $plan
     * @return int|null Position du paquet suivant, ou null quand l'archive est terminée ou abandonnée.
     */
    public function traiterPaquet(int $exportId, string $type, array $plan, int $position): ?int
    {
        $export = $this->exports->attendue($exportId);
        if ($export === null) {
            return null;
        }

        $phase = $export->phase()->with('edition')->firstOrFail();
        $edition = now();
        foreach (array_slice($plan, $position, self::PAQUET) as $document) {
            $this->exports->ecrire($export, $document['chemin'], $this->pdf($phase, $type, $document, $edition, $export->auteur?->name));
        }

        $suivante = $position + self::PAQUET;
        if ($suivante < count($plan)) {
            $this->exports->avancer($export, $suivante);

            return $suivante;
        }

        $this->exports->terminer($export);

        return null;
    }

    /**
     * Documents de l'archive : un par scrutin, puis, pour les listes, un par zone de vote sans scrutin qui compte des
     * agents en service à la date de gel. Rien tant que la phase n'a pas de scrutin.
     *
     * @return list<array{scrutin: int|null, libelle: string, structures: list<int>, chemin: string}>
     */
    private function plan(Phase $phase, string $type): array
    {
        $scrutins = $phase->scrutins()->orderBy('code')->get(['id', 'code', 'libelle']);
        if ($scrutins->isEmpty()) {
            return [];
        }

        $plan = $scrutins->map(fn (Scrutin $scrutin): array => [
            'scrutin' => $scrutin->id,
            'libelle' => $scrutin->libelle,
            'structures' => [],
            'chemin' => 'Scrutins/'.$this->nomDeFichier($scrutin->code.' - '.$scrutin->libelle),
        ])->all();

        if ($type === Export::LISTES) {
            $gel = $phase->edition->dateDeReference();
            foreach ($this->decouper->handle($phase)->except($scrutins->pluck('code')->all()) as $zone) {
                if ($this->lignesExport->agentsDeLaZone($zone['structures'], $gel)['lignes'] !== []) {
                    $plan[] = [
                        'scrutin' => null,
                        'libelle' => $zone['libelle'],
                        'structures' => $zone['structures'],
                        'chemin' => 'Zones sans scrutin/'.$this->nomDeFichier($zone['code'].' - '.$zone['libelle']),
                    ];
                }
            }
        }

        return $plan;
    }

    /**
     * @param  array{scrutin: int|null, libelle: string, structures: list<int>, chemin: string}  $document
     */
    private function pdf(Phase $phase, string $type, array $document, CarbonInterface $edition, ?string $editePar): string
    {
        if ($document['scrutin'] === null) {
            ['entete' => $entete, 'lignes' => $lignes] = $this->lignesExport->agentsDeLaZone($document['structures'], $phase->edition->dateDeReference());

            return $this->tableauPdf->handle('Agents d’une zone de vote sans scrutin', $phase->libelle.' · '.$document['libelle'], $entete, $lignes, $edition, $editePar);
        }

        $scrutin = Scrutin::findOrFail($document['scrutin']);
        ['entete' => $entete, 'lignes' => $lignes] = $type === Export::LISTES ? $this->lignesExport->listeElectorale($scrutin) : $this->lignesExport->candidates($scrutin);
        $verification = $this->lien->export($type === Export::LISTES ? 'liste' : 'candidates', $scrutin, $this->lignesExport->empreinte($lignes), count($lignes), $edition);

        return $this->tableauPdf->handle($type === Export::LISTES ? 'Liste électorale' : 'Liste des candidates', $phase->libelle.' · '.$scrutin->libelle, $entete, $lignes, $edition, $editePar, $verification);
    }

    private function nomDeFichier(string $nom): string
    {
        return trim((string) preg_replace(['~[\\\\/:*?"<>|·]+~u', '/\s+/'], ['-', ' '], $nom)).'.pdf';
    }
}
