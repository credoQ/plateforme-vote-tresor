<?php

namespace Tests\Feature;

use App\Enums\Acces\CodeRole;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use RuntimeException;
use Tests\TestCase;

/**
 * Pages d'erreur personnalisées : une adresse inconnue, un accès refusé ou un incident affichent une page en
 * français dans le gabarit de la plateforme, sans détail technique.
 */
class PagesErreurTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
    }

    public function test_une_adresse_inconnue_affiche_la_page_introuvable(): void
    {
        $this->get('/adresse-inconnue')->assertNotFound()->assertSee('Page introuvable')->assertSee('Retour à l’accueil');
    }

    public function test_un_acces_refuse_affiche_la_page_d_acces_refuse(): void
    {
        $this->actingAs(User::factory()->avecRoles(CodeRole::Electeur)->create());

        $this->get(route('exports.index'))->assertForbidden()->assertSee('Accès refusé');
    }

    public function test_un_incident_affiche_la_page_sans_detail_technique(): void
    {
        config(['app.debug' => false]);
        Route::get('/essai-incident', fn () => throw new RuntimeException('Détail interne à ne pas montrer'));

        $this->get('/essai-incident')->assertServerError()->assertSee('Incident technique')->assertDontSee('Détail interne à ne pas montrer');
    }
}
