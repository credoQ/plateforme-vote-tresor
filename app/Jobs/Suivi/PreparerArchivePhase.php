<?php

namespace App\Jobs\Suivi;

use App\Actions\Suivi\ArchiverDocumentsDePhase;
use App\Actions\Suivi\PreparerExports;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/**
 * Prépare un paquet de documents de l'archive d'une phase, puis relance la tâche pour le paquet suivant : chaque
 * tâche tient sous le délai du processus de file. Un paquet repris réécrit les mêmes fichiers.
 */
class PreparerArchivePhase implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $timeout = 110;

    /**
     * @param  list<array{scrutin: int|null, libelle: string, structures: list<int>, chemin: string}>  $plan
     */
    public function __construct(public int $exportId, public string $type, public array $plan, public int $position = 0) {}

    public function handle(ArchiverDocumentsDePhase $archiver): void
    {
        $suivante = $archiver->traiterPaquet($this->exportId, $this->type, $this->plan, $this->position);

        if ($suivante !== null) {
            self::dispatch($this->exportId, $this->type, $this->plan, $suivante);
        }
    }

    public function failed(?Throwable $erreur): void
    {
        app(PreparerExports::class)->echouer($this->exportId);
    }
}
