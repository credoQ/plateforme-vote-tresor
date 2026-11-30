<?php

namespace App\Actions\Acces;

use App\Enums\Acces\CodeRole;
use App\Models\User;
use Illuminate\Auth\Events\Failed;
use Illuminate\Validation\ValidationException;

/**
 * Connexion du mode « code imprimé » : matricule et code personnel du coupon (GenererCodesAcces). Compte actif
 * seulement ; comparaison à temps constant. Un échec est journalisé comme une connexion échouée. Avec auth.code_libre
 * (essais uniquement), n'importe quel code saisi est accepté pour un compte actif, même sans code généré, sauf pour
 * un administrateur ou un membre du comité, qui garde son vrai code.
 */
class VerifierCodeAcces
{
    /**
     * @throws ValidationException
     */
    public function handle(string $login, string $code): User
    {
        $utilisateur = User::where('login', trim($login))->where('actif', true)->first();
        $saisi = GenererCodesAcces::normaliser($code);

        // Essais : avec auth.code_libre, tout code saisi est accepté pour un compte actif, sauf un administrateur ou un membre du comité.
        $codeLibre = config('auth.code_libre') && $utilisateur !== null && ! $utilisateur->aLeRole(CodeRole::Administrateur, CodeRole::Comite);

        $valide = $utilisateur !== null
            && $saisi !== ''
            && ($codeLibre || ($utilisateur->code_acces !== null && hash_equals($utilisateur->code_acces, $saisi)));

        if (! $valide) {
            event(new Failed('web', $utilisateur, ['login' => $login]));

            throw ValidationException::withMessages(['code' => 'Matricule ou code incorrect. Vérifiez votre coupon, ou adressez-vous au comité.']);
        }

        return $utilisateur;
    }
}
