<?php

namespace Tests\Feature\Actions\Editions;

use App\Actions\Resultats\DepouillerScrutin;
use App\Actions\Resultats\PublierResultats;
use App\Actions\Resultats\ValiderResultats;
use App\Actions\Scrutins\ArreterListes;
use App\Actions\Scrutins\FermerScrutin;
use App\Actions\Scrutins\GenererScrutins;
use App\Actions\Scrutins\OuvrirScrutin;
use App\Actions\Vote\DeposerBulletin;
use App\Enums\Audit\ActionAuditee;
use App\Enums\Editions\StatutPhase;
use App\Jobs\Resultats\GenererFichierProcesVerbal;
use App\Models\Agent;
use App\Models\Edition;
use App\Models\Phase;
use App\Models\Scrutin;
use App\Models\Structure;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Suppression d'une édition d'essai avant l'édition réelle (commande editions:supprimer).
 */
class SupprimerEditionTest extends TestCase
{
    use RefreshDatabase;

    public function test_supprime_une_edition_d_essai_avec_ses_votes_et_resultats_publies_et_garde_le_journal(): void
    {
        Notification::fake();
        Storage::fake('local');
        $this->travelTo(Carbon::parse('2026-11-18 09:30:00'));
        $edition = Edition::factory()->avecPhases()->enCours()->create([
            'annee' => 2026, 'date_debut' => '2026-11-01', 'date_fin' => '2026-12-31', 'date_gel' => '2026-10-01',
        ]);
        $votante = Agent::factory()->femme()->affecteA(Structure::where('code', 'TD-ATL')->firstOrFail(), Carbon::parse('2020-01-01'))->create();
        app(GenererScrutins::class)->handle($edition->phase(Phase::PRIMAIRES));
        $edition->phase(Phase::PRIMAIRES)->update(['statut' => StatutPhase::Ouverte]);
        $scrutin = Scrutin::where('code', 'DEP-ATL')->firstOrFail();
        app(ArreterListes::class)->handle($scrutin->phase);
        $scrutin->update(['date_heure_ouverture' => now()->subMinute(), 'date_heure_fermeture' => now()->addHour()]);
        app(OuvrirScrutin::class)->handle($scrutin);
        app(DeposerBulletin::class)->handle($votante, $scrutin, $scrutin->candidates()->sole());
        $this->travelTo(Carbon::parse('2026-11-18 11:00:00'));
        app(FermerScrutin::class)->handle($scrutin->fresh());
        app(DepouillerScrutin::class)->handle($scrutin->fresh());
        GenererFichierProcesVerbal::dispatchSync(app(ValiderResultats::class)->handle($scrutin->fresh())->id);
        app(PublierResultats::class)->handle($scrutin->fresh());

        $this->artisan('editions:supprimer', ['annee' => 2026])
            ->expectsQuestion('Pour confirmer, saisissez l’année de l’édition', '2025')
            ->assertFailed();
        $this->assertDatabaseCount('editions', 1);

        $this->artisan('editions:supprimer', ['annee' => 2026])
            ->expectsQuestion('Pour confirmer, saisissez l’année de l’édition', '2026')
            ->assertSuccessful();

        foreach (['editions', 'phases', 'colleges', 'scrutins', 'inscriptions', 'candidates', 'bulletins', 'proces_verbaux'] as $table) {
            $this->assertDatabaseCount($table, 0);
        }
        $this->assertDatabaseHas('agents', ['id' => $votante->id]);
        $this->assertTrue((bool) DB::selectOne("select tgenabled <> 'D' as actif from pg_trigger where tgname = 'bulletins_immuables'")->actif, 'R44 : le verrou des bulletins est rétabli.');
        $this->assertTrue((bool) DB::selectOne("select tgenabled <> 'D' as actif from pg_trigger where tgname = 'proces_verbaux_archives'")->actif, 'R55 : le verrou des procès-verbaux publiés est rétabli.');
        $this->assertDatabaseHas('journal_audit', ['action' => ActionAuditee::EditionSupprimee->value]);
        $this->assertDatabaseHas('journal_audit', ['action' => ActionAuditee::ScrutinsGeneres->value]);
    }
}
