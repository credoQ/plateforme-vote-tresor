<?php

namespace Database\Seeders;

use App\Enums\Referentiel\CodeTypeStructure;
use App\Models\Departement;
use App\Models\Structure;
use App\Models\TypeStructure;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

/**
 * Structures déconcentrées de la DGTCP : le réseau comptable des services extérieurs du Trésor
 * (AOF, arrêté n° 125 du 21 janvier 2022, chapitre 2, section 5).
 *
 * - Pôle départemental (R7, R9) : une Trésorerie départementale par département et une Trésorerie communale
 *   par commune (article 78), rattachée à la TD de son département (R8).
 * - Pôle TMIE et ACD (R7, R8, R10) : la structure TMIE (Trésoreries des Ministères et Institutions de l'État), à
 *   laquelle sont rattachées les trésoreries ministérielles de la liste des agents. Chacune est une structure
 *   électorale : ses agents votent ensemble en primaires, comme ceux d'un département.
 *
 * Idempotent : les lignes sont repérées par leur code. À exécuter après ReferentielSeeder.
 */
class StructuresDeconcentreesSeeder extends Seeder
{
    /**
     * Trésoreries départementales : code du département => libellé.
     *
     * @var array<string, string>
     */
    public const TRESORERIES_DEPARTEMENTALES = [
        'ALI' => "Trésorerie départementale de l'Alibori",
        'ATA' => "Trésorerie départementale de l'Atacora",
        'ATL' => "Trésorerie départementale de l'Atlantique",
        'BOR' => 'Trésorerie départementale du Borgou',
        'COL' => 'Trésorerie départementale des Collines',
        'COU' => 'Trésorerie départementale du Couffo',
        'DON' => 'Trésorerie départementale de la Donga',
        'LIT' => 'Trésorerie départementale du Littoral',
        'MON' => 'Trésorerie départementale du Mono',
        'OUE' => "Trésorerie départementale de l'Ouémé",
        'PLA' => 'Trésorerie départementale du Plateau',
        'ZOU' => 'Trésorerie départementale du Zou',
    ];

    /**
     * Trésoreries ministérielles de la liste des agents de la DGTCP (feuille « TMIE ») : code court (premier sigle)
     * => libellé tel qu'il y est écrit. Structures électorales rattachées à la structure TMIE : chacune forme sa
     * zone de vote.
     *
     * @var array<string, string>
     */
    public const TRESORERIES_MINISTERIELLES = [
        'TM-MAEP' => 'TM MAEP_MTDISNIA_MCM',
        'TM-MAE' => 'TM MAE_MEFC',
        'TM-MCVTDD' => 'TM MCVTDD_CBDH',
        'TM-MDGL' => 'TM MDGL_CES',
        'TM-MEEM' => 'TM MEEM_MTCEIPIP_MCIFE',
        'TM-MEFBFP' => 'TM MEFBFP_AN_CENA',
        'TM-MEFFM' => 'TM MEFFM_MTCA',
        'TM-MEFMREGD' => 'TM MEFMREGD',
        'TM-MEMP' => 'TM MEMP_HCJ_MR',
        'TM-MESRS' => 'TM MESRS_HAAC',
        'TM-MES' => 'TM MES_MJL',
        'TM-MFAS' => 'TM MFAS_MSEC',
        'TM-MISP' => 'TM MISP_COUR SUPR_COUR COMPT',
        'TM-MPMEPEFP' => 'TM MPMEPEFP_COUR CONS',
        'TM-MS' => 'TM MS',
        'TM-PR' => 'TM PR_DEF NAT_AUT PROT DONNEES A CAR PERS',
    ];

