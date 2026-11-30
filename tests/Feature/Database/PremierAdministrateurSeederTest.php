<?php

namespace Tests\Feature\Database;

use App\Actions\Acces\VerifierCodeAcces;
use App\Enums\Acces\CodeRole;
use App\Models\Agent;
use App\Models\User;
use Database\Seeders\PremierAdministrateurSeeder;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PremierAdministrateurSeederTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesSeeder::class);
    }

    /**
     * R2 : le compte décrit dans la configuration est créé administrateur, une seule fois, lié à aucun agent et muni de
     * son code personnel.
     */
    public function test_r2_cree_le_premier_administrateur_une_seule_fois_avec_son_code(): void
    {
        config(['app.premier_administrateur' => ['login' => 'ADMIN', 'nom' => 'Administrateur', 'email' => 'admin@exemple.bj']]);

        $this->seed(PremierAdministrateurSeeder::class);
        $code = User::sole()->code_acces;
        $this->seed(PremierAdministrateurSeeder::class);

        $compte = User::sole();
        $this->assertSame('ADMIN', $compte->login);
        $this->assertNull($compte->agent_id);
        $this->assertSame('admin@exemple.bj', $compte->email);
        $this->assertSame([CodeRole::Administrateur->value], $compte->roles->pluck('code')->map->value->all());
        $this->assertSame($code, $compte->code_acces, 'Le code n’est pas changé par un nouveau passage.');
        $this->assertTrue(app(VerifierCodeAcces::class)->handle('ADMIN', $code)->is($compte));
    }

    /**
     * R2, R3 : le premier administrateur n'est pas un agent ; un matricule comme identifiant est refusé.
     */
    public function test_r2_refuse_le_matricule_d_un_agent_comme_identifiant(): void
    {
        $agent = Agent::factory()->create();
        config(['app.premier_administrateur' => ['login' => $agent->matricule, 'nom' => 'Administrateur', 'email' => 'admin@exemple.bj']]);

        $this->seed(PremierAdministrateurSeeder::class);

        $this->assertFalse(User::where('login', $agent->matricule)->whereHas('roles', fn ($q) => $q->where('code', CodeRole::Administrateur->value))->exists());
    }

    public function test_ne_cree_aucun_compte_sans_configuration(): void
    {
        config(['app.premier_administrateur' => ['login' => null, 'nom' => null, 'email' => null]]);

        $this->seed(PremierAdministrateurSeeder::class);

        $this->assertDatabaseCount('users', 0);
    }
}
