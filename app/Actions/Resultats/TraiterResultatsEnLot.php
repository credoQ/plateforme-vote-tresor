<?php

namespace App\Actions\Resultats;

use App\Models\Phase;
use App\Models\Scrutin;
use App\Models\User;
use Illuminate\Validation\ValidationException;

/**
 * Validation ou publication des résultats de plusieurs scrutins d'une phase en une fois, par le comité (R51).
 *
 * Chaque scrutin passe par l'action habituelle (ValiderResultats, PublierResultats), dans sa propre transaction, avec
 * ses contrôles : un scrutin refusé (égalité à départager, procès-verbal pas encore généré…) n'empêche pas les autres.
 * Les scrutins sont traités dans l'ordre de leur code, qui donne l'ordre des numéros de procès-verbal.
 */
class TraiterResultatsEnLot
{
    public function __construct(private ValiderResultats $valider, private PublierResultats $publier) {}

    /**
     * @param  list<int|string>  $scrutins
     * @return array{traites: list<string>, refus: array<string, string>}
     */
    public function valider(Phase $phase, array $scrutins, User $auteur): array
    {
        return $this->traiter($phase, $scrutins, fn (Scrutin $scrutin) => $this->valider->handle($scrutin, $auteur));
    }

    /**
     * @param  list<int|string>  $scrutins
     * @return array{traites: list<string>, refus: array<string, string>}
     */
    public function publier(Phase $phase, array $scrutins): array
    {
        return $this->traiter($phase, $scrutins, fn (Scrutin $scrutin) => $this->publier->handle($scrutin));
    }

    /**
     * @param  list<int|string>  $scrutins
     * @param  callable(Scrutin): mixed  $action
     * @return array{traites: list<string>, refus: array<string, string>}
     */
    private function traiter(Phase $phase, array $scrutins, callable $action): array
    {
        $bilan = ['traites' => [], 'refus' => []];

        foreach ($phase->scrutins()->whereKey($scrutins)->orderBy('code')->get() as $scrutin) {
            try {
                $action($scrutin);
                $bilan['traites'][] = $scrutin->code;
            } catch (ValidationException $refus) {
                $bilan['refus'][$scrutin->code] = collect($refus->errors())->flatten()->first() ?? 'Refusé.';
            }
        }

        return $bilan;
    }
}
