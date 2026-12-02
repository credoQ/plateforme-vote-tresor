<?php

namespace App\Actions\Suivi;

use App\Enums\Scrutins\StatutScrutin;
use App\Models\Candidate;
use App\Models\Edition;
use App\Models\Phase;
use App\Models\Scrutin;
use Illuminate\Support\Facades\DB;

/**
 * Point sur une édition entière (module 08) : participation de chaque phase et de chacun de ses scrutins, quorum,
 * lauréates et femmes modèles. Réservé aux profils qui suivent toute la DGTCP (comité, observateur, administrateur).
 *
 * - Dans chaque phase, les scrutins sont classés du plus fort au plus faible taux de participation.
 * - Les lauréates d'un scrutin ne figurent qu'une fois le dépouillement fait ; elles sont dites provisoires tant que
 *   les résultats ne sont pas publiés (R46, R54).
 * - Aucune voix n'est donnée : le détail des voix reste dans le point et l'état des résultats de chaque scrutin.
 */
class FaireLePointDeLEdition
{
    /**
     * @return array{global: array{inscrits: int, votants: int, taux: float}, phases: list<array{libelle: string, statut: string, debut: string|null, fin: string|null, inscrits: int, votants: int, taux: float, termines: int, scrutins: list<array{code: string, libelle: string, statut: string, inscrits: int, votants: int, taux: float, quorum: bool|null, laureates: list<string>, provisoire: bool}>}>, femmesModeles: list<array{nom: string, scrutin: string}>}
     */
    public function handle(Edition $edition): array
    {
        $phases = $edition->phases()->with(['scrutins' => fn ($q) => $q->with(['procesVerbal', 'laureates.agent'])->orderBy('code')])->get();
        $comptages = $this->comptages($phases->pluck('scrutins')->flatten()->pluck('id')->all());

        return [
            'global' => $this->global($edition),
            'phases' => $phases->map(fn (Phase $phase): array => $this->phase($phase, $comptages))->values()->all(),
            'femmesModeles' => $edition->femmesModeles()
                ->map(fn (Candidate $c): array => ['nom' => $c->agent->nomComplet(), 'scrutin' => $c->scrutin->libelle])
                ->values()
                ->all(),
        ];
    }

    /**
     * @param  array<int, array{inscrits: int, votants: int}>  $comptages
     * @return array{libelle: string, statut: string, debut: string|null, fin: string|null, inscrits: int, votants: int, taux: float, termines: int, scrutins: list<array<string, mixed>>}
     */
    private function phase(Phase $phase, array $comptages): array
    {
        $scrutins = $phase->scrutins->map(function (Scrutin $scrutin) use ($comptages): array {
            ['inscrits' => $inscrits, 'votants' => $votants] = $comptages[$scrutin->id] ?? ['inscrits' => 0, 'votants' => 0];
            $taux = $this->taux($votants, $inscrits);
            $depouille = $scrutin->procesVerbal !== null;

            return [
                'code' => $scrutin->code,
                'libelle' => $scrutin->libelle,
                'statut' => $scrutin->statut->libelle(),
                'inscrits' => $inscrits,
                'votants' => $votants,
                'taux' => $taux,
                'quorum' => $scrutin->quorum === null || ! $scrutin->voteTermine() ? null : $taux >= (float) $scrutin->quorum,
                'laureates' => $depouille ? $scrutin->laureates->map(fn (Candidate $c): string => $c->agent->nomComplet())->all() : [],
                'provisoire' => $depouille && $scrutin->statut !== StatutScrutin::ResultatsPublies,
            ];
        });

        $inscrits = $scrutins->sum('inscrits');
        $votants = $scrutins->sum('votants');

        return [
            'libelle' => $phase->libelle,
            'statut' => $phase->statut->libelle(),
            'debut' => $phase->date_debut?->format('d/m/Y'),
            'fin' => $phase->date_fin?->format('d/m/Y'),
            'inscrits' => $inscrits,
            'votants' => $votants,
            'taux' => $this->taux($votants, $inscrits),
            'termines' => $phase->scrutins->filter(fn (Scrutin $s): bool => $s->statut === StatutScrutin::ResultatsPublies)->count(),
            'scrutins' => $scrutins->sortBy([['taux', 'desc'], ['code', 'asc']])->values()->all(),
        ];
    }

    /**
     * Agents distincts inscrits sur au moins une liste de l'édition, et ceux qui ont voté dans au moins une phase (chacun compté une fois).
     *
     * @return array{inscrits: int, votants: int, taux: float}
     */
    private function global(Edition $edition): array
    {
        $ligne = DB::table('inscriptions')
            ->join('scrutins', 'scrutins.id', '=', 'inscriptions.scrutin_id')
            ->join('phases', 'phases.id', '=', 'scrutins.phase_id')
            ->where('phases.edition_id', $edition->id)
            ->selectRaw('count(distinct inscriptions.agent_id) as inscrits, count(distinct case when inscriptions.a_vote then inscriptions.agent_id end) as votants')
            ->first();

        return ['inscrits' => (int) $ligne->inscrits, 'votants' => (int) $ligne->votants, 'taux' => $this->taux((int) $ligne->votants, (int) $ligne->inscrits)];
    }

    /**
     * Inscrits et votants de chaque scrutin, en une requête.
     *
     * @param  list<int>  $scrutins
     * @return array<int, array{inscrits: int, votants: int}>
     */
    private function comptages(array $scrutins): array
    {
        return DB::table('inscriptions')
            ->whereIn('scrutin_id', $scrutins)
            ->groupBy('scrutin_id')
            ->selectRaw('scrutin_id, count(*) as inscrits, count(*) filter (where a_vote) as votants')
            ->get()
            ->mapWithKeys(fn (object $l): array => [(int) $l->scrutin_id => ['inscrits' => (int) $l->inscrits, 'votants' => (int) $l->votants]])
            ->all();
    }

    private function taux(int $partie, int $total): float
    {
        return $total === 0 ? 0.0 : round($partie * 100 / $total, 1);
    }
}
