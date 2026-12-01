<?php

namespace App\Actions\Documents;

use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\CarbonInterface;

/**
 * Document PDF d'un tableau (liste électorale, candidates, résultats) à l'en-tête de la DGTCP. Le QR code porte le
 * lien de vérification en ligne, quand le document en a un.
 */
class TableauPdf
{
    public function __construct(private CodeQr $codeQr) {}

    /**
     * @param  list<string>  $entete
     * @param  list<list<string|int|float>>  $lignes
     * @param  string|null  $type  type court du bas de page, le titre par défaut
     */
    public function handle(string $titre, string $sousTitre, array $entete, array $lignes, CarbonInterface $edition, ?string $editePar, ?string $verification = null, ?string $type = null): string
    {
        return Pdf::loadView('exports.tableau', [
            'titre' => $titre,
            'sousTitre' => $sousTitre,
            'type' => $type ?? $titre,
            'entete' => $entete,
            'lignes' => $lignes,
            'qr' => $verification === null ? null : $this->codeQr->dataUri($verification),
            'editeLe' => $edition,
            'editePar' => $editePar,
        ])->setPaper('a4')->output();
    }
}
