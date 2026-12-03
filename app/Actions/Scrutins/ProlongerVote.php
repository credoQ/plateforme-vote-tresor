<?php

namespace App\Actions\Scrutins;

use App\Actions\Audit\Journaliser;
use App\Enums\Audit\ActionAuditee;
use App\Enums\Scrutins\StatutScrutin;
use App\Models\Scrutin;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Repousse la fermeture d'un scrutin encore ouvert, sur décision du comité (R39, R50) : le vote continue jusqu'à la
 * nouvelle heure, plus tardive que la précédente et au plus tard le dernier jour de la phase (heure du Bénin). Le
 * scrutin est relu sous verrou : la prolongation ne peut pas croiser sa fermeture automatique.
 */
class ProlongerVote
{
    public function __construct(private Journaliser $journal) {}

    /**
     * @throws ValidationException
     */
    public function handle(Scrutin $scrutin, CarbonInterface $nouvelleFermeture): Scrutin
    {
        return DB::transaction(function () use ($scrutin, $nouvelleFermeture): Scrutin {
            $scrutin = Scrutin::with('phase')->lockForUpdate()->findOrFail($scrutin->id);
            $fermeture = $scrutin->date_heure_fermeture;

            if ($scrutin->statut !== StatutScrutin::Ouvert || $fermeture === null) {
                $this->echouer('Seul un scrutin dont le vote est en cours peut être prolongé.');
            }

            if (! $nouvelleFermeture->isFuture()) {
                $this->echouer('La nouvelle fermeture doit être à venir.');
            }

            if ($nouvelleFermeture->lessThanOrEqualTo($fermeture)) {
                $this->echouer('La nouvelle fermeture doit suivre la fermeture prévue, le '.$fermeture->setTimezone(Scrutin::FUSEAU)->format('d/m/Y à H:i').'.');
            }

            $finPhase = $scrutin->phase->date_fin;
            if ($finPhase !== null && $nouvelleFermeture->copy()->setTimezone(Scrutin::FUSEAU)->toDateString() > $finPhase->toDateString()) {
                $this->echouer("Le vote ne peut pas être prolongé au-delà de la fin de la phase, le {$finPhase->format('d/m/Y')}.");
            }

            $scrutin->update(['date_heure_fermeture' => $nouvelleFermeture]);
            $this->journal->handle(ActionAuditee::ScrutinProlonge, $scrutin, [
                'scrutin' => $scrutin->code,
                'fermeture_precedente' => $fermeture->toIso8601String(),
                'fermeture' => $nouvelleFermeture->toIso8601String(),
            ]);

            return $scrutin;
        });
    }

    /**
     * @throws ValidationException
     */
    private function echouer(string $message): never
    {
        throw ValidationException::withMessages(['scrutin' => $message]);
    }
}
