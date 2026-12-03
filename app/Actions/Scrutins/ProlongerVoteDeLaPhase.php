<?php

namespace App\Actions\Scrutins;

use App\Enums\Scrutins\StatutScrutin;
use App\Models\Phase;
use App\Models\Scrutin;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Repousse d'un coup la fermeture de tous les scrutins ouverts de la phase qui fermaient plus tôt (R39, R50), en
 * tout ou rien ; un scrutin qui ferme déjà plus tard garde son heure.
 */
class ProlongerVoteDeLaPhase
{
    public function __construct(private ProlongerVote $prolonger) {}

    /**
     * @return int Nombre de scrutins prolongés.
     *
     * @throws ValidationException
     */
    public function handle(Phase $phase, CarbonInterface $nouvelleFermeture): int
    {
        return DB::transaction(function () use ($phase, $nouvelleFermeture): int {
            $scrutins = $phase->scrutins()
                ->where('statut', StatutScrutin::Ouvert->value)
                ->where('date_heure_fermeture', '<', $nouvelleFermeture)
                ->get();

            if ($scrutins->isEmpty()) {
                throw ValidationException::withMessages(['phase' => 'Aucun scrutin en cours de vote ne ferme avant cette heure.']);
            }

            $scrutins->each(fn (Scrutin $scrutin) => $this->prolonger->handle($scrutin, $nouvelleFermeture));

            return $scrutins->count();
        });
    }
}
