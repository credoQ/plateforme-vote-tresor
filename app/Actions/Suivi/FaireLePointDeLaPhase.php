<?php

namespace App\Actions\Suivi;

use App\Enums\Scrutins\StatutScrutin;
use App\Models\Candidate;
use App\Models\Phase;
use App\Models\Scrutin;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Point sur une phase (module 08) : participation de la phase et de chacun de ses scrutins, quorum, lauréates, et
 * points d'attention. Réservé aux profils qui suivent toute la DGTCP (comité, observateur, administrateur).
 *
 * - Les scrutins sont classés du plus fort au plus faible taux de participation.
 * - Les lauréates d'un scrutin ne figurent qu'une fois le dépouillement fait ; elles sont dites provisoires tant que
 *   les résultats ne sont pas publiés (R46, R54).
 * - Points d'attention : les scrutins à départager, avec les candidates ex æquo et leurs voix (R49), et les scrutins
 *   au vote terminé sans aucun votant.
 * - Version détaillée, à la demande : la participation de chaque scrutin par structure d'inscription, les structures
 *   au plus fort taux d'abord.
 */
class FaireLePointDeLaPhase
{
    /**
     * @return array{libelle: string, statut: string, debut: string|null, fin: string|null, inscrits: int, votants: int, taux: float, termines: int, scrutins: list<array{code: string, libelle: string, statut: string, inscrits: int, votants: int, taux: float, quorum: bool|null, laureates: list<string>, provisoire: bool, aDepartager: bool, sansVotant: bool, aucuneLaureate: bool, structures: list<array{code: string, libelle: string, inscrits: int, votants: int, taux: float}>}>, attention: array{visible: bool, egalites: list<array{code: string, libelle: string, voix: int|null, candidates: list<string>}>, sansVotant: list<array{code: string, libelle: string, inscrits: int}>}}
     */
    public function handle(Phase $phase, bool $parStructure = false): array
    {
        $scrutins = $phase->scrutins()->with(['procesVerbal', 'laureates.agent'])->orderBy('code')->get();
        $comptages = $this->comptages($scrutins->pluck('id')->all());
        $structures = $parStructure ? $this->parStructure($scrutins->pluck('id')->all()) : [];

        $lignes = $scrutins->map(function (Scrutin $scrutin) use ($comptages, $structures): array {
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
                'aDepartager' => (bool) $scrutin->procesVerbal?->egalite_a_departager,
                'sansVotant' => $depouille && $votants === 0,
                'aucuneLaureate' => $depouille && $scrutin->laureates->isEmpty() && ! $scrutin->procesVerbal->egalite_a_departager,
                'structures' => $structures[$scrutin->id] ?? [],
            ];
        });

        $inscrits = $lignes->sum('inscrits');
        $votants = $lignes->sum('votants');

        return [
            'libelle' => $phase->libelle,
            'statut' => $phase->statut->libelle(),
            'debut' => $phase->date_debut?->format('d/m/Y'),
            'fin' => $phase->date_fin?->format('d/m/Y'),
            'inscrits' => $inscrits,
            'votants' => $votants,
            'taux' => $this->taux($votants, $inscrits),
            'termines' => $scrutins->filter(fn (Scrutin $s): bool => $s->statut === StatutScrutin::ResultatsPublies)->count(),
            'scrutins' => $lignes->sortBy([['taux', 'desc'], ['code', 'asc']])->values()->all(),
            'attention' => [
                'visible' => $scrutins->contains(fn (Scrutin $s): bool => $s->voteTermine()),
                'egalites' => $this->egalites($scrutins),
                'sansVotant' => $scrutins
                    ->filter(fn (Scrutin $s): bool => $s->voteTermine() && ($comptages[$s->id]['votants'] ?? 0) === 0)
                    ->map(fn (Scrutin $s): array => ['code' => $s->code, 'libelle' => $s->libelle, 'inscrits' => $comptages[$s->id]['inscrits'] ?? 0])
                    ->values()
                    ->all(),
            ],
        ];
    }

    /**
     * Scrutins dépouillés dont la dernière place de lauréate est disputée par des ex æquo, encore à départager (R49) :
     * les candidates actives au premier rang non retenu.
     *
     * @param  Collection<int, Scrutin>  $scrutins
     * @return list<array{code: string, libelle: string, voix: int|null, candidates: list<string>}>
     */
    private function egalites($scrutins): array
    {
        return $scrutins
            ->filter(fn (Scrutin $s): bool => (bool) $s->procesVerbal?->egalite_a_departager)
            ->map(function (Scrutin $scrutin): array {
                $actives = $scrutin->candidates()->with('agent')->get()->filter->estActive();
                $rang = $actives->where('est_laureate', false)->min('rang');
                $exAequo = $actives->where('rang', $rang)->sortBy(fn (Candidate $c): string => $c->agent->nomComplet());

                return [
                    'code' => $scrutin->code,
                    'libelle' => $scrutin->libelle,
                    'voix' => $exAequo->first()?->nb_voix,
                    'candidates' => $exAequo->map(fn (Candidate $c): string => $c->agent->nomComplet())->values()->all(),
                ];
            })
            ->values()
            ->all();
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

    /**
     * Inscrits et votants de chaque scrutin par structure d'inscription, en une requête ; dans chaque scrutin, les
     * structures au plus fort taux d'abord.
     *
     * @param  list<int>  $scrutins
     * @return array<int, list<array{code: string, libelle: string, inscrits: int, votants: int, taux: float}>>
     */
    private function parStructure(array $scrutins): array
    {
        return DB::table('inscriptions')
            ->join('structures', 'structures.id', '=', 'inscriptions.structure_id')
            ->whereIn('inscriptions.scrutin_id', $scrutins)
            ->groupBy('inscriptions.scrutin_id', 'structures.id', 'structures.code', 'structures.libelle')
            ->selectRaw('inscriptions.scrutin_id, structures.code, structures.libelle, count(*) as inscrits, count(*) filter (where inscriptions.a_vote) as votants')
            ->get()
            ->groupBy('scrutin_id')
            ->map(fn (Collection $lignes): array => $lignes
                ->map(fn (object $l): array => [
                    'code' => (string) $l->code,
                    'libelle' => (string) $l->libelle,
                    'inscrits' => (int) $l->inscrits,
                    'votants' => (int) $l->votants,
                    'taux' => $this->taux((int) $l->votants, (int) $l->inscrits),
                ])
                ->sortBy([['taux', 'desc'], ['code', 'asc']])
                ->values()
                ->all())
            ->all();
    }

    private function taux(int $partie, int $total): float
    {
        return $total === 0 ? 0.0 : round($partie * 100 / $total, 1);
    }
}
