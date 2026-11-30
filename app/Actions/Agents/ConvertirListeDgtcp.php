<?php

namespace App\Actions\Agents;

use Database\Seeders\ReferentielSeeder;
use Database\Seeders\StructuresDeconcentreesSeeder;
use Illuminate\Support\Str;
use InvalidArgumentException;
use OpenSpout\Reader\XLSX\Reader as XlsxReader;
use Throwable;

/**
 * Convertit la liste des agents de la DGTCP par structure (classeur Excel du service du personnel) en fichier CSV au
 * format de l'import des agents (ImporterAgents) : matricule, nom, prenoms, sexe, structure, fonction.
 *
 * Seules les feuilles « SERVICES CENTRAUX », « POSTES COMPTABLES » et « TMIE » sont lues ; la feuille récapitulative
 * les reprend toutes. La colonne « Direction » donne la structure (R12) :
 * - une structure centrale, par son intitulé ;
 * - une trésorerie ministérielle, rattachée comme service à l'unique structure TMIE (R8, R10) ;
 * - une Trésorerie départementale ; pour un poste comptable, la fonction précise la Trésorerie communale du
 *   département quand elle la nomme (« Trésorier communal de Kandi », « Chargé à la TC AB Calavi »), sinon l'agent
 *   reste à la TD (R8, R9).
 *
 * Le grade n'est pas repris : la plateforme n'en a pas l'usage. Une ligne dont la structure n'est pas reconnue est
 * signalée et n'est pas écrite. Le CSV est écrit en UTF-8 avec BOM, pour qu'Excel en lise correctement les accents.
 */
class ConvertirListeDgtcp
{
    /**
     * @var list<string>
     */
    public const FEUILLES = ['SERVICES CENTRAUX', 'POSTES COMPTABLES', 'TMIE'];

    /**
     * Intitulé normalisé de la colonne « Direction » => code de la structure centrale.
     *
     * @var array<string, string>
     */
    public const STRUCTURES_CENTRALES = [
        'CABINET DGTCP' => 'CAB',
        "CELLULE DE LA SECURITE DES SYSTEMES D'INFORMATION" => 'CSSI',
        'CELLULE DES REFORMES ET DE LA DEMARCHE QUALITE' => 'CRDQ',
        'CELLULE DU CONTROLE INTERNE' => 'CCI',
        "DIRECTION DE L'INFORMATIQUE ET DES ARCHIVES" => 'DIA',
        'DIRECTION DE LA FORMATION PROFESSIONNELLE DU TRESOR' => 'DFPT',
        'DIRECTION DE LA PRODUCTION DES COMPTES PUBLICS' => 'DPCP',
        'DIRECTION DE LA REGLEMENTATION COMPTABLE' => 'DRC',
        'DIRECTION DES AFFAIRES MONETAIRES ET FINANCIERES' => 'DAMF',
        'DIRECTION DES MOYENS GENERAUX' => 'DMG',
        'DIRECTION DES RECETTES' => 'DR',
        'INSPECTION GENERALE DES SERVICES' => 'IGS',
        "TRESORERIE GENERALE DE L'ETAT" => 'TGE',
    ];

    /**
     * Graphies des communes dans la colonne « Fonction » (normalisées en code) => commune du référentiel.
     *
     * @var array<string, string>
     */
    public const AUTRES_GRAPHIES_DES_COMMUNES = [
        'AB-CALAVI' => 'Abomey-Calavi',
        'CALAVI' => 'Abomey-Calavi',
        'COBLI' => 'Cobly',
        'KLOUEKANMEY' => 'Klouékanmè',
        'OUASSA-PEHUNCO' => 'Péhunco',
        'SEME-PODJI' => 'Sèmè-Kpodji',
        'ZOGBODOME' => 'Zogbodomey',
    ];

