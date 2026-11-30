<?php

namespace App\Actions\Agents;

/**
 * Bilan d'un import d'agents : lignes traitées, lignes rejetées avec leurs motifs et remarques sur des lignes
 * reprises.
 */
final class RapportImport
{
    public int $agentsCrees = 0;

    public int $agentsMisAJour = 0;

    public int $affectationsCreees = 0;

    /**
     * Motifs de rejet par ligne du fichier : son numéro (l'en-tête est la ligne 1) ou, pour la liste des agents de la
     * DGTCP, sa feuille et son numéro (« TMIE, ligne 12 »).
     *
     * @var array<int|string, list<string>>
     */
    public array $rejets = [];

    /**
     * Lignes reprises avec une réserve (« TMIE, ligne 12 » => motif).
     *
     * @var array<string, string>
     */
    public array $remarques = [];

    /**
     * @param  list<string>  $motifs
     */
    public function rejeter(int|string $ligne, array $motifs): void
    {
        $this->rejets[$ligne] = [...($this->rejets[$ligne] ?? []), ...$motifs];
    }

    /**
     * Rapporte le bilan d'un CSV converti depuis la liste des agents de la DGTCP aux lignes du classeur d'origine, et y
     * ajoute les anomalies de la conversion : agent non repris (rejet) ou repris avec réserve (remarque).
     *
     * @param  array<int, string>  $origines  ligne du CSV => « feuille, ligne » du classeur
     * @param  list<array{origine: string, motif: string, repris: bool}>  $anomalies
     */
    public function rapporterAuClasseur(array $origines, array $anomalies): void
    {
        $rejets = [];
        foreach ($anomalies as $anomalie) {
            if ($anomalie['repris']) {
                $this->remarques[$anomalie['origine']] = $anomalie['motif'];
            } else {
                $rejets[$anomalie['origine']] = [$anomalie['motif']];
            }
        }
        foreach ($this->rejets as $ligne => $motifs) {
            $rejets[$origines[$ligne] ?? $ligne] = $motifs;
        }

        $this->rejets = $rejets;
    }

    public function lignesAcceptees(): int
    {
        return $this->agentsCrees + $this->agentsMisAJour;
    }
}
