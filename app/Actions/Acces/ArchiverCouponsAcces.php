<?php

namespace App\Actions\Acces;

use App\Actions\Audit\Journaliser;
use App\Actions\Suivi\PreparerExports;
use App\Enums\Audit\ActionAuditee;
use App\Jobs\Acces\PreparerArchiveCoupons;
use App\Models\Export;
use App\Models\User;

/**
 * Archive ZIP des coupons individuels (mode « code imprimé ») : un dossier par structure d'affectation, un PDF par
 * personne. Un PDF prend environ un tiers de seconde : l'archive se prépare en file d'attente, par paquets, pour
 * tenir sous le délai d'une tâche. Elle rejoint « Mes exports » de son auteur (PreparerExports) : le fichier,
 * confidentiel, reste téléchargeable deux heures, puis il est supprimé. L'archive entière est tracée une fois au
 * journal (R56), sans les codes.
 */
class ArchiverCouponsAcces
{
    public const PAQUET = 50;

    public function __construct(private ImprimerCodesAcces $imprimer, private Journaliser $journal, private PreparerExports $exports) {}

    /**
     * Lance la préparation, pour tous les comptes qui ont un code ou pour les seuls comptes choisis.
     *
     * @param  list<int>|null  $comptes
     * @return int Nombre de coupons à préparer (0 : aucun compte choisi n'a de code, rien n'est lancé).
     */
    public function lancer(User $auteur, ?array $comptes = null): int
    {
        $plan = $this->imprimer->planArchive($comptes);
        if ($plan === []) {
            return 0;
        }

        $selection = $comptes !== null;
        $export = $this->exports->creer(
            $auteur,
            Export::COUPONS,
            $selection ? 'Coupons d’accès de la sélection, un fichier par personne' : 'Coupons d’accès, un fichier par personne',
            $selection ? 'coupons-selection-par-structure.zip' : 'coupons-par-structure.zip',
            count($plan),
        );

        PreparerArchiveCoupons::dispatch($export->id, $plan);

        return count($plan);
    }

    /**
     * Dernière archive de coupons de l'auteur, à suivre sur l'écran des codes d'accès.
     */
    public function derniere(int $auteur): ?Export
    {
        return $this->exports->derniere($auteur, Export::COUPONS);
    }

    /**
     * Prépare un paquet de coupons (tâche PreparerArchiveCoupons), puis assemble l'archive après le dernier.
     *
     * @param  list<array{compte: int, structure: string, chemin: string}>  $plan
     * @return int|null Position du paquet suivant, ou null quand l'archive est terminée ou abandonnée.
     */
    public function traiterPaquet(int $exportId, array $plan, int $position): ?int
    {
        $export = $this->exports->attendue($exportId);
        if ($export === null) {
            return null;
        }

        $paquet = array_slice($plan, $position, self::PAQUET);
        $comptes = User::whereKey(array_column($paquet, 'compte'))->where('actif', true)->whereNotNull('code_acces')->get()->keyBy('id');
        $auteur = $export->auteur;
        foreach ($paquet as $ligne) {
            $compte = $comptes->get($ligne['compte']);
            if ($compte !== null) {
                $this->exports->ecrire($export, $ligne['chemin'], $this->imprimer->couponIndividuel($compte, $ligne['structure'], $auteur));
            }
        }

        $suivante = $position + count($paquet);
        if ($suivante < count($plan)) {
            $this->exports->avancer($export, $suivante);

            return $suivante;
        }

        $nombre = $this->exports->terminer($export);
        $selection = $export->nom_fichier === 'coupons-selection-par-structure.zip';
        $this->journal->handle(ActionAuditee::CodesAccesImprimes, null, ['lot' => $selection ? 'archive sélection' : 'archive', 'nombre' => $nombre], $auteur);

        return null;
    }
}
