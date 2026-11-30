<?php

namespace Tests\Feature\Livewire;

use App\Enums\Acces\CodeRole;
use App\Enums\Suivi\StatutExport;
use App\Livewire\Suivi\IndicateurExports;
use App\Livewire\Suivi\MesExports;
use App\Models\Export;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * « Mes exports » (module 08) : chacun retrouve ses seules archives, les retélécharge jusqu'à leur expiration ou les
 * retire ; l'indicateur de l'en-tête prévient quand une archive suivie est prête.
 */
class MesExportsTest extends TestCase
{
    use RefreshDatabase;

    private User $comite;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        Storage::fake('local');
        $this->comite = User::factory()->avecRoles(CodeRole::Comite)->create();
    }

    public function test_liste_les_seules_archives_de_la_personne_et_permet_de_les_retirer(): void
    {
        $prete = $this->archive(['libelle' => 'Listes électorales · Primaires 2026']);
        $expiree = $this->archive(['libelle' => 'Candidates · Primaires 2026', 'expire_le' => now()->subMinute()]);
        Export::factory()->prete()->create(['libelle' => 'Archive d’un autre compte']);

        $this->actingAs($this->comite)->get(route('exports.index'))->assertOk()->assertSee('Mes exports');

        Livewire::test(MesExports::class)
            ->assertSee('Listes électorales · Primaires 2026')->assertSee('Candidates · Primaires 2026')->assertSee('Expirée')
            ->assertDontSee('Archive d’un autre compte')
            ->set('statut', 'EXPIREE')->assertDontSee('Listes électorales · Primaires 2026')->assertSee('Candidates · Primaires 2026')
            ->set('statut', '')->call('retirer', $prete->id)->assertDispatched('notifier')->assertDontSee('Listes électorales · Primaires 2026');

        $this->assertModelMissing($prete);
        $this->assertFalse(Storage::disk('local')->exists($prete->cheminArchive()), 'Le fichier retiré est supprimé du serveur.');
        $this->get(route('exports.telecharger', $expiree))->assertNotFound();
    }

    public function test_l_indicateur_previent_quand_une_archive_suivie_est_prete(): void
    {
        $this->actingAs($this->comite);
        $archive = Export::factory()->for($this->comite, 'auteur')->create(['libelle' => 'Coupons d’accès, un fichier par personne']);

        $indicateur = Livewire::test(IndicateurExports::class)->assertSet('suivies', [$archive->id])->assertSee('0 / 10');

        $archive->update(['statut' => StatutExport::Prete, 'expire_le' => now()->addHours(2)]);
        Storage::disk('local')->put($archive->cheminArchive(), 'zip');

        $indicateur->call('verifier')->assertDispatched('notifier')->assertSet('suivies', [])->assertSee('1 archive(s) prête(s) à télécharger');
    }

    public function test_reserve_mes_exports_au_comite_a_l_administrateur_et_a_l_observateur(): void
    {
        $this->actingAs(User::factory()->avecRoles(CodeRole::Electeur)->create());

        $this->get(route('exports.index'))->assertForbidden();
        Livewire::test(MesExports::class)->assertForbidden();
    }

    /**
     * @param  array<string, mixed>  $attributs
     */
    private function archive(array $attributs): Export
    {
        $export = Export::factory()->prete()->for($this->comite, 'auteur')->create($attributs);
        Storage::disk('local')->put($export->cheminArchive(), 'zip');

        return $export;
    }
}
