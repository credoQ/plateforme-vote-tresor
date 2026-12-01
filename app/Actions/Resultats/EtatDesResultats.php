<?php

namespace App\Actions\Resultats;

use App\Enums\Scrutins\StatutScrutin;
use App\Models\Candidate;
use App\Models\Scrutin;

/**
 * État des résultats d'un scrutin dépouillé (module 07), imprimable dès le dépouillement : chiffres du procès-verbal
 * et classement des candidates actives, avec les lauréates et les ex-aequo à départager. L'état est provisoire tant
 * que le comité n'a pas validé les résultats (R51, R54).
 */
class EtatDesResultats
{
    /**
     * @return array{etat: 'provisoires'|'validés'|'publiés', provisoire: bool, numeroPv: string|null, chiffres: array{inscrits: int, votants: int, blancs: int, exprimes: int, taux: float}, quorum: array{seuil: float, atteint: bool}|null, motifDepartage: string|null, egalite: bool, candidates: list<array{rang: int|null, nom: string, matricule: string, voix: int, pourcentage: float, laureate: bool, exAequo: bool}>}
     */
    public function handle(Scrutin $scrutin): array
    {
        $pv = $scrutin->procesVerbal;
        $actives = $scrutin->candidates()->with('agent')->get()->filter->estActive()->sortBy([['rang', 'asc'], ['id', 'asc']]);
        $rangEnBalance = $pv->egalite_a_departager ? $actives->where('est_laureate', false)->min('rang') : null;
        $etat = match (true) {
            $scrutin->statut === StatutScrutin::ResultatsPublies => 'publiés',
            $pv->numero !== null => 'validés',
            default => 'provisoires',
        };

        return [
            'etat' => $etat,
            'provisoire' => $etat === 'provisoires',
            'numeroPv' => $pv->numero,
            'chiffres' => [
                'inscrits' => $pv->nb_inscrits,
                'votants' => $pv->nb_votants,
                'blancs' => $pv->nb_blancs,
                'exprimes' => $pv->nb_exprimes,
                'taux' => (float) $pv->taux_participation,
            ],
            'quorum' => $scrutin->quorum === null ? null : ['seuil' => (float) $scrutin->quorum, 'atteint' => $pv->quorum_atteint],
            'motifDepartage' => $pv->motif_departage,
            'egalite' => $rangEnBalance !== null,
            'candidates' => $actives->map(fn (Candidate $candidate): array => [
                'rang' => $candidate->rang,
                'nom' => $candidate->agent->nomComplet(),
                'matricule' => $candidate->agent->matricule,
                'voix' => (int) $candidate->nb_voix,
                'pourcentage' => (float) $candidate->pourcentage,
                'laureate' => (bool) $candidate->est_laureate,
                'exAequo' => $rangEnBalance !== null && $candidate->rang === $rangEnBalance,
            ])->values()->all(),
        ];
    }
}