    /**
     * Les 77 communes du Bénin, par code de département.
     *
     * @var array<string, list<string>>
     */
    public const COMMUNES = [
        'ALI' => ['Banikoara', 'Gogounou', 'Kandi', 'Karimama', 'Malanville', 'Ségbana'],
        'ATA' => ['Boukoumbé', 'Cobly', 'Kérou', 'Kouandé', 'Matéri', 'Natitingou', 'Péhunco', 'Tanguiéta', 'Toucountouna'],
        'ATL' => ['Abomey-Calavi', 'Allada', 'Kpomassè', 'Ouidah', 'Sô-Ava', 'Toffo', 'Tori-Bossito', 'Zè'],
        'BOR' => ['Bembèrèkè', 'Kalalé', "N'Dali", 'Nikki', 'Parakou', 'Pèrèrè', 'Sinendé', 'Tchaourou'],
        'COL' => ['Bantè', 'Dassa-Zoumè', 'Glazoué', 'Ouèssè', 'Savalou', 'Savè'],
        'COU' => ['Aplahoué', 'Djakotomey', 'Dogbo', 'Klouékanmè', 'Lalo', 'Toviklin'],
        'DON' => ['Bassila', 'Copargo', 'Djougou', 'Ouaké'],
        'LIT' => ['Cotonou'],
        'MON' => ['Athiémé', 'Bopa', 'Comè', 'Grand-Popo', 'Houéyogbé', 'Lokossa'],
        'OUE' => ['Adjarra', 'Adjohoun', 'Aguégués', 'Akpro-Missérété', 'Avrankou', 'Bonou', 'Dangbo', 'Porto-Novo', 'Sèmè-Kpodji'],
        'PLA' => ['Adja-Ouèrè', 'Ifangni', 'Kétou', 'Pobè', 'Sakété'],
        'ZOU' => ['Abomey', 'Agbangnizoun', 'Bohicon', 'Covè', 'Djidja', 'Ouinhi', 'Za-Kpota', 'Zagnanado', 'Zogbodomey'],
    ];

    public function run(): void
    {
        $types = TypeStructure::all()->mapWithKeys(fn (TypeStructure $type): array => [$type->code->value => $type->id]);
        $departements = Departement::pluck('id', 'code');

        foreach (self::TRESORERIES_DEPARTEMENTALES as $codeDepartement => $libelle) {
            $td = Structure::updateOrCreate(['code' => 'TD-'.$codeDepartement], [
                'sigle' => 'TD',
                'libelle' => $libelle,
                'niveau' => Structure::NIVEAU_STRUCTURE_ELECTORALE,
                'type_structure_id' => $types[CodeTypeStructure::TresorerieDepartementale->value],
                'departement_id' => $departements[$codeDepartement],
            ]);

            foreach (self::COMMUNES[$codeDepartement] as $commune) {
                Structure::updateOrCreate(['code' => self::codeTresorerieCommunale($commune)], [
                    'sigle' => 'TC',
                    'libelle' => 'Trésorerie communale '.self::complementDeLieu($commune),
                    'niveau' => Structure::NIVEAU_STRUCTURE_ELECTORALE,
                    'type_structure_id' => $types[CodeTypeStructure::TresorerieCommunale->value],
                    'departement_id' => $departements[$codeDepartement],
                    'structure_parente_id' => $td->id,
                ]);
            }
        }

        $tmie = Structure::updateOrCreate(['code' => 'TMIE'], [
            'sigle' => 'TMIE',
            'libelle' => "Trésoreries des Ministères et Institutions de l'État",
            'niveau' => Structure::NIVEAU_STRUCTURE_ELECTORALE,
            'type_structure_id' => $types[CodeTypeStructure::Tmie->value],
            'departement_id' => null,
            'structure_parente_id' => null,
        ]);

        foreach (self::TRESORERIES_MINISTERIELLES as $code => $libelle) {
            Structure::updateOrCreate(['code' => $code], [
                'sigle' => 'TM',
                'libelle' => $libelle,
                'niveau' => Structure::NIVEAU_STRUCTURE_ELECTORALE,
                'type_structure_id' => $types[CodeTypeStructure::Tmie->value],
                'structure_parente_id' => $tmie->id,
            ]);
        }
    }

    public static function codeTresorerieCommunale(string $commune): string
    {
        return 'TC-'.Str::upper(Str::slug($commune));
    }

    /**
     * « de Ouidah », « d'Abomey », « des Aguégués ».
     */
    private static function complementDeLieu(string $commune): string
    {
        if ($commune === 'Aguégués') {
            return 'des Aguégués';
        }

        $initiale = Str::lower(Str::ascii(mb_substr($commune, 0, 2)));

        return in_array($initiale[0], ['a', 'e', 'i', 'o', 'u'], true) && $initiale !== 'ou' ? "d'{$commune}" : "de {$commune}";
    }
}
