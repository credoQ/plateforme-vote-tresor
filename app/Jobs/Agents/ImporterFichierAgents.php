<?php

namespace App\Jobs\Agents;

use App\Actions\Agents\ConvertirListeDgtcp;
use App\Actions\Agents\ImporterAgents;
use App\Actions\Agents\SuivreImportAgents;
use App\Models\User;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use InvalidArgumentException;
use Throwable;

/**
 * Importe en file d'attente un fichier d'agents déposé depuis l'écran : agents, comptes électeurs et affectations
 * (ImporterAgents). Un fichier illisible ou sans colonne obligatoire est signalé à l'écran, sans nouvelle tentative.
 *
 * La liste des agents de la DGTCP par structure est acceptée telle quelle : reconnue à ses feuilles, elle est d'abord
 * convertie au format de l'import (ConvertirListeDgtcp), et le bilan renvoie aux feuilles et lignes du classeur.
 */
class ImporterFichierAgents implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    /**
     * Sous le délai de reprise de la file (90 s) : environ 1 000 lignes en 15 s mesurées.
     */
    public int $timeout = 85;

    public function __construct(public string $jeton, public int $auteurId, public string $chemin, public string $nomFichier, public ?string $dateEffet = null) {}

    public function handle(ImporterAgents $importer, SuivreImportAgents $suivi, ConvertirListeDgtcp $convertir): void
    {
        $source = Storage::disk('local')->path($this->chemin);
        $converti = null;

        try {
            $conversion = null;
            if (str_ends_with($this->chemin, '.xlsx') && $convertir->reconnait($source)) {
                $converti = $this->cheminConverti();
                $conversion = $convertir->handle($source, Storage::disk('local')->path($converti));
            }

            $rapport = $importer->handle(
                Storage::disk('local')->path($converti ?? $this->chemin),
                $this->dateEffet !== null ? Carbon::parse($this->dateEffet) : null,
                User::find($this->auteurId),
                $this->nomFichier,
                fn (int $lues) => $suivi->progresser($this->auteurId, $this->jeton, $lues),
            );
            if ($conversion !== null) {
                $rapport->rapporterAuClasseur($conversion['origines'], $conversion['anomalies']);
            }
            $suivi->terminer($this->auteurId, $this->jeton, $rapport);
        } catch (InvalidArgumentException $erreur) {
            $suivi->echouer($this->auteurId, $this->jeton, $erreur->getMessage());
        } finally {
            $suivi->supprimerFichier($this->chemin);
            if ($converti !== null) {
                $suivi->supprimerFichier($converti);
            }
        }
    }

    public function failed(?Throwable $erreur): void
    {
        $suivi = app(SuivreImportAgents::class);
        $suivi->echouer($this->auteurId, $this->jeton, 'L’import s’est interrompu. Les lignes déjà lues sont enregistrées ; relancez le même fichier pour terminer.');
        $suivi->supprimerFichier($this->chemin);
        $suivi->supprimerFichier($this->cheminConverti());
    }

    /**
     * Fichier CSV converti depuis la liste des agents de la DGTCP, à côté du fichier déposé.
     */
    private function cheminConverti(): string
    {
        return $this->chemin.'.csv';
    }
}