    /**
     * Le fichier est-il la liste des agents de la DGTCP, c'est-à-dire un classeur qui porte les trois feuilles lues ?
     */
    public function reconnait(string $chemin): bool
    {
        $lecteur = new XlsxReader;

        try {
            $lecteur->open($chemin);
            $feuilles = [];
            foreach ($lecteur->getSheetIterator() as $feuille) {
                $feuilles[] = mb_strtoupper(trim($feuille->getName()));
            }
            $lecteur->close();
        } catch (Throwable) {
            return false;
        }

        return array_diff(self::FEUILLES, $feuilles) === [];
    }

    /**
     * Écrit le CSV et renvoie le bilan : nombre d'agents écrits par structure, origine de chaque ligne du CSV dans le
     * classeur (« TMIE, ligne 12 », l'en-tête du CSV étant sa ligne 1) et anomalies, l'agent étant repris (rattaché à
     * sa TD) ou non.
     *
     * @return array{lignes: int, par_structure: array<string, int>, origines: array<int, string>, anomalies: list<array{origine: string, motif: string, repris: bool}>}
     *
     * @throws InvalidArgumentException si le classeur est illisible ou s'il lui manque une feuille
     */
    public function handle(string $source, string $destination): array
    {
        $bilan = ['lignes' => 0, 'par_structure' => [], 'origines' => [], 'anomalies' => []];
        $sortie = fopen($destination, 'w');
        if ($sortie === false) {
            throw new InvalidArgumentException("Le fichier {$destination} ne peut pas être écrit.");
        }

        try {
            fwrite($sortie, "\xEF\xBB\xBF");
            fputcsv($sortie, ['matricule', 'nom', 'prenoms', 'sexe', 'structure', 'fonction'], ';', '"', '');

            foreach ($this->lignes($source) as [$feuille, $numero, $ligne]) {
                [$matricule, $nom, $prenoms, $sexe, , $fonction, $direction] = array_pad($ligne, 7, '');
                $origine = "{$feuille}, ligne {$numero}";
                $structure = $this->structure($direction, $fonction, $bilan['anomalies'], $origine, $matricule);
                if ($structure === null) {
                    continue;
                }

                fputcsv($sortie, [$matricule, $nom, $prenoms, $sexe, $structure, $this->espaces($fonction)], ';', '"', '');
                $bilan['lignes']++;
                $bilan['origines'][$bilan['lignes'] + 1] = $origine;
                $bilan['par_structure'][$structure] = ($bilan['par_structure'][$structure] ?? 0) + 1;
            }
        } finally {
            fclose($sortie);
        }

        ksort($bilan['par_structure']);

        return $bilan;
    }

    /**
     * Lignes d'agents des feuilles lues : [feuille, numéro de ligne, valeurs]. L'en-tête et les lignes de titre
     * (« TRESORERIE DEPARTEMENTALE DE L'ALIBORI », sans nom) sont sautés.
     *
     * @return iterable<int, array{string, int, list<string>}>
     */
    private function lignes(string $source): iterable
    {
        $lecteur = new XlsxReader;

        try {
            $lecteur->open($source);
        } catch (Throwable) {
            throw new InvalidArgumentException("Le fichier {$source} n’est pas un classeur Excel lisible.");
        }

        try {
            $lues = [];
            foreach ($lecteur->getSheetIterator() as $feuille) {
                $nomFeuille = mb_strtoupper(trim($feuille->getName()));
                if (! in_array($nomFeuille, self::FEUILLES, true)) {
                    continue;
                }
                $lues[] = $nomFeuille;

                foreach ($feuille->getRowIterator() as $numero => $ligne) {
                    $valeurs = array_map(fn (mixed $valeur): string => $this->texte($valeur), $ligne->toArray());
                    if ($numero === 1 || ($valeurs[1] ?? '') === '' || ! ctype_digit($valeurs[0] ?? '')) {
                        continue;
                    }

                    yield [$nomFeuille, $numero, $valeurs];
                }
            }
        } finally {
            $lecteur->close();
        }

        $manquantes = array_diff(self::FEUILLES, $lues);
        if ($manquantes !== []) {
            throw new InvalidArgumentException('Feuilles absentes du classeur : '.implode(', ', $manquantes).'.');
        }
    }

