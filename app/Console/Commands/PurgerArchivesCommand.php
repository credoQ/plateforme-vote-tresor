<?php

namespace App\Console\Commands;

use App\Actions\Suivi\PreparerExports;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('archives:purger')]
#[Description('Supprime les archives de « Mes exports » dont le délai de téléchargement est passé')]
class PurgerArchivesCommand extends Command
{
    public function handle(PreparerExports $exports): int
    {
        $supprimees = $exports->purger();

        $this->components->info($supprimees === 0 ? 'Aucune archive à supprimer.' : "{$supprimees} archive(s) supprimée(s).");

        return self::SUCCESS;
    }
}
