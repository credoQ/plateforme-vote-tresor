<?php

namespace Tests\Feature\Livewire;

use App\Enums\Acces\CodeRole;
use App\Enums\Scrutins\StatutCandidate;
use App\Livewire\Resultats\Palmares;
use App\Models\Agent;
use App\Models\Candidate;
use App\Models\Edition;
use App\Models\Inscription;
use App\Models\Structure;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Espace électeur en Livewire : candidature sans retrait par la candidate, palmarès filtré.
 */
class EspaceElecteurTest extends TestCase
{
    use RefreshDatabase;

    /**
     * R32 : la candidate garde la main sur sa photo, mais ne retire plus elle-même sa candidature.
     */
    public function test_r32_la_candidate_ne_retire_pas_sa_candidature_depuis_son_espace(): void
    {
        $candidate = Candidate::factory()->create();
        Inscription::factory()->create(['scrutin_id' => $candidate->scrutin_id, 'agent_id' => $candidate->agent_id, 'structure_id' => Structure::where('code', 'DIA')->value('id')]);
        $elle = User::factory()->pourAgent($candidate->agent)->avecRoles(CodeRole::Electeur)->create();

        $this->actingAs($elle)->post(route('candidatures.desister', $candidate))->assertForbidden();

        $this->assertSame(StatutCandidate::Active, $candidate->fresh()->statut);
        $this->assertTrue($elle->can('changerPhoto', $candidate));
    }

    public function test_le_palmares_change_d_edition_sans_rechargement(): void
    {
        Edition::factory()->avecPhases()->create(['annee' => 2031, 'libelle' => 'Édition 2031']);
        Edition::factory()->avecPhases()->enCours()->create(['annee' => 2032, 'libelle' => 'Édition 2032']);

        Livewire::actingAs(User::factory()->pourAgent(Agent::factory()->create())->avecRoles(CodeRole::Electeur)->create())
            ->test(Palmares::class)
            ->assertSee('Édition 2032')
            ->set('annee', '2031')
            ->assertSee('Édition 2031')->assertSet('phase', '');
    }
}