    /**
     * Code de la structure d'affectation, ou null (anomalie notée) si la direction n'est pas reconnue.
     *
     * @param  list<array{origine: string, motif: string, repris: bool}>  $anomalies
     */
    private function structure(string $direction, string $fonction, array &$anomalies, string $origine, string $matricule): ?string
    {
        $intitule = $this->normaliser($direction);

        if (isset(self::STRUCTURES_CENTRALES[$intitule])) {
            return self::STRUCTURES_CENTRALES[$intitule];
        }

        foreach (StructuresDeconcentreesSeeder::TRESORERIES_MINISTERIELLES as $code => $tm) {
            if ($this->normaliser($tm) === $intitule) {
                return $code;
            }
        }

        if (str_starts_with($intitule, 'TRESORERIE DEPARTEMENTALE')) {
            foreach (ReferentielSeeder::DEPARTEMENTS as $code => $departement) {
                if (preg_match('/\b'.preg_quote($this->normaliser($departement), '/').'$/', $intitule) === 1) {
                    return $this->tresorerieCommunale($code, $fonction, $anomalies, $origine, $matricule) ?? 'TD-'.$code;
                }
            }
        }

        $anomalies[] = ['origine' => $origine, 'motif' => "Matricule {$matricule} : structure « {$direction} » non reconnue, agent non repris.", 'repris' => false];

        return null;
    }

    /**
     * Trésorerie communale nommée dans la fonction, si elle appartient au département de la TD.
     *
     * @param  list<array{origine: string, motif: string, repris: bool}>  $anomalies
     */
    private function tresorerieCommunale(string $departement, string $fonction, array &$anomalies, string $origine, string $matricule): ?string
    {
        $texte = $this->normaliser($fonction);
        $motifs = [
            "/TRESORI(?:ER|ERE) COMMUNAL(?:E)? (?:DES |DE |D')(.+)$/",
            "/TRESORERIE COMMUNALE (?:DES |DE |D')(.+)$/",
            '/\bTC (.+)$/',
            "/CHEF D'AGENCE (.+?)(?: [IVX]+)?$/",
        ];

        foreach ($motifs as $motif) {
            if (preg_match($motif, $texte, $trouve) !== 1) {
                continue;
            }

            $code = Str::upper(Str::slug($trouve[1]));
            $code = isset(self::AUTRES_GRAPHIES_DES_COMMUNES[$code]) ? Str::upper(Str::slug(self::AUTRES_GRAPHIES_DES_COMMUNES[$code])) : $code;

            foreach (StructuresDeconcentreesSeeder::COMMUNES[$departement] as $commune) {
                if (Str::upper(Str::slug($commune)) === $code) {
                    return StructuresDeconcentreesSeeder::codeTresorerieCommunale($commune);
                }
            }

            $anomalies[] = ['origine' => $origine, 'motif' => "Matricule {$matricule} : commune « {$trouve[1]} » inconnue dans le département, agent rattaché à la Trésorerie départementale.", 'repris' => true];

            return null;
        }

        return null;
    }

    /**
     * Majuscules sans accents, espaces simples, sans espace après une apostrophe.
     */
    private function normaliser(string $texte): string
    {
        $texte = Str::upper(Str::ascii(str_replace(['’', '‘'], "'", $texte)));

        return trim((string) preg_replace(["/'\s+/", '/\s+/'], ["'", ' '], $texte));
    }

    private function espaces(string $texte): string
    {
        return trim((string) preg_replace('/\s+/', ' ', $texte));
    }

    private function texte(mixed $valeur): string
    {
        return trim(match (true) {
            is_float($valeur) && floor($valeur) === $valeur => number_format($valeur, 0, '', ''),
            is_int($valeur) => (string) $valeur,
            $valeur === null => '',
            default => (string) $valeur,
        });
    }
}
