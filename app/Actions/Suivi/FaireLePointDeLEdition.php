<?php

namespace App\Actions\Suivi;

use App\Models\Candidate;
use App\Models\Edition;
use App\Models\Phase;
use Illuminate\Support\Facades\DB;

/**
 * Point sur une édition entière (module 08) : participation de l'édition, puis le point de chacune de ses phases
 * (FaireLePointDeLaPhase) et les femmes modèles. Réservé aux profils qui suivent toute la DGTCP (comité, observateur,
 * administrateur). Aucune voix n'est donnée, hors candidates ex æquo à départager.
 */
class FaireLePointDeLEdition
{
    public function __construct(private FaireLePointDeLaPhase $pointDeLaPhase) {}

    /**
     * @return array{global: array{inscrits: int, votants: int, taux: float}, phases: list<array<string, mixed>>, femmesModeles: list<array{nom: string, scrutin: string}>}
     */
    public function handle(Edition $edition): array
    {
        return [
            'global' => $this->global($edition),
            'phases' => $edition->phases()->get()->map(fn (Phase $phase): array => $this->pointDeLaPhase->handle($phase))->values()->all(),
            'femmesModeles' => $edition->femmesModeles()
                ->map(fn (Candidate $c): array => ['nom' => $c->agent->nomComplet(), 'scrutin' => $c->scrutin->libelle])
                ->values()
                ->all(),
        ];
    }

    /**
     * Agents distincts inscrits sur au moins une liste de l'édition, et ceux qui ont voté dans au moins une phase
     * (chacun compté une fois).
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

        $inscrits = (int) $ligne->inscrits;
        $votants = (int) $ligne->votants;

        return ['inscrits' => $inscrits, 'votants' => $votants, 'taux' => $inscrits === 0 ? 0.0 : round($votants * 100 / $inscrits, 1)];
    }
}
