<?php

namespace App\Console\Commands;

use App\Actions\Acces\GenererCodesAcces;
use App\Models\User;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Nouveau code personnel d'un compte, en mode « code imprimé » (code perdu, ou administrateur qui n'a pas noté le
 * sien) : l'ancien code cesse aussitôt de fonctionner. La régénération est tracée au journal (R56), jamais le code.
 */
#[Signature('acces:nouveau-code {login : Identifiant du compte (ADMIN, ou matricule de l\'agent)}')]
#[Description('Donne un nouveau code personnel à un compte et l\'affiche ; l\'ancien code ne fonctionne plus')]
class NouveauCodeAccesCommand extends Command
{
    public function handle(GenererCodesAcces $codes): int
    {
        $compte = User::where('login', trim($this->argument('login')))->first();

        if ($compte === null) {
            $this->components->error("Aucun compte sous l'identifiant {$this->argument('login')}.");

            return self::FAILURE;
        }

        $compte = $codes->regenerer($compte);

        $this->components->info("Nouveau code de {$compte->login} : ".GenererCodesAcces::formater($compte->code_acces));
        if (! $compte->actif) {
            $this->components->warn('Ce compte est désactivé : il ne pourra se connecter qu’une fois réactivé.');
        }

        return self::SUCCESS;
    }
}
