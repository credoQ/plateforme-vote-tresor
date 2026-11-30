<?php

namespace Tests\Feature\Livewire;

use App\Actions\Documents\LienVerification;
use App\Actions\Documents\LignesExport;
use App\Actions\Scrutins\GenererScrutins;
use App\Enums\Acces\CodeRole;
use App\Livewire\Suivi\ArchivesDePhase;
use App\Models\Affectation;
use App\Models\Agent;
use App\Models\Edition;
use App\Models\Export;
use App\Models\Phase;
use App\Models\Scrutin;
use App\Models\Structure;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Livewire\Livewire;
use Tests\TestCase;
use ZipArchive;

/**
 * Archives ZIP d'une phase (module 08) : un PDF par scrutin pour les listes électorales, avec les zones de vote sans
 * scrutin, et pour les candidates ; téléchargeables deux heures par leur auteur (comité, administrateur, observateur).
 */
class ArchivesDePhaseTest extends TestCase
{
    use RefreshDatabase;

    private Phase $phase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        $edition = Edition::factory()->avecPhases()->enCours()->create([
            'annee' => 2026, 'date_debut' => '2026-11-01', 'date_fin' => '2026-12-31', 'date_gel' => '2026-10-01',
        ]);
        $this->phase = $edition->phase(Phase::PRIMAIRES);

        $this->agent('F', 'DIA');
        $this->agent('F', 'TD-ATL');
        $this->agent('M', 'DMG');
    }

    /**
     * R22, R28 : les listes de tous les scrutins, et les agents de la zone sans femme (DMG) dans un dossier à part.
     */
    public function test_r22_archive_les_listes_de_tous_les_scrutins_et_des_zones_sans_scrutin(): void
    {
        $this->actingAs(User::factory()->avecRoles(CodeRole::Observateur)->create());

        Livewire::test(ArchivesDePhase::class, ['phase' => $this->phase])->call('preparer', 'listes')->assertDispatched('erreur');

        app(GenererScrutins::class)->handle($this->phase);
        Livewire::test(ArchivesDePhase::class, ['phase' => $this->phase])->call('preparer', 'listes')
            ->assertDispatched('notifier')->assertSee('archive prête, 3 document(s)');

        $archive = Export::sole();
        $this->assertSame(Export::LISTES, $archive->type);
        $fichiers = $this->contenuDuZip($this->get(route('exports.telecharger', $archive))->assertOk()->assertDownload('listes-electorales-phase-1-primaires-2026.zip'));
        $this->assertSame([
            'Scrutins/DEP-ATL - Scrutin départemental - Atlantique.pdf',
            "Scrutins/STR-DIA - Scrutin de structure - Direction de l'Informatique et des Archives.pdf",
            'Zones sans scrutin/STR-DMG - Scrutin de structure - Direction des Moyens généraux.pdf',
        ], $fichiers);
        $this->get(route('exports.telecharger', $archive))->assertOk();

        $this->travel(Export::DUREE_HEURES * 60 + 1)->minutes();
        $this->get(route('exports.telecharger', $archive))->assertNotFound();
        $this->artisan('archives:purger')->expectsOutputToContain('1 archive(s) supprimée(s)')->assertSuccessful();
        $this->assertSame([], Storage::disk('local')->allFiles('exports'));
    }

    /**
     * R28 : la liste des candidates de chaque scrutin, vérifiable en ligne par le QR code du PDF.
     */
    public function test_r28_archive_les_candidates_de_chaque_scrutin_et_les_rend_verifiables(): void
    {
        app(GenererScrutins::class)->handle($this->phase);
        $this->actingAs(User::factory()->avecRoles(CodeRole::Comite)->create());

        Livewire::test(ArchivesDePhase::class, ['phase' => $this->phase])->call('preparer', 'candidates')->assertSee('archive prête, 2 document(s)');
        $this->assertCount(2, $this->contenuDuZip($this->get(route('exports.telecharger', Export::sole()))->assertOk()));

        $scrutin = Scrutin::where('code', 'STR-DIA')->sole();
        $lignes = app(LignesExport::class)->candidates($scrutin)['lignes'];
        $this->assertSame('Active', $lignes[0][5]);
        $this->get(app(LienVerification::class)->export('candidates', $scrutin, app(LignesExport::class)->empreinte($lignes), count($lignes), now()))
            ->assertOk()->assertSee('Liste des candidates')->assertSee('conforme');
    }

    public function test_reserve_les_archives_au_comite_a_l_administrateur_et_a_l_observateur(): void
    {
        $this->actingAs(User::factory()->avecRoles(CodeRole::Electeur)->create());

        Livewire::test(ArchivesDePhase::class, ['phase' => $this->phase])->assertForbidden();
        $this->get(route('exports.telecharger', Export::factory()->prete()->create()))->assertForbidden();
    }

    private function agent(string $sexe, string $structure): Agent
    {
        $agent = Agent::factory()->{$sexe === 'F' ? 'femme' : 'homme'}()->create();
        Affectation::factory()->for($agent)->for(Structure::where('code', $structure)->firstOrFail())->create(['date_debut' => '2020-01-01']);

        return $agent;
    }

    /**
     * @return list<string>
     */
    private function contenuDuZip(TestResponse $reponse): array
    {
        $zip = new ZipArchive;
        $zip->open($reponse->baseResponse->getFile()->getPathname());
        $fichiers = [];
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $fichiers[] = $zip->getNameIndex($i);
        }
        $zip->close();
        sort($fichiers);

        return $fichiers;
    }
}
