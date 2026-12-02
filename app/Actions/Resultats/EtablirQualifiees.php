<?php

namespace App\Actions\Resultats;

use App\Enums\Referentiel\CodePoleElectoral;
use App\Enums\Scrutins\StatutScrutin;
use App\Models\Candidate;
use App\Models\Phase;
use App\Models\Scrutin;
use Illuminate\Support\Collection;

/**
 * Lauréates d'une phase qualifiées pour la phase suivante (R48, R49, R52), sur un seul état, regroupées par pôle :
 * c'est le pôle qui fixe le scrutin où chacune concourra ensuite. Seuls comptent les scrutins publiés, comme pour la
 * constitution des listes de la phase suivante ; l'état reste provisoire tant que des scrutins de la phase ne le sont
 * pas. Il signale aussi les scrutins publiés sans lauréate (aucune voix, R48).
 */
class EtablirQualifiees
{
    /**
     * @return array{provisoire: bool, total: int, poles: list<array{libelle: string, qualifiees: list<array{nom: string, matricule: string, zone: string, voix: int, pourcentage: float, exAequo: bool}>}>, sansLaureate: list<string>, enAttente: list<array{zone: string, statut: string}>}
     */
    public function handle(Phase $phase): array
    {
        $scrutins = $phase->scrutins()
            ->where('statut', '!=', StatutScrutin::Annule->value)
            ->with(['poleElectoral', 'laureates.agent'])
            ->orderBy('code')
            ->get();
        [$publies, $enAttente] = $scrutins->partition(fn (Scrutin $s): bool => $s->statut === StatutScrutin::ResultatsPublies);

        $poles = $publies
            ->groupBy(fn (Scrutin $s): string => $s->poleElectoral?->code->value ?? '')
            ->sortBy(fn (Collection $groupe, string $code): int => $this->ordre($code))
            ->map(fn (Collection $groupe, string $code): array => [
                'libelle' => $code === '' ? 'Toute la DGTCP' : CodePoleElectoral::from($code)->libelle(),
                'qualifiees' => $groupe->flatMap(fn (Scrutin $scrutin): Collection => $this->qualifiees($scrutin))->values()->all(),
            ])
            ->filter(fn (array $pole): bool => $pole['qualifiees'] !== [])
            ->values()
            ->all();

        return [
            'provisoire' => $enAttente->isNotEmpty(),
            'total' => array_sum(array_map(fn (array $pole): int => count($pole['qualifiees']), $poles)),
            'poles' => $poles,
            'sansLaureate' => $publies->filter(fn (Scrutin $s): bool => $s->laureates->isEmpty())->map(fn (Scrutin $s): string => $this->zone($s))->values()->all(),
            'enAttente' => $enAttente->map(fn (Scrutin $s): array => ['zone' => $this->zone($s), 'statut' => $s->statut->libelle()])->values()->all(),
        ];
    }

    /**
     * Lauréates d'un scrutin, par rang ; une lauréate est ex æquo quand une autre lauréate partage son rang (R49).
     *
     * @return Collection<int, array{nom: string, matricule: string, zone: string, voix: int, pourcentage: float, exAequo: bool}>
     */
    private function qualifiees(Scrutin $scrutin): Collection
    {
        $parRang = $scrutin->laureates->countBy('rang');

        return $scrutin->laureates
            ->sortBy([['rang', 'asc'], [fn (Candidate $c): string => $c->agent->nomComplet(), 'asc']])
            ->map(fn (Candidate $c): array => [
                'nom' => $c->agent->nomComplet(),
                'matricule' => (string) $c->agent->matricule,
                'zone' => $this->zone($scrutin),
                'voix' => (int) $c->nb_voix,
                'pourcentage' => (float) $c->pourcentage,
                'exAequo' => ($parRang[$c->rang] ?? 0) > 1,
            ]);
    }

    private function zone(Scrutin $scrutin): string
    {
        return $scrutin->code.' · '.$scrutin->libelle;
    }

    /**
     * Ordre des pôles : celui de l'énumération, puis toute la DGTCP.
     */
    private function ordre(string $code): int
    {
        $position = array_search($code, array_map(fn (CodePoleElectoral $c): string => $c->value, CodePoleElectoral::cases()), true);

        return $position === false ? PHP_INT_MAX : $position;
    }
}
