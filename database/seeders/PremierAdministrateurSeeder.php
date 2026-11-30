<?php

namespace Database\Seeders;

use App\Actions\Acces\EnregistrerUtilisateur;
use App\Actions\Acces\GenererCodesAcces;
use App\Enums\Acces\CodeRole;
use App\Models\Agent;
use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * Crée le premier administrateur décrit dans la configuration (PREMIER_ADMIN_* du .env), s'il n'existe pas (R2).
 * C'est un compte technique (identifiant « ADMIN », par exemple), lié à aucun agent : un identifiant qui est le
 * matricule d'un agent est refusé, sinon l'import des agents rattacherait le compte à cet agent. Le compte reçoit son
 * code personnel, affiché une fois dans la console : il se connecte avec ce code en mode « code imprimé », et avec un
 * code envoyé à son adresse en mode e-mail.
 *
 * Idempotent : un compte déjà présent sous cet identifiant n'est pas modifié.
 */
class PremierAdministrateurSeeder extends Seeder
{
    public function run(EnregistrerUtilisateur $enregistrer, GenererCodesAcces $codes): void
    {
        /** @var array{login: ?string, nom: ?string, email: ?string} $administrateur */
        $administrateur = config('app.premier_administrateur');

        if (blank($administrateur['login']) || User::where('login', $administrateur['login'])->exists()) {
            return;
        }

        if (Agent::where('matricule', $administrateur['login'])->exists()) {
            $this->command?->error("L'identifiant {$administrateur['login']} est le matricule d'un agent : choisissez un identifiant technique (ADMIN, par exemple).");

            return;
        }

        $compte = $enregistrer->handle([
            'login' => $administrateur['login'],
            'name' => $administrateur['nom'],
            'email' => $administrateur['email'],
            'roles' => [CodeRole::Administrateur->value],
        ]);
        $compte = $codes->regenerer($compte);

        $this->command?->info("Administrateur {$compte->login} créé, code personnel : ".GenererCodesAcces::formater($compte->code_acces));
    }
}
