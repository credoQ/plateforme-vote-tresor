<?php

namespace Tests\Feature\Http\Comite;

use App\Actions\Resultats\DepouillerScrutin;
use App\Actions\Resultats\TraiterResultatsEnLot;
use App\Actions\Resultats\ValiderResultats;
use App\Actions\Scrutins\ArreterListes;
use App\Actions\Scrutins\FermerScrutin;
use App\Actions\Scrutins\GenererScrutins;
use App\Actions\Scrutins\OuvrirScrutin;
use App\Actions\Suivi\ArchiverDocumentsDePhase;
use App\Actions\Vote\DeposerBulletin;
use App\Enums\Acces\CodeRole;
use App\Enums\Editions\StatutPhase;
use App\Enums\Scrutins\StatutScrutin;
use App\Livewire\Resultats\ResultatsDeLaPhase;
use App\Livewire\Suivi\ArchivesDePhase;
use App\Models\Agent;
use App\Models\Edition;
use App\Models\Export;
use App\Models\Phase;
use App\Models\Scrutin;
use App\Models\Structure;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\View;
use Illuminate\Testing\TestResponse;
use Livewire\Livewire;
use Tests\TestCase;
use ZipArchive;

/**
 * Résultats d'une phase (module 07) : validation et publication groupées des scrutins cochés par le comité, et
 * archives ZIP des procès-verbaux et des résultats définitifs de la phase (module 08).
 */
class ResultatsDeLaPhaseTest extends TestCase
{
    use RefreshDatabase;

    private Phase $phase;

    private Scrutin $departement;

    private Scrutin $structure;

    private User $comite;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        Notification::fake();
        Storage::fake('local');
        $this->travelTo(Carbon::parse('2026-11-18 09:30:00'));

        $edition = Edition::factory()->avecPhases()->enCours()->create([
            'annee' => 2026, 'date_debut' => '2026-11-01', 'date_fin' => '2026-12-31', 'date_gel' => '2026-10-01',
        ]);
        $depuis = Carbon::parse('2020-01-01');
        $atlantique = Agent::factory()->femme()->affecteA(Structure::where('code', 'TD-ATL')->firstOrFail(), $depuis)->create();
        $dia = Agent::factory()->femme()->affecteA(Structure::where('code', 'DIA')->firstOrFail(), $depuis)->create();

        $this->phase = $edition->phase(Phase::PRIMAIRES);
        app(GenererScrutins::class)->handle($this->phase);
        $this->phase->update(['statut' => StatutPhase::Ouverte]);
        app(ArreterListes::class)->handle($this->phase);
        $this->departement = Scrutin::where('code', 'DEP-ATL')->firstOrFail();
        $this->structure = Scrutin::where('code', 'STR-DIA')->firstOrFail();

        foreach ([[$this->departement, $atlantique], [$this->structure, $dia]] as [$scrutin, $votante]) {
            $scrutin->update(['date_heure_ouverture' => now()->subMinute(), 'date_heure_fermeture' => now()->addHours(3)]);
            app(OuvrirScrutin::class)->handle($scrutin->fresh());
            app(DeposerBulletin::class)->handle($votante, $scrutin, $scrutin->candidates()->sole());
        }

        $this->travelTo(Carbon::parse('2026-11-18 13:00:00'));
        foreach ([$this->departement, $this->structure] as $scrutin) {
            app(FermerScrutin::class)->handle($scrutin->fresh());
            app(DepouillerScrutin::class)->handle($scrutin->fresh());
        }

