<?php

namespace Tests\Feature\Actions\Agents;

use App\Actions\Agents\ConvertirListeDgtcp;
use App\Actions\Agents\ImporterAgents;
use App\Models\Agent;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use InvalidArgumentException;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Writer;
use Tests\TestCase;

class ConvertirListeDgtcpTest extends TestCase
{
    use RefreshDatabase;

    private const ENTETE = ['Matricule', 'Nom', 'Prénoms', 'Sexe', 'Grade actuel', 'Fonction', 'Direction'];

    /**
     * R8, R12 : chaque agent est affecté à sa structure centrale, à sa trésorerie ministérielle (service de la TMIE),
     * ou à la Trésorerie communale que nomme sa fonction, sinon à sa Trésorerie départementale.
     */
    public function test_r12_affecte_chaque_agent_a_la_structure_de_la_liste(): void
    {
        $classeur = $this->classeur([
            'LISTE DGTCP' => [[200001, 'AHOUANSOU', 'Clarisse', 'Féminin', 'A1', 'Chef service', "DIRECTION  DE L'INFORMATIQUE ET DES ARCHIVES"]],
            'SERVICES CENTRAUX' => [[200001, 'AHOUANSOU', 'Clarisse', 'Féminin', 'A1', 'Chef service', "DIRECTION  DE L'INFORMATIQUE ET DES ARCHIVES"]],
            'POSTES COMPTABLES' => [
                ["TRESORERIE DEPARTEMENTALE DE L' ATLANTIQUE", null, null, null, null, null, null],
                [200002, 'KIKI', 'Armand', 'Masculin', 'B1', 'Chargé à la TC AB Calavi', "TRESORERIE DEPARTEMENTALE DE L' ATLANTIQUE"],
                [200003, 'LOKO', 'Rose', 'Féminin', 'B1', 'Trésorier communal de  Ouidah', "TRESORERIE DEPARTEMENTALE DE L' ATLANTIQUE"],
                [200004, 'DEGBE', 'Jean', 'Masculin', 'B1', "Trésorier départemental de l'Atlantique", "TRESORERIE DEPARTEMENTALE DE L' ATLANTIQUE"],
                [200005, 'SAGBO', 'Paul', 'Masculin', 'B1', "Trésorier communal d' Avrankou", "TRESORERIE DEPARTEMENTALE  DE L'OUEME"],
            ],
            'TMIE' => [[200006, 'ADAM', 'Nassibatou', 'Féminin', 'C1', 'Chef de section', 'TM MEFBFP_AN_CENA']],
        ]);

        $bilan = $this->convertir($classeur, $csv);
        $rapport = app(ImporterAgents::class)->handle($csv, Carbon::parse('2026-01-15'));

        $this->assertSame([], $bilan['anomalies']);
        $this->assertSame(6, $bilan['lignes'], 'La feuille récapitulative et la ligne de titre ne sont pas reprises.');
        $this->assertSame([], $rapport->rejets);
        $this->assertSame([
            '200001' => 'DIA',
            '200002' => 'TC-ABOMEY-CALAVI',
            '200003' => 'TC-OUIDAH',
            '200004' => 'TD-ATL',
            '200005' => 'TC-AVRANKOU',
            '200006' => 'TM-MEFBFP',
        ], Agent::orderBy('matricule')->get()->mapWithKeys(fn (Agent $a) => [$a->matricule => $a->affectationLe()->structure->code])->all());
        $this->assertSame('Trésorier communal de Ouidah', Agent::where('matricule', '200003')->sole()->fonction);
    }

    public function test_signale_une_structure_inconnue_sans_l_ecrire(): void
    {
        $classeur = $this->classeur([
            'SERVICES CENTRAUX' => [[200001, 'AHOUANSOU', 'Clarisse', 'Féminin', 'A1', 'Chef service', 'DIRECTION INCONNUE']],
            'POSTES COMPTABLES' => [],
            'TMIE' => [],
        ]);

        $bilan = $this->convertir($classeur, $csv);

        $this->assertSame(0, $bilan['lignes']);
        $this->assertCount(1, $bilan['anomalies']);
        $this->assertSame('SERVICES CENTRAUX, ligne 2', $bilan['anomalies'][0]['origine']);
        $this->assertStringContainsString('DIRECTION INCONNUE', $bilan['anomalies'][0]['motif']);
        $this->assertFalse($bilan['anomalies'][0]['repris']);
    }

    public function test_refuse_un_classeur_sans_les_trois_feuilles(): void
    {
        $classeur = $this->classeur(['SERVICES CENTRAUX' => []]);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('POSTES COMPTABLES, TMIE');

        $this->convertir($classeur, $csv);
    }

    /**
     * @param  array<string, list<list<mixed>>>  $feuilles
     */
    private function classeur(array $feuilles): string
    {
        $chemin = tempnam(sys_get_temp_dir(), 'liste').'.xlsx';
        $classeur = new Writer;
        $classeur->openToFile($chemin);
        $premiere = true;
        foreach ($feuilles as $nom => $lignes) {
            $feuille = $premiere ? $classeur->getCurrentSheet() : $classeur->addNewSheetAndMakeItCurrent();
            $feuille->setName($nom);
            $premiere = false;
            $classeur->addRow(Row::fromValues(self::ENTETE));
            foreach ($lignes as $ligne) {
                $classeur->addRow(Row::fromValues($ligne));
            }
        }
        $classeur->close();
        $this->beforeApplicationDestroyed(fn () => @unlink($chemin));

        return $chemin;
    }

    /**
     * @return array{lignes: int, par_structure: array<string, int>, origines: array<int, string>, anomalies: list<array{origine: string, motif: string, repris: bool}>}
     */
    private function convertir(string $classeur, ?string &$csv): array
    {
        $csv = tempnam(sys_get_temp_dir(), 'agents').'.csv';
        $this->beforeApplicationDestroyed(fn () => @unlink($csv));

        return app(ConvertirListeDgtcp::class)->handle($classeur, $csv);
    }
}
