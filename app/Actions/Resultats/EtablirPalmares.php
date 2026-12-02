<?php

namespace App\Actions\Resultats;

use App\Enums\Scrutins\StatutScrutin;
use App\Models\Candidate;
use App\Models\Edition;
use App\Models\Phase;
use App\Models\Scrutin;
use Illuminate\Support\Collection;

/**
 * Palmarès d'une édition (R53, R54) : tous les scrutins publiés de chaque phase, la plus récente d'abord, avec leurs
 * lauréates (aucune si personne n'a obtenu de voix, R48) et leur procès-verbal ; puis les femmes modèles du Trésor
 * (les lauréates de la dernière phase). Une phase sans résultat publié n'y figure pas.
 */
class EtablirPalmares
{
    /**
     * @return array{femmes_modeles: Collection<int, Candidate>, phases: Collection<int, array{numero: int, phase: string, scrutins: Collection<int, array{id: int, cle: string, code: string, libelle: string, procesVerbal: bool, laureates: Collection<int, array{agent: string, matricule: string, voix: int|null}>}>}>}
     */
    public function handle(Edition $edition): array
    {
        $phases = $edition->phases()
            ->with(['scrutins' => fn ($query) => $query
                ->where('statut', StatutScrutin::ResultatsPublies->value)
                ->orderBy('code')
                ->with(['laureates.agent', 'procesVerbal'])])
            ->reorder('numero', 'desc')
            ->get()
            ->filter(fn (Phase $phase): bool => $phase->scrutins->isNotEmpty())
            ->map(fn (Phase $phase): array => [
                'numero' => $phase->numero,
                'phase' => $phase->libelle,
                'scrutins' => $phase->scrutins->map(fn (Scrutin $scrutin): array => [
                    'id' => $scrutin->id,
                    'cle' => (string) $scrutin->getRouteKey(),
                    'code' => $scrutin->code,
                    'libelle' => $scrutin->libelle,
                    'procesVerbal' => $scrutin->procesVerbal?->fichier !== null,
                    'laureates' => $scrutin->laureates
                        ->sortBy('rang')
                        ->map(fn (Candidate $c): array => [
                            'agent' => $c->agent->nomComplet(),
                            'matricule' => (string) $c->agent->matricule,
                            'voix' => $c->nb_voix,
                        ])->values(),
                ])->values(),
            ])
            ->values();

        return ['femmes_modeles' => $edition->femmesModeles(), 'phases' => $phases];
    }
}
