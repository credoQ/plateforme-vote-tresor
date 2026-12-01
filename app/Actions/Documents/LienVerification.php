<?php

namespace App\Actions\Documents;

use App\Models\Inscription;
use App\Models\ProcesVerbal;
use App\Models\Scrutin;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\URL;

/**
 * Liens de vérification en ligne portés par le QR code des documents PDF. Ils sont signés avec la clé
 * de l'application : un lien modifié ou fabriqué est refusé. L'adresse publique vient de APP_URL.
 */
class LienVerification
{
    public function procesVerbal(ProcesVerbal $pv): string
    {
        return URL::signedRoute('verification.proces-verbal', ['numero' => $pv->numero]);
    }

    /**
     * Le lien ne porte que le numéro d'accusé : ni l'électeur, ni son choix.
     */
    public function accuseDeVote(Inscription $inscription): string
    {
        return URL::signedRoute('verification.accuse-de-vote', ['numero' => $inscription->numero_accuse]);
    }

    /**
     * @param  'liste'|'candidates'|'resultats'|'emargement'  $type
     * @param  list<int>|null  $perimetre
     * @param  'votants'|'abstentions'|null  $filtre  filtre d'une liste d'émargement
     */
    public function export(string $type, Scrutin $scrutin, string $empreinte, int $lignes, CarbonInterface $edition, ?array $perimetre = null, ?string $filtre = null): string
    {
        return URL::signedRoute('verification.export', array_filter([
            'type' => $type,
            'scrutin' => $scrutin->id,
            'empreinte' => $empreinte,
            'lignes' => $lignes,
            'edition' => $edition->utc()->format('YmdHi'),
            'perimetre' => $perimetre === null ? null : implode('-', $perimetre),
            'statut' => $filtre,
        ], fn ($valeur): bool => $valeur !== null));
    }
}
