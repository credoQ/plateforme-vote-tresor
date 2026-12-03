<?php

namespace Tests\Feature\Suivi;

use App\Actions\Resultats\DepouillerScrutin;
use App\Actions\Scrutins\ArreterListes;
use App\Actions\Scrutins\FermerScrutin;
use App\Actions\Scrutins\GenererScrutins;
use App\Actions\Scrutins\OuvrirScrutin;
use App\Actions\Vote\DeposerBulletin;
use App\Enums\Acces\CodeRole;
use App\Enums\Editions\Decoupage;
use App\Enums\Editions\StatutPhase;
use App\Livewire\Scrutins\ContenuDuScrutin;
use App\Models\Agent;
use App\Models\Candidate;
use App\Models\Edition;
use App\Models\Phase;
use App\Models\Scrutin;
use App\Models\Structure;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\View;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Émargement nominatif (qui a voté, qui n'a pas voté) et point PDF d'un scrutin (module 08).
 */
class EmargementEtPointTest extends TestCase
{
    use RefreshDatabase;

    private Scrutin $scrutin;

    private Agent $votante;

    private Agent $abstentionniste;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        Notification::fake();
        $this->travelTo(Carbon::parse('2026-11-18 09:30:00'));

        $edition = Edition::factory()->avecPhases()->enCours()->create([
            'annee' => 2026, 'date_debut' => '2026-11-01', 'date_fin' => '2026-12-31', 'date_gel' => '2026-10-01',
        ]);
        $depuis = Carbon::parse('2020-01-01');
        $this->votante = Agent::factory()->femme()->affecteA(Structure::where('code', 'TD-ATL')->firstOrFail(), $depuis)->create();
        $this->abstentionniste = Agent::factory()->homme()->affecteA(Structure::where('code', 'TC-OUIDAH')->firstOrFail(), $depuis)->create();
        Agent::factory()->femme()->affecteA(Structure::where('code', 'DIA')->firstOrFail(), $depuis)->create();

        app(GenererScrutins::class)->handle($edition->phase(Phase::PRIMAIRES));
        $edition->phase(Phase::PRIMAIRES)->update(['statut' => StatutPhase::Ouverte]);
        $this->scrutin = Scrutin::where('code', 'DEP-ATL')->firstOrFail();
        app(ArreterListes::class)->handle($this->scrutin->phase);
        $this->scrutin->update(['date_heure_ouverture' => now()->subMinute(), 'date_heure_fermeture' => now()->addHours(3)]);
        app(OuvrirScrutin::class)->handle($this->scrutin);
        app(DeposerBulletin::class)->handle($this->votante, $this->scrutin, $this->scrutin->candidates()->sole());
        $this->scrutin->refresh();
    }

    /**
     * R46 : pendant le vote, le comité voit qui a voté et qui n'a pas encore voté, pour relancer les électeurs ;
     * le créneau du vote reste à l'heure près (R43).
     */
    public function test_r46_l_emargement_nominatif_se_consulte_pendant_le_vote(): void
    {
        $composant = Livewire::actingAs(User::factory()->avecRoles(CodeRole::Comite)->create())
            ->withQueryParams(['onglet' => 'emargement'])
            ->test(ContenuDuScrutin::class, ['scrutin' => $this->scrutin])
            ->assertSee('Émargement')
            ->assertSee($this->votante->nomComplet())->assertSee('A voté')->assertSee('18/11/2026, entre 10 h et 11 h')
            ->assertSee($this->abstentionniste->nomComplet())->assertSee('N’a pas voté')
            ->assertSee('1 votant(s) · 1 n’ont pas voté · 50,0 %');

        $composant->set('statutEmargement', 'abstentions')
            ->assertSee($this->abstentionniste->nomComplet())->assertDontSee($this->votante->nomComplet());
    }

    /**
     * R46 : avant l'ouverture du vote, il n'y a pas d'émargement à consulter.
     */
    public function test_r46_pas_d_emargement_avant_l_ouverture(): void
    {
        $nonOuvert = Scrutin::where('code', 'STR-DIA')->firstOrFail();
        $comite = User::factory()->avecRoles(CodeRole::Comite)->create();

        Livewire::actingAs($comite)->withQueryParams(['onglet' => 'emargement'])
            ->test(ContenuDuScrutin::class, ['scrutin' => $nonOuvert])
            ->assertSet('onglet', 'candidates')->assertDontSee('Émargement');
        $this->actingAs($comite)->get(route('exports.emargement', $nonOuvert))->assertNotFound();
    }

    /**
     * R4 : le point focal ne voit que l'émargement de sa structure ; un électeur n'y a pas accès.
     */
    public function test_r4_le_point_focal_ne_voit_que_l_emargement_de_sa_structure(): void
    {
        $pointFocal = User::factory()->pointFocalDe(Structure::where('code', 'TC-OUIDAH')->firstOrFail())->create();

        Livewire::actingAs($pointFocal)->withQueryParams(['onglet' => 'emargement'])
            ->test(ContenuDuScrutin::class, ['scrutin' => $this->scrutin])
            ->assertSee($this->abstentionniste->nomComplet())->assertDontSee($this->votante->nomComplet());

        $export = $this->actingAs($pointFocal)->get(route('exports.emargement', $this->scrutin))->assertOk()->streamedContent();
        $this->assertStringContainsString($this->abstentionniste->matricule, $export);
        $this->assertStringNotContainsString($this->votante->matricule, $export);

        $electeur = User::factory()->pourAgent($this->votante)->avecRoles(CodeRole::Electeur)->create();
        $this->actingAs($electeur)->get(route('exports.emargement', $this->scrutin))->assertForbidden();
        $this->get(route('exports.point', $this->scrutin))->assertForbidden();
    }

    /**
     * R46 : l'émargement s'exporte en CSV, Excel ou PDF, entier ou filtré (votants, abstentions).
     */
    public function test_r46_exporte_l_emargement_entier_ou_filtre(): void
    {
        $this->actingAs(User::factory()->avecRoles(CodeRole::Comite)->create());

        $tous = $this->get(route('exports.emargement', $this->scrutin))->assertOk()->streamedContent();
        $this->assertStringContainsString('Émargement', $tous);
        $this->assertStringContainsString($this->votante->matricule.';', $tous);
        $this->assertStringContainsString('N’a pas voté', $tous);

        $votants = $this->get(route('exports.emargement', [$this->scrutin, 'statut' => 'votants']))->assertOk()->assertDownload('emargement-dep-atl-votants.csv')->streamedContent();
        $this->assertStringContainsString($this->votante->matricule, $votants);
        $this->assertStringNotContainsString($this->abstentionniste->matricule, $votants);

        $this->get(route('exports.emargement', [$this->scrutin, 'format' => 'xlsx']))->assertOk()->assertDownload('emargement-dep-atl.xlsx');
        $pdf = $this->get(route('exports.emargement', [$this->scrutin, 'format' => 'pdf']))->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('%PDF', $pdf->getContent());
    }

    /**
     * R46, R54 : le point PDF donne la participation, par structure et par heure, sans aucune voix pendant le vote ;
     * les voix apparaissent après le dépouillement pour le comité, et pour tous une fois les résultats publiés.
     */
    public function test_r46_le_point_pdf_ne_montre_les_voix_qu_apres_le_depouillement(): void
    {
        $donnees = [];
        View::composer('exports.point-scrutin', function ($vue) use (&$donnees): void {
            $donnees = $vue->getData();
        });
        $comite = User::factory()->avecRoles(CodeRole::Comite)->create();
        $pointFocal = User::factory()->pointFocalDe(Structure::where('code', 'TD-ATL')->firstOrFail())->create();

        $reponse = $this->actingAs($comite)->get(route('exports.point', [$this->scrutin, 'emargement' => 1]));
        $reponse->assertOk()->assertHeader('Content-Type', 'application/pdf')->assertDownload('point-dep-atl.pdf');
        $this->assertStringStartsWith('%PDF', $reponse->getContent());
        $this->assertSame(['inscrits' => 2, 'votants' => 1, 'abstentions' => 1, 'taux' => 50.0], $donnees['point']['participation']);
        $this->assertSame([['libelle' => '10 h – 11 h', 'votes' => 1, 'part' => 100.0]], $donnees['point']['heures']);
        $this->assertSame(['TC-OUIDAH', 'TD-ATL'], array_column($donnees['point']['structures'], 'code'));
        $this->assertFalse($donnees['avecVoix']);
        $this->assertNull($donnees['point']['candidates'][0]['voix'], 'Aucune voix pendant le vote.');
        $this->assertCount(2, $donnees['emargement']['lignes'], 'L’émargement en annexe.');

        $this->travelTo(Carbon::parse('2026-11-18 13:00:00'));
        app(FermerScrutin::class)->handle($this->scrutin);
        app(DepouillerScrutin::class)->handle($this->scrutin->fresh());

        $this->actingAs($comite)->get(route('exports.point', $this->scrutin))->assertOk();
        $this->assertTrue($donnees['avecVoix']);
        $this->assertTrue($donnees['provisoire']);
        $this->assertSame(1, $donnees['point']['candidates'][0]['voix']);

        $this->actingAs($pointFocal)->get(route('exports.point', $this->scrutin))->assertOk();
        $this->assertFalse($donnees['avecVoix'], 'Avant la publication, le point focal ne voit pas les voix.');
        $this->assertTrue($donnees['restreint']);
    }

    /**
     * R46, R54 : le point sur l'édition donne la participation de chaque phase et de chaque scrutin ; les lauréates
     * n'apparaissent qu'après le dépouillement, provisoires jusqu'à la publication. Le point focal n'y a pas accès.
     */
    public function test_r46_le_point_sur_l_edition_resume_chaque_phase_et_chaque_scrutin(): void
    {
        $donnees = [];
        View::composer('exports.point-edition', function ($vue) use (&$donnees): void {
            $donnees = $vue->getData();
        });
        $edition = $this->scrutin->phase->edition;
        $comite = User::factory()->avecRoles(CodeRole::Comite)->create();

        $reponse = $this->actingAs($comite)->get(route('exports.point-edition', $edition));
        $reponse->assertOk()->assertHeader('Content-Type', 'application/pdf')->assertDownload('point-edition-2026.pdf');
        $this->assertStringStartsWith('%PDF', $reponse->getContent());
        $this->assertSame(['inscrits' => 3, 'votants' => 1, 'taux' => 33.3], $donnees['point']['global']);
        $primaires = $donnees['point']['phases'][0];
        $this->assertSame([3, 1], [$primaires['inscrits'], $primaires['votants']]);
        $ligne = collect($primaires['scrutins'])->firstWhere('code', 'DEP-ATL');
        $this->assertSame([2, 1, 50.0], [$ligne['inscrits'], $ligne['votants'], $ligne['taux']]);
        $this->assertSame([], $ligne['laureates'], 'Aucune lauréate pendant le vote.');

        $this->travelTo(Carbon::parse('2026-11-18 13:00:00'));
        app(FermerScrutin::class)->handle($this->scrutin);
        app(DepouillerScrutin::class)->handle($this->scrutin->fresh());

        $this->actingAs(User::factory()->avecRoles(CodeRole::Observateur)->create())->get(route('exports.point-edition', $edition))->assertOk();
        $ligne = collect($donnees['point']['phases'][0]['scrutins'])->firstWhere('code', 'DEP-ATL');
        $this->assertSame([$this->votante->nomComplet()], $ligne['laureates']);
        $this->assertTrue($ligne['provisoire']);

        $pointFocal = User::factory()->pointFocalDe(Structure::where('code', 'TD-ATL')->firstOrFail())->create();
        $this->actingAs($pointFocal)->get(route('exports.point-edition', $edition))->assertForbidden();
    }

    /**
     * R48, R49 : le point sur la phase signale, une fois le vote terminé, les scrutins à départager (candidates ex
     * æquo et leurs voix) et ceux qui n'ont eu aucun votant ; un scrutin sans votant n'a ni lauréate ni égalité à
     * départager. Le point est réservé aux profils qui suivent toute la DGTCP.
     */
    public function test_r49_le_point_sur_la_phase_signale_les_ex_aequo_et_les_scrutins_sans_votant(): void
    {
        $donnees = [];
        View::composer('exports.point-phase', function ($vue) use (&$donnees): void {
            $donnees = $vue->getData();
        });
        $phase = $this->scrutin->phase;
        $this->scrutin->college->update(['decoupage' => Decoupage::Ensemble]);
        $rivale = Candidate::factory()->create(['scrutin_id' => $this->scrutin->id]);
        app(DeposerBulletin::class)->handle($this->abstentionniste, $this->scrutin, $rivale);
        $sansVotant = Scrutin::where('code', 'STR-DIA')->firstOrFail();
        Candidate::factory()->create(['scrutin_id' => $sansVotant->id]);
        $sansVotant->update(['date_heure_ouverture' => now()->subMinute(), 'date_heure_fermeture' => now()->addHours(3)]);
        app(OuvrirScrutin::class)->handle($sansVotant->fresh());
        $comite = User::factory()->avecRoles(CodeRole::Comite)->create();

        $reponse = $this->actingAs($comite)->get(route('exports.point-phase', $phase));
        $reponse->assertOk()->assertHeader('Content-Type', 'application/pdf')->assertDownload('point-2026-phase-1.pdf');
        $this->assertFalse($donnees['point']['attention']['visible'], 'Rien à signaler pendant le vote.');

        $this->travelTo(Carbon::parse('2026-11-18 13:00:00'));
        foreach ([$this->scrutin, $sansVotant] as $scrutin) {
            app(FermerScrutin::class)->handle($scrutin->fresh());
            app(DepouillerScrutin::class)->handle($scrutin->fresh());
        }

        $this->assertFalse((bool) $sansVotant->procesVerbal()->sole()->egalite_a_departager, 'R48 : sans votant, rien à départager.');
        $this->assertSame(0, $sansVotant->candidates()->where('est_laureate', true)->count(), 'R48 : sans votant, aucune lauréate.');

        $this->actingAs($comite)->get(route('exports.point-phase', $phase))->assertOk();
        $attention = $donnees['point']['attention'];
        $this->assertTrue($attention['visible']);
        $this->assertSame(['STR-DIA'], array_column($attention['sansVotant'], 'code'));
        $this->assertTrue(collect($donnees['point']['scrutins'])->firstWhere('code', 'STR-DIA')['sansVotant']);
        $this->assertSame(['DEP-ATL'], array_column($attention['egalites'], 'code'));
        $this->assertSame(1, $attention['egalites'][0]['voix']);
        $this->assertEqualsCanonicalizing([$this->votante->nomComplet(), $rivale->agent->nomComplet()], $attention['egalites'][0]['candidates']);
        $this->assertSame(['DEP-ATL', 'STR-DIA'], array_column($donnees['point']['scrutins'], 'code'), 'Classés par taux décroissant.');
        $this->assertSame([], $donnees['point']['scrutins'][0]['structures'], 'Sans détail par structure par défaut.');

        $this->get(route('exports.point-phase', [$phase, 'structures' => 1]))->assertOk()->assertDownload('point-2026-phase-1-par-structure.pdf');
        $this->assertTrue($donnees['parStructure']);
        foreach ($donnees['point']['scrutins'] as $scrutin) {
            $this->assertNotEmpty($scrutin['structures']);
            $this->assertSame($scrutin['inscrits'], array_sum(array_column($scrutin['structures'], 'inscrits')), 'Chaque inscrit compté dans sa structure.');
            $this->assertSame($scrutin['votants'], array_sum(array_column($scrutin['structures'], 'votants')));
            $taux = array_column($scrutin['structures'], 'taux');
            $this->assertSame($taux, collect($taux)->sortDesc()->values()->all(), 'Structures au plus fort taux d’abord.');
        }

        $pointFocal = User::factory()->pointFocalDe(Structure::where('code', 'DIA')->firstOrFail())->create();
        $this->actingAs($pointFocal)->get(route('exports.point-phase', $phase))->assertForbidden();
    }

    /**
     * R51, R54 : dès le dépouillement, le comité imprime l'état des résultats, provisoire tant qu'ils ne sont pas
     * validés ; le point focal ne le voit qu'après la publication.
     */
    public function test_r54_etat_des_resultats_provisoires_apres_le_depouillement(): void
    {
        $donnees = [];
        View::composer('exports.etat-resultats', function ($vue) use (&$donnees): void {
            $donnees = $vue->getData();
        });
        $comite = User::factory()->avecRoles(CodeRole::Comite)->create();
        $this->actingAs($comite)->get(route('exports.etat-resultats', $this->scrutin))->assertNotFound();

        $this->travelTo(Carbon::parse('2026-11-18 13:00:00'));
        app(FermerScrutin::class)->handle($this->scrutin);
        app(DepouillerScrutin::class)->handle($this->scrutin->fresh());

        $reponse = $this->actingAs($comite)->get(route('exports.etat-resultats', $this->scrutin));
        $reponse->assertOk()->assertHeader('Content-Type', 'application/pdf')->assertDownload('etat-resultats-provisoires-dep-atl.pdf');
        $this->assertStringStartsWith('%PDF', $reponse->getContent());
        $this->assertTrue($donnees['etat']['provisoire']);
        $this->assertSame(['inscrits' => 2, 'votants' => 1, 'blancs' => 0, 'exprimes' => 1, 'taux' => 50.0], $donnees['etat']['chiffres']);
        $this->assertSame(1, $donnees['etat']['candidates'][0]['voix']);

        $pointFocal = User::factory()->pointFocalDe(Structure::where('code', 'TD-ATL')->firstOrFail())->create();
        $this->actingAs($pointFocal)->get(route('exports.etat-resultats', $this->scrutin))->assertForbidden();
    }
}
