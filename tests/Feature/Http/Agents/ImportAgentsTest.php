<?php

namespace Tests\Feature\Http\Agents;

use App\Enums\Acces\CodeRole;
use App\Enums\Audit\ActionAuditee;
use App\Livewire\Agents\ImportAgents;
use App\Models\Agent;
use App\Models\JournalAudit;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Writer;
use Tests\TestCase;

/**
 * Import des agents depuis la fenêtre de la liste des agents (administrateur), traité en file d'attente : agents, comptes électeurs (R3) et
 * affectations (R12) créés ensemble ; lignes incomplètes rejetées avec leur motif (R11 à R13).
 */
class ImportAgentsTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        Storage::fake('local');
        $this->admin = User::factory()->avecRoles(CodeRole::Administrateur)->create();
    }

    public function test_importe_un_fichier_depuis_l_ecran_et_affiche_le_bilan(): void
    {
        $fichier = UploadedFile::fake()->createWithContent('agents.csv', "Matricule;Nom;Prénom;Sexe;Structure\n100010;HOUNKPE;Bénédicte;F;DIA\n100011;AGBO;Paul;M;INCONNUE\n");

        $this->actingAs($this->admin)->get(route('agents.index'))->assertOk()->assertSee('Importer un fichier')->assertSee('Colonnes attendues');

        Livewire::test(ImportAgents::class)->set('fichier', $fichier)->call('importer')
            ->assertHasNoErrors()->assertDispatched('agents-importes')
            ->assertSee('Agents créés')->assertSee('Structure « INCONNUE » inconnue du référentiel.');

        $agent = Agent::where('matricule', '100010')->sole();
        $this->assertSame('DIA', $agent->affectationLe()->structure->code);
        $this->assertSame('100010', $agent->compte->login);
        $this->assertEquals(['fichier' => 'agents.csv', 'crees' => 1, 'mis_a_jour' => 0, 'affectations' => 1, 'rejets' => 1], JournalAudit::where('action', ActionAuditee::ImportAgents->value)->sole()->details);
        $this->assertSame([], Storage::disk('local')->allFiles('imports'), 'Le fichier déposé est supprimé après l’import.');

        Livewire::test(ImportAgents::class)->assertSet('ouvert', false)->call('nouvelImport')->assertDontSee('Agents créés')->assertSee('Déposez le fichier ici');
    }

    /**
     * R12 : la liste des agents de la DGTCP par structure s'importe telle quelle ; le bilan renvoie à ses feuilles et lignes.
     */
    public function test_r12_importe_la_liste_des_agents_de_la_dgtcp_telle_quelle(): void
    {
        $this->actingAs($this->admin);
        $entete = ['Matricule', 'Nom', 'Prénoms', 'Sexe', 'Grade actuel', 'Fonction', 'Direction'];
        $chemin = tempnam(sys_get_temp_dir(), 'liste').'.xlsx';
        $classeur = new Writer;
        $classeur->openToFile($chemin);
        foreach ([
            'SERVICES CENTRAUX' => [[200001, 'AHOUANSOU', 'Clarisse', 'Féminin', 'A1', 'Chef service', "DIRECTION DE L'INFORMATIQUE ET DES ARCHIVES"], [200002, 'KIKI', 'Armand', 'Masculin', 'A1', 'Agent', 'DIRECTION INCONNUE']],
            'POSTES COMPTABLES' => [[200003, 'LOKO', 'Rose', 'Féminin', 'B1', 'Trésorier communal de Atlantis', "TRESORERIE DEPARTEMENTALE DE L'ATLANTIQUE"]],
            'TMIE' => [[200004, 'ADAM', 'Nassib', '', 'C1', 'Chef de section', 'TM MEFBFP_AN_CENA']],
        ] as $nom => $lignes) {
            $feuille = $nom === 'SERVICES CENTRAUX' ? $classeur->getCurrentSheet() : $classeur->addNewSheetAndMakeItCurrent();
            $feuille->setName($nom);
            $classeur->addRow(Row::fromValues($entete));
            foreach ($lignes as $ligne) {
                $classeur->addRow(Row::fromValues($ligne));
            }
        }
        $classeur->close();
        $fichier = UploadedFile::fake()->createWithContent('LISTE DGTCP PAR STRUCTURES.xlsx', (string) file_get_contents($chemin));
        unlink($chemin);

        Livewire::test(ImportAgents::class)->set('fichier', $fichier)->call('importer')
            ->assertHasNoErrors()
            ->assertSee('SERVICES CENTRAUX, ligne 3')->assertSee('structure « DIRECTION INCONNUE » non reconnue')
            ->assertSee('TMIE, ligne 2')->assertSee('Sexe absent.')
            ->assertSee('POSTES COMPTABLES, ligne 2')->assertSee('commune « ATLANTIS » inconnue');

        $this->assertSame(['200001' => 'DIA', '200003' => 'TD-ATL'], Agent::orderBy('matricule')->get()->mapWithKeys(fn (Agent $a) => [$a->matricule => $a->affectationLe()->structure->code])->all());
        $this->assertSame([], Storage::disk('local')->allFiles('imports'), 'Le classeur et sa conversion sont supprimés après l’import.');
    }

    public function test_signale_un_fichier_sans_colonne_obligatoire(): void
    {
        $this->actingAs($this->admin);
        $fichier = UploadedFile::fake()->createWithContent('agents.csv', "Matricule;Nom\n100010;HOUNKPE\n");

        Livewire::test(ImportAgents::class)->set('fichier', $fichier)->call('importer')
            ->assertSee('Import impossible.')->assertSee('Colonnes obligatoires absentes : prenoms, sexe, structure.');
        $this->assertSame(0, Agent::count());
    }

    public function test_refuse_un_fichier_d_un_autre_format_et_reserve_l_import_a_l_administrateur(): void
    {
        $this->actingAs($this->admin);
        Livewire::test(ImportAgents::class)->set('fichier', UploadedFile::fake()->create('agents.pdf', 10))->call('importer')
            ->assertHasErrors(['fichier' => 'Le fichier doit être un classeur Excel (.xlsx) ou un fichier CSV.']);

        $this->actingAs(User::factory()->avecRoles(CodeRole::Comite)->create());
        $this->get(route('agents.index'))->assertOk()->assertDontSee('Importer un fichier');
        Livewire::test(ImportAgents::class)->assertForbidden();
    }
}
