<?php

namespace Tests\Feature\Acces;

use App\Actions\Acces\GenererCodesAcces;
use App\Actions\Acces\VerifierCodeAcces;
use App\Enums\Acces\CodeRole;
use App\Enums\Audit\ActionAuditee;
use App\Models\JournalAudit;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class NouveauCodeAccesCommandTest extends TestCase
{
    use RefreshDatabase;

    /**
     * R56 : le nouveau code remplace l'ancien, et la régénération est tracée au journal sans le code.
     */
    public function test_r56_donne_un_nouveau_code_et_invalide_l_ancien(): void
    {
        $compte = User::factory()->avecRoles(CodeRole::Administrateur)->create(['login' => 'ADMIN', 'code_acces' => 'ANCIEN23']);

        $this->artisan('acces:nouveau-code', ['login' => 'ADMIN'])->expectsOutputToContain('Nouveau code de ADMIN')->assertSuccessful();

        $code = $compte->refresh()->code_acces;
        $this->assertNotSame('ANCIEN23', $code);
        $this->assertTrue(app(VerifierCodeAcces::class)->handle('ADMIN', GenererCodesAcces::formater($code))->is($compte));
        $this->assertSame(['login' => 'ADMIN'], JournalAudit::where('action', ActionAuditee::CodeAccesRegenere->value)->sole()->details);

        $this->expectException(ValidationException::class);
        app(VerifierCodeAcces::class)->handle('ADMIN', 'ANCIEN23');
    }

    public function test_signale_un_identifiant_inconnu(): void
    {
        $this->artisan('acces:nouveau-code', ['login' => 'INCONNU'])->expectsOutputToContain('Aucun compte')->assertFailed();
    }
}
