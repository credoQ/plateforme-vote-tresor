<?php

namespace App\Console\Commands;

use App\Actions\Agents\ConvertirListeDgtcp;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use InvalidArgumentException;

#[Signature('agents:convertir-liste-dgtcp {source : Classeur Excel de la liste des agents de la DGTCP par structure} {destination : Fichier CSV à écrire, au format de l\'import des agents} {--importer : Importe aussitôt le fichier écrit}')]
#[Description('Convertit la liste des agents de la DGTCP par structure en fichier d\'import des agents (R11, R12)')]
class ConvertirListeDgtcpCommand extends Command
{
    public function handle(ConvertirListeDgtcp $convertir): int
    {
        try {
            $bilan = $convertir->handle($this->argument('source'), $this->argument('destination'));
        } catch (InvalidArgumentException $exception) {
            $this->components->error($exception->getMessage());

            return self::FAILURE;
        }

        $this->components->twoColumnDetail('Agents écrits', (string) $bilan['lignes']);
        foreach ($bilan['par_structure'] as $structure => $nombre) {
            $this->components->twoColumnDetail("  {$structure}", (string) $nombre);
        }
        foreach ($bilan['anomalies'] as $anomalie) {
            $this->components->warn("{$anomalie['origine']} : {$anomalie['motif']}");
        }

        if (! $this->option('importer')) {
            $this->components->info('Fichier prêt : php artisan agents:importer '.$this->argument('destination'));

            return self::SUCCESS;
        }

        return $this->call('agents:importer', ['fichier' => $this->argument('destination')]);
    }
}
