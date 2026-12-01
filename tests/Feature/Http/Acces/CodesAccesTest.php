<?php

namespace Tests\Feature\Http\Acces;

use App\Actions\Acces\DemanderCodeConnexion;
use App\Actions\Acces\GenererCodesAcces;
use App\Actions\Acces\ImprimerCodesAcces;
use App\Enums\Acces\CodeRole;
use App\Enums\Audit\ActionAuditee;
use App\Livewire\Acces\CodesAcces;
use App\Livewire\Acces\Connexion;
use App\Models\Agent;
use App\Models\Export;
use App\Models\JournalAudit;
use App\Models\Structure;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\View;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Mode de connexion « code imprimé » (CONNEXION_MODE=code_imprime), exception à R42 : un code personnel par compte,
 * remis sur un coupon par le comité, valable pour toute l'édition ; aucun e-mail n'est envoyé.
 */
class CodesAccesTest extends TestCase
{
    use RefreshDatabase;

    private User $comite;

    private User $electeur;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        config(['auth.mode_connexion' => 'code_imprime']);
        $dia = Structure::where('code', 'DIA')->firstOrFail();
        $this->comite = User::factory()->avecRoles(CodeRole::Comite)->create();
        $agent = Agent::factory()->affecteA($dia, Carbon::parse('2020-01-01'))->create(['matricule' => '104455']);
        $this->electeur = User::factory()->pourAgent($agent)->avecRoles(CodeRole::Electeur)->create(['login' => '104455']);
    }

    /**
     * R42 (exception) : connexion par matricule et code du coupon, sans e-mail ; un code faux ou un compte désactivé
     * est refusé, et l'échec est journalisé.
     */
    public function test_se_connecte_avec_le_matricule_et_le_code_du_coupon(): void
    {
        app(GenererCodesAcces::class)->handle();
        $code = $this->electeur->fresh()->code_acces;

        $this->get(route('login'))->assertOk()->assertSee('Code personnel')->assertDontSee('Recevoir mon code');

        Livewire::test(Connexion::class)->set('login', '104455')->set('code', 'AAAA-BBBB')->call('seConnecter')
            ->assertHasErrors(['code' => 'Matricule ou code incorrect. Vérifiez votre coupon, ou adressez-vous au comité.']);
        $this->assertGuest();
        $this->assertSame(1, JournalAudit::where('action', ActionAuditee::ConnexionEchouee->value)->count());

        Livewire::test(Connexion::class)->set('login', '104455')->set('code', strtolower(GenererCodesAcces::formater($code)))->call('seConnecter')
            ->assertHasNoErrors()->assertRedirect();
        $this->assertAuthenticatedAs($this->electeur);

        auth()->logout();
        $this->electeur->update(['actif' => false]);
        Livewire::test(Connexion::class)->set('login', '104455')->set('code', $code)->call('seConnecter')->assertHasErrors('code');
        $this->assertGuest();
    }

    /**
     * R42 (exception), essais : avec le code libre, un bandeau l'annonce sur la page de connexion, et n'importe quel code
     * ouvre un compte actif, même sans code généré ;
     * un compte désactivé ou inconnu reste refusé ; un administrateur ou un membre du comité doit saisir son vrai code.
     */
    public function test_avec_le_code_libre_n_importe_quel_code_ouvre_un_compte_actif(): void
    {
        $this->get(route('login'))->assertDontSee('Période d’essai');
        config(['auth.code_libre' => true]);
        $this->get(route('login'))->assertSee('Période d’essai')->assertSee('n’importe quel code (par exemple 1234-5678)');
        config(['auth.mode_connexion' => 'email']);
        $this->get(route('login'))->assertSee('n’importe quel code à 6 chiffres (par exemple 123456)');
        config(['auth.mode_connexion' => 'code_imprime']);
        User::factory()->avecRoles(CodeRole::Administrateur)->create(['login' => 'ADMIN', 'code_acces' => 'ABCD2345']);
        $this->comite->forceFill(['login' => 'COMITE1', 'code_acces' => 'EFGH6789'])->save();

        foreach (['ADMIN' => 'ABCD-2345', 'COMITE1' => 'EFGH-6789'] as $login => $vraiCode) {
            Livewire::test(Connexion::class)->set('login', $login)->set('code', 'ZZZZ-9999')->call('seConnecter')->assertHasErrors('code');
            $this->assertGuest();
            Livewire::test(Connexion::class)->set('login', $login)->set('code', $vraiCode)->call('seConnecter')->assertHasNoErrors();
            auth()->logout();
        }

        Livewire::test(Connexion::class)->set('login', '104455')->set('code', 'ZZZZ-9999')->call('seConnecter')
            ->assertHasNoErrors()->assertRedirect();
        $this->assertAuthenticatedAs($this->electeur);

        auth()->logout();
        $this->electeur->update(['actif' => false]);
        Livewire::test(Connexion::class)->set('login', '104455')->set('code', 'ZZZZ-9999')->call('seConnecter')->assertHasErrors('code');
        Livewire::test(Connexion::class)->set('login', '999999')->set('code', 'ZZZZ-9999')->call('seConnecter')->assertHasErrors('code');
        $this->assertGuest();
    }

    /**
     * Le composant garde une seule racine dans les deux modes : un commentaire de Livewire hors de la racine fait
     * perdre son état au composant à la première requête (« Snapshot missing »).
     */
    public function test_le_composant_de_connexion_garde_une_seule_racine_dans_les_deux_modes(): void
    {
        foreach (['code_imprime', 'email'] as $mode) {
            config(['auth.mode_connexion' => $mode]);
            $html = trim(Livewire::test(Connexion::class)->html());

            $this->assertStringStartsWith('<div', $html, "Mode {$mode}");
            $this->assertStringEndsWith('</div>', $html, "Mode {$mode}");
        }
    }

    public function test_en_mode_email_la_connexion_par_coupon_est_fermee(): void
    {
        config(['auth.mode_connexion' => 'email']);

        $this->get(route('login'))->assertOk()->assertSee('Recevoir mon code')->assertDontSee('Code personnel');
        Livewire::test(Connexion::class)->set('login', '104455')->set('code', 'AAAABBBB')->call('seConnecter')->assertStatus(404);
    }

    /**
     * R56 : les codes manquants se génèrent sans toucher aux codes existants ; un code régénéré remplace l'ancien.
     * Le journal trace les opérations, jamais les codes.
     */
    public function test_genere_les_codes_manquants_puis_regenere_un_code_perdu(): void
    {
        $this->actingAs($this->comite);
        Livewire::test(CodesAcces::class)->call('genererManquants')->assertDispatched('notifier');
        $ancien = $this->electeur->fresh()->code_acces;
        $this->assertMatchesRegularExpression('/^[A-HJKMNP-Z2-9]{8}$/', $ancien);

        Livewire::test(CodesAcces::class)->call('genererManquants');
        $this->assertSame($ancien, $this->electeur->fresh()->code_acces, 'Un code existant ne change pas.');

        Livewire::test(CodesAcces::class)->call('regenerer', $this->electeur->id)->assertDispatched('notifier');
        $this->assertNotSame($ancien, $this->electeur->fresh()->code_acces);
        Livewire::test(Connexion::class)->set('login', '104455')->set('code', $ancien)->call('seConnecter')->assertHasErrors('code');

        $journal = JournalAudit::whereIn('action', [ActionAuditee::CodesAccesGeneres->value, ActionAuditee::CodeAccesRegenere->value])->orderBy('id')->get();
        $this->assertSame([ActionAuditee::CodesAccesGeneres, ActionAuditee::CodeAccesRegenere], $journal->pluck('action')->all());
        $this->assertStringNotContainsString($ancien, $journal->toJson());
    }

    /**
     * Coupons : les électeurs par structure, à part les comptes qui ont un autre rôle ; réservés au comité et à
     * l'administrateur, jamais au point focal. Chaque impression est tracée.
     */
    public function test_imprime_les_coupons_par_lot_et_les_reserve_au_comite(): void
    {
        app(GenererCodesAcces::class)->handle();

        $electeurs = app(ImprimerCodesAcces::class)->handle(ImprimerCodesAcces::ELECTEURS);
        $autres = app(ImprimerCodesAcces::class)->handle(ImprimerCodesAcces::AUTRES);
        $this->assertSame(1, $electeurs['nombre'], 'Seul l’électeur.');
        $this->assertSame(1, $autres['nombre'], 'Le membre du comité, à part.');
        $this->assertStringStartsWith('%PDF', $electeurs['pdf']);
        $pages = fn (string $pdf): int => preg_match_all('#/Type\s*/Page[^s]#', $pdf);
        $donnees = [];
        View::composer('acces.codes-acces-pdf', function ($vue) use (&$donnees): void {
            $donnees = $vue->getData();
        });
        $this->electeur->agent->update(['fonction' => 'Chef du Service des Archives']);
        $coupon = app(ImprimerCodesAcces::class)->coupon($this->electeur->fresh());
        $this->assertSame(1, $pages($coupon['pdf']), 'Un coupon seul tient sur une page.');
        $this->assertSame('code-acces-'.Str::slug($this->electeur->name).'.pdf', $coupon['nom'], 'Le nom du fichier ne porte pas le matricule.');
        $this->assertStringNotContainsString($this->electeur->login, json_encode($donnees['sections']), 'Le coupon n’imprime pas le matricule.');
        $this->assertSame('Chef du Service des Archives', collect($donnees['sections'])->first()['lignes'][0][0]['fonction'], 'La fonction renseignée est imprimée.');
        $this->assertSame(1, $pages($electeurs['pdf']), 'Pas de page vide avant la première structure.');

        $this->actingAs($this->comite)->get(route('codes-acces.index'))->assertOk()->assertSee('Coupons des électeurs');
        $this->get(route('codes-acces.lot', 'electeurs'))->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->get(route('codes-acces.coupon', $this->electeur))->assertOk();
        $this->assertSame(5, JournalAudit::where('action', ActionAuditee::CodesAccesImprimes->value)->count());

        $pointFocal = User::factory()->pointFocalDe(Structure::where('code', 'DIA')->firstOrFail())->create();
        $this->actingAs($pointFocal)->get(route('codes-acces.index'))->assertForbidden();
        $this->get(route('codes-acces.lot', 'electeurs'))->assertForbidden();
    }

    /**
     * Filtre par structure d'affectation, sélection par cases à cocher : seuls les comptes cochés reçoivent un code
     * et sortent sur les coupons.
     */
    public function test_genere_et_imprime_les_codes_des_comptes_selectionnes_par_structure(): void
    {
        $dr = Structure::where('code', 'DR')->firstOrFail();
        $autreAgent = Agent::factory()->affecteA($dr, Carbon::parse('2020-01-01'))->create(['matricule' => '107777']);
        $autre = User::factory()->pourAgent($autreAgent)->avecRoles(CodeRole::Electeur)->create(['login' => '107777']);
        $this->actingAs($this->comite);

        $composant = Livewire::test(CodesAcces::class)->set('structure', (string) $dr->id);
        $this->assertSame([$autre->id], $composant->get('comptes')->pluck('id')->all(), 'Seuls les comptes de la DR.');

        $composant->call('selectionnerTout')->assertSet('selection', [(string) $autre->id])
            ->call('genererSelection')->assertDispatched('notifier');
        $this->assertNotNull($autre->fresh()->code_acces);
        $this->assertNull($this->electeur->fresh()->code_acces, 'Le compte non coché n’a pas de code.');

        $composant->call('imprimerSelection')->assertFileDownloaded('codes-acces-selection.pdf');
        $this->assertSame(['lot' => 'sélection', 'nombre' => 1], JournalAudit::where('action', ActionAuditee::CodesAccesImprimes->value)->sole()->details);

        $composant->call('viderSelection')->assertSet('selection', [])
            ->set('structure', '')->call('basculerPage');
        $this->assertCount(3, $composant->get('selection'), 'La page entière : comité, électeur, agent de la DR.');
    }

    /**
     * Archive ZIP préparée en file d'attente : un dossier par structure d'affectation, un PDF par personne, pour
     * tous ou pour la sélection ; réservée au comité, rangée dans « Mes exports », téléchargeable deux heures par son
     * seul auteur et tracée au journal (R56).
     */
    public function test_prepare_un_zip_avec_un_pdf_par_personne_et_un_dossier_par_structure(): void
    {
        Storage::fake('local');
        $dr = Structure::where('code', 'DR')->firstOrFail();
        $autreAgent = Agent::factory()->affecteA($dr, Carbon::parse('2020-01-01'))->create(['matricule' => '107777']);
        $autre = User::factory()->pourAgent($autreAgent)->avecRoles(CodeRole::Electeur)->create(['login' => '107777', 'name' => 'Awa Dossou']);
        $homonyme = Agent::factory()->affecteA($dr, Carbon::parse('2020-01-01'))->create(['matricule' => '107778']);
        User::factory()->pourAgent($homonyme)->avecRoles(CodeRole::Electeur)->create(['login' => '107778', 'name' => 'Awa Dossou']);
        app(GenererCodesAcces::class)->handle();
        $this->actingAs($this->comite);

        Livewire::test(CodesAcces::class)->call('preparerArchive')->assertDispatched('notifier')->assertDispatched('export-demande')
            ->assertSee('Archive prête')->assertSee('4 coupon(s)');

        $archive = Export::sole();
        $reponse = $this->get(route('exports.telecharger', $archive))->assertOk()->assertDownload('coupons-par-structure.zip');
        $fichiers = $this->contenuDuZip($reponse->baseResponse->getFile()->getPathname());
        $this->assertSame([], preg_grep('~\d{5,}~', $fichiers), 'Aucun matricule dans les noms de fichiers.');
        $this->assertCount(1, preg_grep('~^DIA - .+/[^/]+\.pdf$~', $fichiers));
        $this->assertCount(1, preg_grep('~^DR - .+/Awa Dossou\.pdf$~', $fichiers));
        $this->assertCount(1, preg_grep('~^DR - .+/Awa Dossou \(2\)\.pdf$~', $fichiers), 'Une homonyme de la même structure garde son propre fichier.');
        $this->assertCount(4, $fichiers, 'Un PDF par compte qui a un code : comité, électeur, deux agents de la DR.');
        $this->get(route('exports.telecharger', $archive))->assertOk();

        Livewire::test(CodesAcces::class)->set('selection', [(string) $autre->id])->call('preparerArchive', true);
        $selection = Export::latest('id')->first();
        $this->assertSame(['DR - Direction'], array_map(fn ($f) => substr($f, 0, 14), $this->contenuDuZip($this->get(route('exports.telecharger', $selection))->baseResponse->getFile()->getPathname())));
        $this->assertSame(
            [['lot' => 'archive', 'nombre' => 4], ['lot' => 'archive sélection', 'nombre' => 1]],
            JournalAudit::where('action', ActionAuditee::CodesAccesImprimes->value)->orderBy('id')->get()->pluck('details')->all(),
        );

        $this->actingAs(User::factory()->avecRoles(CodeRole::Administrateur)->create())->get(route('exports.telecharger', $archive))->assertForbidden();
        $this->actingAs($this->electeur)->get(route('exports.telecharger', $archive))->assertForbidden();
        $this->actingAs($this->comite);

        $this->travel(Export::DUREE_HEURES * 60 + 1)->minutes();
        $this->get(route('exports.telecharger', $archive))->assertNotFound();
        $this->artisan('archives:purger')->expectsOutputToContain('2 archive(s) supprimée(s)')->assertSuccessful();
        $this->assertSame([], Storage::disk('local')->allFiles('exports'), 'Les archives expirées sont supprimées du serveur.');

        $autre->forceFill(['code_acces' => null, 'code_acces_genere_le' => null])->save();
        Livewire::test(CodesAcces::class)->set('selection', [(string) $autre->id])->call('preparerArchive', true)->assertDispatched('erreur');
    }

    /**
     * @return list<string>
     */
    private function contenuDuZip(string $chemin): array
    {
        $zip = new \ZipArchive;
        $zip->open($chemin);
        $fichiers = [];
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $fichiers[] = $zip->getNameIndex($i);
            $this->assertStringStartsWith('%PDF', $zip->getFromIndex($i));
        }
        $zip->close();

        return $fichiers;
    }

    public function test_en_mode_code_imprime_aucun_e_mail_ne_part(): void
    {
        config(['mail.default' => 'array']);
        $envoyes = fn (): int => Mail::mailer('array')->getSymfonyTransport()->messages()->count();
        $this->electeur->update(['email' => 'electeur@example.test']);

        app(DemanderCodeConnexion::class)->handle('104455');
        $this->assertSame(0, $envoyes());

        config(['auth.mode_connexion' => 'email']);
        app(DemanderCodeConnexion::class)->handle('104455');
        $this->assertSame(1, $envoyes(), 'En mode e-mail, le code part.');
    }
}
