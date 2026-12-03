<?php

namespace App\Actions\Suivi;

use App\Actions\Documents\LienVerification;
use App\Actions\Documents\LignesExport;
use App\Actions\Documents\TableauPdf;
use App\Actions\Resultats\EtatDesResultats;
use App\Actions\Scrutins\DecouperCirconscriptions;
use App\Enums\Scrutins\StatutScrutin;
use App\Jobs\Suivi\PreparerArchivePhase;
use App\Models\Export;
use App\Models\Phase;
use App\Models\Scrutin;
use App\Models\User;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Archive ZIP des documents d'une phase, un PDF par scrutin (module 08) :
 * - listes électorales : la liste de chaque scrutin, et, dans un dossier à part, les agents de chaque zone de vote
 *   sans scrutin (aucune femme en service, R22) ;
 * - candidates : la liste des candidates de chaque scrutin ;
 * - procès-verbaux : le procès-verbal généré de chaque scrutin validé ou publié (R51) ;
 * - résultats provisoires : l'état des résultats de chaque scrutin dépouillé, pas encore publié, validé ou non (R46,
 *   R51) ;
 * - résultats définitifs : l'état des résultats de chaque scrutin publié (R54).
 *
 * Un PDF de scrutin porte le QR code de vérification en ligne. L'archive se prépare en file d'attente, par paquets,
 * et rejoint « Mes exports » de son auteur (PreparerExports) : téléchargeable deux heures, puis supprimée.
 */
class ArchiverDocumentsDePhase
{
    /**
     * @var array<string, string>
     */
    public const TYPES = [
        Export::LISTES => 'Listes électorales',
        Export::CANDIDATES => 'Candidates',
        Export::PROCES_VERBAUX => 'Procès-verbaux',
        Export::RESULTATS_PROVISOIRES => 'Résultats provisoires',
        Export::RESULTATS => 'Résultats définitifs',
    ];

    /**
     * Nom de l'archive, avant la phase et l'année.
     *
     * @var array<string, string>
     */
    private const FICHIERS = [
        Export::LISTES => 'listes-electorales',
        Export::CANDIDATES => 'candidates',
        Export::PROCES_VERBAUX => 'proces-verbaux',
        Export::RESULTATS_PROVISOIRES => 'resultats-provisoires',
        Export::RESULTATS => 'resultats-definitifs',
    ];

    /**
     * Ce qui manque quand l'archive n'a encore aucun document.
     *
     * @var array<string, string>
     */
    public const VIDE = [
        Export::LISTES => 'Les scrutins de la phase ne sont pas encore générés.',
        Export::CANDIDATES => 'Les scrutins de la phase ne sont pas encore générés.',
        Export::PROCES_VERBAUX => 'Aucun procès-verbal n’est encore généré pour cette phase : validez d’abord des résultats.',
        Export::RESULTATS_PROVISOIRES => 'Aucun scrutin de la phase n’est dépouillé sans être encore publié.',
        Export::RESULTATS => 'Aucun résultat n’est encore publié pour cette phase.',
    ];

    public const PAQUET = 10;

    public function __construct(
        private DecouperCirconscriptions $decouper,
        private LignesExport $lignesExport,
        private TableauPdf $tableauPdf,
        private LienVerification $lien,
        private PreparerExports $exports,
        private EtatDesResultats $etatDesResultats,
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
            self::FICHIERS[$type].'-'.Str::slug($phase->libelle).'-'.$phase->edition->annee.'.zip',
            count($plan),
            $phase,
        );

        PreparerArchivePhase::dispatch($export->id, $type, $plan);

        return count($plan);
    }

    /**
     * Nombre de scrutins couverts par chaque archive, pour ne proposer que celles qui ont du contenu : les scrutins
     * générés pour les listes et les candidates, les procès-verbaux générés, les scrutins dépouillés non publiés, les
     * scrutins publiés.
     *
     * @return array<string, int>
     */
    public function disponibles(Phase $phase): array
    {
        $scrutins = $phase->scrutins()->count();

        return [
            Export::LISTES => $scrutins,
            Export::CANDIDATES => $scrutins,
            Export::PROCES_VERBAUX => $phase->scrutins()
                ->whereIn('statut', [StatutScrutin::ResultatsValides->value, StatutScrutin::ResultatsPublies->value])
                ->whereHas('procesVerbal', fn ($pv) => $pv->whereNotNull('fichier'))
                ->count(),
            Export::RESULTATS_PROVISOIRES => $this->depouillesNonPublies($phase->scrutins())->count(),
            Export::RESULTATS => $phase->scrutins()->where('statut', StatutScrutin::ResultatsPublies->value)->count(),
        ];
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
     * agents en service à la date de gel. Rien tant que la phase n'a pas de scrutin. Les procès-verbaux ne portent que
     * sur les scrutins dont le procès-verbal est généré, les résultats définitifs sur les scrutins publiés.
     *
     * @return list<array{scrutin: int|null, libelle: string, structures: list<int>, chemin: string}>
     */
    private function plan(Phase $phase, string $type): array
    {
        $scrutins = $phase->scrutins()
            ->when($type === Export::PROCES_VERBAUX, fn ($q) => $q
                ->whereIn('statut', [StatutScrutin::ResultatsValides->value, StatutScrutin::ResultatsPublies->value])
                ->whereHas('procesVerbal', fn ($pv) => $pv->whereNotNull('fichier')))
            ->when($type === Export::RESULTATS_PROVISOIRES, fn ($q) => $this->depouillesNonPublies($q))
            ->when($type === Export::RESULTATS, fn ($q) => $q->where('statut', StatutScrutin::ResultatsPublies->value))
            ->orderBy('code')
            ->get(['id', 'code', 'libelle']);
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

        if ($type === Export::PROCES_VERBAUX) {
            return Storage::disk('local')->get($scrutin->procesVerbal()->sole()->fichier);
        }

        if (in_array($type, [Export::RESULTATS, Export::RESULTATS_PROVISOIRES], true)) {
            $scrutin->load(['phase.edition', 'poleElectoral', 'procesVerbal']);

            return Pdf::loadView('exports.etat-resultats', [
                'scrutin' => $scrutin,
                'etat' => $this->etatDesResultats->handle($scrutin),
                'editeLe' => $edition,
                'editePar' => $editePar,
            ])->setPaper('a4')->setOption('isFontSubsettingEnabled', true)->output();
        }

        ['entete' => $entete, 'lignes' => $lignes] = $type === Export::LISTES ? $this->lignesExport->listeElectorale($scrutin) : $this->lignesExport->candidates($scrutin);
        $verification = $this->lien->export($type === Export::LISTES ? 'liste' : 'candidates', $scrutin, $this->lignesExport->empreinte($lignes), count($lignes), $edition);

        return $this->tableauPdf->handle($type === Export::LISTES ? 'Liste électorale' : 'Liste des candidates', $phase->libelle.' · '.$scrutin->libelle, $entete, $lignes, $edition, $editePar, $verification);
    }

    /**
     * Scrutins dépouillés (procès-verbal créé au dépouillement) dont les résultats ne sont pas encore publiés.
     */
    private function depouillesNonPublies(Builder|HasMany $requete): Builder|HasMany
    {
        return $requete
            ->whereIn('statut', [StatutScrutin::Clos->value, StatutScrutin::ResultatsValides->value])
            ->whereHas('procesVerbal');
    }

    private function nomDeFichier(string $nom): string
    {
        return trim((string) preg_replace(['~[\\\\/:*?"<>|·]+~u', '/\s+/'], ['-', ' '], $nom)).'.pdf';
    }
}