        $this->comite = User::factory()->avecRoles(CodeRole::Comite)->create();
    }

    /**
     * R51 : le comité coche les scrutins dépouillés, les valide en une fois (procès-verbaux numérotés dans l'ordre des
     * codes), puis les publie en une fois une fois leurs procès-verbaux générés.
     */
    public function test_r51_le_comite_valide_puis_publie_les_scrutins_coches(): void
    {
        $this->actingAs($this->comite)->get(route('phases.resultats', $this->phase))->assertOk()->assertSee('Résultats de la phase');

        Livewire::test(ResultatsDeLaPhase::class, ['phase' => $this->phase])
            ->assertSee('DEP-ATL')->assertSee('STR-DIA')
            ->call('basculerTout')
            ->assertSet('selection', [(string) $this->departement->id, (string) $this->structure->id])
            ->call('validerSelection')
            ->assertDispatched('notifier')
            ->assertSet('selection', []);

        $this->assertSame('PV-2026-P1-001', $this->departement->procesVerbal()->sole()->numero);
        $this->assertSame('PV-2026-P1-002', $this->structure->procesVerbal()->sole()->numero);

        Livewire::test(ResultatsDeLaPhase::class, ['phase' => $this->phase])
            ->set('filtre', 'publier')
            ->set('selection', [(string) $this->departement->id, (string) $this->structure->id])
            ->call('publierSelection')
            ->assertDispatched('notifier');

        $this->assertSame(StatutScrutin::ResultatsPublies, $this->departement->fresh()->statut);
        $this->assertSame(StatutScrutin::ResultatsPublies, $this->structure->fresh()->statut);
    }

    /**
     * R51 : un scrutin coché qui ne peut pas suivre l'action est laissé de côté ; un refus n'empêche pas les autres.
     */
    public function test_r51_un_scrutin_non_traitable_est_laisse_de_cote(): void
    {
        $this->actingAs($this->comite);
        app(ValiderResultats::class)->handle($this->structure);

        Livewire::test(ResultatsDeLaPhase::class, ['phase' => $this->phase])
            ->set('selection', [(string) $this->departement->id])
            ->call('publierSelection');
        $this->assertSame(StatutScrutin::Clos, $this->departement->fresh()->statut, 'Un scrutin non validé ne se publie pas.');

        DB::table('proces_verbaux')->where('scrutin_id', $this->structure->id)->update(['fichier' => null]);
        $bilan = app(TraiterResultatsEnLot::class)->publier($this->phase, [$this->departement->id, $this->structure->id]);

        $this->assertSame([], $bilan['traites']);
        $this->assertStringContainsString('procès-verbal', $bilan['refus']['STR-DIA']);
        $this->assertArrayHasKey('DEP-ATL', $bilan['refus']);
    }

    /**
     * R51 : la validation et la publication groupées sont réservées au comité.
     */
    public function test_r51_reserve_la_validation_groupee_au_comite(): void
    {
        $this->actingAs(User::factory()->avecRoles(CodeRole::Observateur)->create());

        $this->get(route('phases.resultats', $this->phase))->assertForbidden();
        Livewire::test(ResultatsDeLaPhase::class, ['phase' => $this->phase])->assertForbidden();
    }

    /**
     * R46, R51, R54 : archives de la phase : les résultats provisoires des scrutins dépouillés non publiés, les
     * procès-verbaux générés, puis les résultats définitifs des seuls scrutins publiés, un PDF par scrutin.
     */
    public function test_r54_archive_les_proces_verbaux_et_les_resultats_definitifs(): void
    {
        $this->actingAs($this->comite);
        Livewire::test(ArchivesDePhase::class, ['phase' => $this->phase])
            ->assertSee('Archives ZIP')->assertSee('Listes électorales')->assertSee('Résultats provisoires')
            ->assertDontSee('Procès-verbaux')->assertDontSee('Résultats définitifs')
            ->call('preparer', Export::PROCES_VERBAUX)->assertDispatched('erreur')
            ->call('preparer', Export::RESULTATS_PROVISOIRES)->assertSee('archive prête, 2 document(s)');
        $provisoires = Export::where('type', Export::RESULTATS_PROVISOIRES)->sole();
        $this->assertCount(2, $this->contenuDuZip($this->get(route('exports.telecharger', $provisoires))->assertOk()->assertDownload('resultats-provisoires-phase-1-primaires-2026.zip')));

        $lot = app(TraiterResultatsEnLot::class);
        $lot->valider($this->phase, [$this->departement->id, $this->structure->id], $this->comite);
        $lot->publier($this->phase, [$this->departement->id]);

        Livewire::test(ArchivesDePhase::class, ['phase' => $this->phase])->assertSee('Procès-verbaux')->assertSee('Résultats définitifs')
            ->call('preparer', Export::PROCES_VERBAUX)->assertSee('archive prête, 2 document(s)');
        $pv = Export::where('type', Export::PROCES_VERBAUX)->sole();
        $this->assertCount(2, $this->contenuDuZip($this->get(route('exports.telecharger', $pv))->assertOk()->assertDownload('proces-verbaux-phase-1-primaires-2026.zip')));

        Livewire::test(ArchivesDePhase::class, ['phase' => $this->phase])->call('preparer', Export::RESULTATS)->assertSee('archive prête, 1 document(s)');
        $this->assertSame(1, app(ArchiverDocumentsDePhase::class)->disponibles($this->phase)[Export::RESULTATS_PROVISOIRES], 'Validé mais pas publié : encore provisoire.');
        $resultats = Export::where('type', Export::RESULTATS)->sole();
        $fichiers = $this->contenuDuZip($this->get(route('exports.telecharger', $resultats))->assertOk()->assertDownload('resultats-definitifs-phase-1-primaires-2026.zip'));
        $this->assertCount(1, $fichiers);
        $this->assertStringContainsString('DEP-ATL', $fichiers[0]);
    }

    /**
     * R48, R52 : l'état des lauréates qualifiées pour la phase suivante, regroupées par pôle, reste provisoire tant
     * que des scrutins de la phase ne sont pas publiés ; il n'existe pas pour la dernière phase.
     */
    public function test_r52_etat_des_laureates_qualifiees_pour_la_phase_suivante(): void
    {
        $donnees = [];
        View::composer('exports.qualifiees', function ($vue) use (&$donnees): void {
            $donnees = $vue->getData();
        });
        $this->actingAs($this->comite);
        $this->get(route('phases.resultats', $this->phase))->assertOk()->assertDontSee('Lauréates qualifiées');
        $lot = app(TraiterResultatsEnLot::class);
        $lot->valider($this->phase, [$this->departement->id, $this->structure->id], $this->comite);
        $lot->publier($this->phase, [$this->departement->id]);
        $this->get(route('phases.resultats', $this->phase))->assertSee('Lauréates qualifiées');
        $this->get(route('editions.show', [$this->phase->edition, 'phase' => 1]))->assertSee('Lauréates qualifiées')->assertSee('Résultats de la phase');

        $this->get(route('exports.qualifiees', $this->phase))->assertOk()->assertDownload('qualifiees-2026-phase-1.pdf');
        $this->assertTrue($donnees['etat']['provisoire']);
        $this->assertSame(1, $donnees['etat']['total']);
        $this->assertSame(['STR-DIA'], array_map(fn (array $s): string => explode(' · ', $s['zone'])[0], $donnees['etat']['enAttente']));

        $lot->publier($this->phase, [$this->structure->id]);
        $this->get(route('exports.qualifiees', $this->phase))->assertOk();
        $this->assertFalse($donnees['etat']['provisoire']);
        $this->assertSame(2, $donnees['etat']['total']);
        $this->assertCount(2, $donnees['etat']['poles'], 'Une lauréate du pôle départemental, une du pôle structures.');

        $this->get(route('exports.qualifiees', $this->phase->edition->phases->last()))->assertNotFound();
        $this->actingAs(User::factory()->pointFocalDe(Structure::where('code', 'DIA')->firstOrFail())->create())
            ->get(route('exports.qualifiees', $this->phase))->assertForbidden();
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

        return $fichiers;
    }
}
