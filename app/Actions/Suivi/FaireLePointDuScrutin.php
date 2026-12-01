<?php

namespace App\Actions\Suivi;

use App\Models\Candidate;
use App\Models\Inscription;
use App\Models\Scrutin;
use App\Models\Structure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Point sur un scrutin (module 08) : participation, quorum, participation par structure et par heure, candidates.
 *
 * - Un périmètre (structures du point focal, R4) restreint les inscrits pris en compte.
 * - Les voix ne figurent qu'à la demande de l'appelant, qui ne la fait qu'une fois le dépouillement visible (R46, R54).
 * - Les heures de vote sont celles de l'émargement, à l'heure près comme l'horodatage du bulletin (R43).
 */
class FaireLePointDuScrutin
{
    /**
     * @param  list<int>|null  $perimetre
     * @return array{participation: array{inscrits: int, votants: int, abstentions: int, taux: float}, quorum: array{seuil: float, atteint: bool}|null, structures: list<array{code: string, libelle: string, inscrits: int, votants: int, taux: float}>, heures: list<array{libelle: string, votes: int, part: float}>, candidates: list<array{nom: string, structure: string, active: bool, rang: int|null, voix: int|null, pourcentage: float|null, laureate: bool}>}
     */
    public function handle(Scrutin $scrutin, ?array $perimetre = null, bool $avecVoix = false): array
    {
        $inscriptions = $scrutin->inscriptions()
            ->when($perimetre !== null, fn (Builder $q) => $q->whereIn('structure_id', $perimetre))
            ->get(['id', 'agent_id', 'structure_id', 'a_vote', 'date_heure_vote']);

        $inscrits = $inscriptions->count();
        $votants = $inscriptions->where('a_vote', true)->count();
        $taux = $this->taux($votants, $inscrits);

        return [
            'participation' => ['inscrits' => $inscrits, 'votants' => $votants, 'abstentions' => $inscrits - $votants, 'taux' => $taux],
            'quorum' => $scrutin->quorum === null ? null : ['seuil' => (float) $scrutin->quorum, 'atteint' => $taux >= (float) $scrutin->quorum],
            'structures' => $this->parStructure($inscriptions),
            'heures' => $this->parHeure($inscriptions, $votants),
            'candidates' => $this->candidates($scrutin, $inscriptions->pluck('structure_id', 'agent_id')->all(), $perimetre, $avecVoix),
        ];
    }

    /**
     * @param  Collection<int, Inscription>  $inscriptions
     * @return list<array{code: string, libelle: string, inscrits: int, votants: int, taux: float}>
     */
    private function parStructure($inscriptions): array
    {
        $structures = Structure::whereKey($inscriptions->pluck('structure_id')->unique())->get(['id', 'code', 'libelle'])->keyBy('id');

        return $inscriptions->groupBy('structure_id')
            ->map(function ($groupe, int $structureId) use ($structures): array {
                $votants = $groupe->where('a_vote', true)->count();

                return [
                    'code' => $structures[$structureId]->code ?? '',
                    'libelle' => $structures[$structureId]->libelle ?? '',
                    'inscrits' => $groupe->count(),
                    'votants' => $votants,
                    'taux' => $this->taux($votants, $groupe->count()),
                ];
            })
            ->sortBy('code')
            ->values()
            ->all();
    }

    /**
     * Votes par créneau d'une heure, dans l'ordre du temps ; la date est rappelée quand le vote dure plusieurs jours.
     *
     * @param  Collection<int, Inscription>  $inscriptions
     * @return list<array{libelle: string, votes: int, part: float}>
     */
    private function parHeure($inscriptions, int $votants): array
    {
        $heures = $inscriptions->whereNotNull('date_heure_vote')
            ->map(fn (Inscription $i) => $i->date_heure_vote->timezone(Scrutin::FUSEAU)->startOfHour())
            ->countBy(fn ($heure): string => $heure->format('Y-m-d H'))
            ->sortKeys();

        $plusieursJours = $heures->keys()->map(fn (string $cle): string => substr($cle, 0, 10))->unique()->count() > 1;

        return $heures->map(function (int $votes, string $cle) use ($plusieursJours, $votants): array {
            [$jour, $heure] = explode(' ', $cle);
            $debut = (int) $heure;
            $date = $plusieursJours ? substr($jour, 8, 2).'/'.substr($jour, 5, 2).', ' : '';

            return ['libelle' => $date.$debut.' h – '.($debut + 1).' h', 'votes' => $votes, 'part' => $this->taux($votes, $votants)];
        })->values()->all();
    }

    /**
     * Candidates du scrutin (de la structure du point focal), avec leurs voix si l'appelant les demande.
     *
     * @param  array<int, int>  $structuresInscription  agent => structure d'inscription
     * @param  list<int>|null  $perimetre
     * @return list<array{nom: string, structure: string, active: bool, rang: int|null, voix: int|null, pourcentage: float|null, laureate: bool}>
     */
    private function candidates(Scrutin $scrutin, array $structuresInscription, ?array $perimetre, bool $avecVoix): array
    {
        $codes = Structure::whereKey(array_unique(array_values($structuresInscription)))->pluck('code', 'id');

        return $scrutin->candidates()->with('agent')->get()
            ->filter(fn (Candidate $c): bool => $perimetre === null || isset($structuresInscription[$c->agent_id]))
            ->sortBy($avecVoix ? [['rang', 'asc'], [fn (Candidate $c) => $c->agent->nomComplet(), 'asc']] : [[fn (Candidate $c) => $c->agent->nomComplet(), 'asc']])
            ->map(fn (Candidate $c): array => [
                'nom' => $c->agent->nomComplet(),
                'structure' => $codes[$structuresInscription[$c->agent_id] ?? 0] ?? '',
                'active' => $c->estActive(),
                'rang' => $avecVoix ? $c->rang : null,
                'voix' => $avecVoix ? $c->nb_voix : null,
                'pourcentage' => $avecVoix && $c->pourcentage !== null ? (float) $c->pourcentage : null,
                'laureate' => $avecVoix && $c->est_laureate,
            ])
            ->values()
            ->all();
    }

    private function taux(int $partie, int $total): float
    {
        return $total === 0 ? 0.0 : round($partie * 100 / $total, 1);
    }
}
