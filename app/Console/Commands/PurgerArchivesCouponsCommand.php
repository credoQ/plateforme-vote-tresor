<?php

namespace App\Console\Commands;

use App\Actions\Acces\ArchiverCouponsAcces;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('acces:purger-archives')]
#[Description('Supprime les archives ZIP de coupons dont le délai de téléchargement est passé')]
class PurgerArchivesCouponsCommand extends Command
{
    public function handle(ArchiverCouponsAcces $archiver): int
    {
        $supprimees = $archiver->purger();

        $this->components->info($supprimees === 0 ? 'Aucune archive à supprimer.' : "{$supprimees} archive(s) supprimée(s).");

        return self::SUCCESS;
    }
}
