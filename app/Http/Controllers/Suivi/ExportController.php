<?php

namespace App\Http\Controllers\Suivi;

use App\Actions\Documents\LienVerification;
use App\Actions\Documents\LignesExport;
use App\Actions\Documents\TableauPdf;
use App\Actions\Resultats\EtablirQualifiees;
use App\Actions\Resultats\EtatDesResultats;
use App\Actions\Suivi\FaireLePointDeLaPhase;
use App\Actions\Suivi\FaireLePointDeLEdition;
use App\Actions\Suivi\FaireLePointDuScrutin;
use App\Enums\Acces\CodeRole;
use App\Enums\Scrutins\StatutScrutin;
use App\Http\Controllers\Controller;
use App\Models\Edition;
use App\Models\Export;
use App\Models\Phase;
use App\Models\Scrutin;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Writer;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Exports des listes électorales, des listes d'émargement et des résultats publiés (module 08), en CSV, Excel (.xlsx) ou PDF
 * selon le paramètre « format » (CSV par défaut). Le PDF porte un QR code de vérification en ligne.
 */
class ExportController extends Controller
{
    public const FORMATS = ['csv', 'xlsx', 'pdf'];

    public function __construct(
        private LignesExport $lignesExport,
        private TableauPdf $tableauPdf,
        private LienVerification $lien,
    ) {}

    /**
     * Liste électorale d'un scrutin : comité, observateur, ou point focal limité à sa structure (R4). Sans l'émargement.
     */
    public function listeElectorale(Request $request, Scrutin $scrutin): StreamedResponse|Response
    {
        $utilisateur = $request->user();
        abort_unless($utilisateur->can('observer') || $utilisateur->can('controler-listes'), 403);
        $perimetre = $utilisateur->aLeRole(CodeRole::Comite, CodeRole::Observateur, CodeRole::Administrateur) ? null : $utilisateur->perimetre();

        ['entete' => $entete, 'lignes' => $lignes] = $this->lignesExport->listeElectorale($scrutin, $perimetre);

        return $this->exporter($request, 'liste', $scrutin, "liste-electorale-{$scrutin->code}", 'Liste électorale', $entete, $lignes, $perimetre);
    }

    /**
     * Liste d'émargement d'un scrutin (qui a voté, qui n'a pas voté), visible dès l'ouverture pour relancer les
     * électeurs (R46) : comité, observateur, ou point focal limité à sa structure (R4). Filtre « statut » : votants,
     * abstentions, ou tous par défaut.
     */
    public function emargement(Request $request, Scrutin $scrutin): StreamedResponse|Response
    {
        $perimetre = $this->perimetre($request);
        abort_unless($scrutin->emargementVisible(), 404);

        $aVote = self::filtreEmargement($request->query('statut'));
        ['entete' => $entete, 'lignes' => $lignes] = $this->lignesExport->emargement($scrutin, $perimetre, $aVote);
        $titre = match ($aVote) {
            true => 'Émargement : votants',
            false => 'Émargement : électeurs qui n’ont pas voté',
            null => 'Liste d’émargement',
        };

        return $this->exporter($request, 'emargement', $scrutin, "emargement-{$scrutin->code}".match ($aVote) {
            true => '-votants', false => '-abstentions', null => '',
        }, $titre, $entete, $lignes, $perimetre, $aVote);
    }

    /**
     * Point sur un scrutin en PDF : participation, quorum, participation par structure et par heure, candidates ; les
     * voix une fois le dépouillement visible (R46, R54). En annexe facultative (« emargement=1 »), la liste
     * d'émargement du périmètre.
     */
    public function point(Request $request, Scrutin $scrutin, FaireLePointDuScrutin $point): Response
    {
        $perimetre = $this->perimetre($request);
        $utilisateur = $request->user();
        $scrutin->load(['phase.edition', 'college', 'poleElectoral', 'procesVerbal']);

        $avecVoix = $scrutin->procesVerbal !== null
            && ($scrutin->statut === StatutScrutin::ResultatsPublies || $utilisateur->can('piloter') || $utilisateur->can('observer'));
        $annexe = $request->boolean('emargement') && $scrutin->emargementVisible();
        $edition = now();

        $pdf = Pdf::loadView('exports.point-scrutin', [
            'scrutin' => $scrutin,
            'point' => $point->handle($scrutin, $perimetre, $avecVoix),
            'avecVoix' => $avecVoix,
            'provisoire' => $avecVoix && $scrutin->statut !== StatutScrutin::ResultatsPublies,
            'restreint' => $perimetre !== null,
            'emargement' => $annexe ? $this->lignesExport->emargement($scrutin, $perimetre) : null,
            'fuseau' => Scrutin::FUSEAU,
            'editeLe' => $edition,
            'editePar' => $utilisateur->name,
        ])->setPaper('a4')->setOption('isFontSubsettingEnabled', true)->output();

        return response($pdf, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.Str::slug("point-{$scrutin->code}").'.pdf"',
        ]);
    }

    /**
     * Point sur une édition entière en PDF : participation de chaque phase et de chaque scrutin, quorum, lauréates
     * (provisoires avant la publication) et femmes modèles. Comité, observateur et administrateur, qui suivent toute
     * la DGTCP.
     */
    public function pointEdition(Request $request, Edition $edition, FaireLePointDeLEdition $point): Response
    {
        $pdf = Pdf::loadView('exports.point-edition', [
            'edition' => $edition,
            'point' => $point->handle($edition),
            'editeLe' => now(),
            'editePar' => $request->user()->name,
        ])->setPaper('a4')->setOption('isFontSubsettingEnabled', true)->output();

        return response($pdf, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.Str::slug("point-edition-{$edition->annee}").'.pdf"',
        ]);
    }

    /**
     * Point sur une phase en PDF : participation de la phase et de ses scrutins classés par taux, lauréates
     * (provisoires avant la publication) et points d'attention (ex æquo à départager, scrutins sans votant). Comité,
     * observateur et administrateur, qui suivent toute la DGTCP.
     */
    public function pointPhase(Request $request, Phase $phase, FaireLePointDeLaPhase $point): Response
    {
        $parStructure = $request->boolean('structures');
        $pdf = Pdf::loadView('exports.point-phase', [
            'edition' => $phase->edition,
            'point' => $point->handle($phase, $parStructure),
            'parStructure' => $parStructure,
            'editeLe' => now(),
            'editePar' => $request->user()->name,
        ])->setPaper('a4')->setOption('isFontSubsettingEnabled', true)->output();

        return response($pdf, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.Str::slug("point-{$phase->edition->annee}-phase-{$phase->numero}".($parStructure ? '-par-structure' : '')).'.pdf"',
        ]);
    }

    /**
     * Lauréates d'une phase qualifiées pour la phase suivante, en PDF, regroupées par pôle ; provisoire tant que des
     * scrutins de la phase ne sont pas publiés. Seulement pour une phase suivie d'une autre (comité, observateur,
     * administrateur).
     */
    public function qualifiees(Request $request, Phase $phase, EtablirQualifiees $etablir): Response
    {
        $suivante = $phase->phaseSuivante();
        abort_if($suivante === null, 404);

        $pdf = Pdf::loadView('exports.qualifiees', [
            'phase' => $phase->load('edition'),
            'suivante' => $suivante,
            'etat' => $etablir->handle($phase),
            'editeLe' => now(),
            'editePar' => $request->user()->name,
        ])->setPaper('a4')->setOption('isFontSubsettingEnabled', true)->output();

        return response($pdf, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.Str::slug("qualifiees-{$phase->edition->annee}-phase-{$phase->numero}").'.pdf"',
        ]);
    }

    /**
     * État des résultats en PDF, imprimable dès le dépouillement : provisoire tant que le comité n'a pas validé
     * (R51, R54). Visible comme l'onglet « Résultats » : par tous une fois publiés, avant par le comité, l'administrateur
     * et l'observateur.
     */
    public function etatResultats(Request $request, Scrutin $scrutin, EtatDesResultats $etat): Response
    {
        $utilisateur = $request->user();
        $scrutin->load(['phase.edition', 'poleElectoral', 'procesVerbal']);
        abort_if($scrutin->procesVerbal === null, 404);
        $publieEtVisible = $scrutin->statut === StatutScrutin::ResultatsPublies && $scrutin->phase->edition->montreSesResultatsA($utilisateur);
        abort_unless($publieEtVisible || $utilisateur->can('piloter') || $utilisateur->can('observer'), 403);

        $donnees = $etat->handle($scrutin);
        $pdf = Pdf::loadView('exports.etat-resultats', [
            'scrutin' => $scrutin,
            'etat' => $donnees,
            'editeLe' => now(),
            'editePar' => $utilisateur->name,
        ])->setPaper('a4')->setOption('isFontSubsettingEnabled', true)->output();

        return response($pdf, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.Str::slug("etat-resultats-{$donnees['etat']}-{$scrutin->code}").'.pdf"',
        ]);
    }

    /**
     * Filtre de la liste d'émargement : « votants », « abstentions », ou tous.
     */
    public static function filtreEmargement(mixed $statut): ?bool
    {
        return match ($statut) {
            'votants' => true,
            'abstentions' => false,
            default => null,
        };
    }

    /**
     * Comité, observateur ou administrateur : tout le scrutin ; point focal : ses structures (R4) ; sinon refus.
     *
     * @return list<int>|null
     */
    private function perimetre(Request $request): ?array
    {
        $utilisateur = $request->user();
        abort_unless($utilisateur->can('observer') || $utilisateur->can('controler-listes'), 403);

        return $utilisateur->aLeRole(CodeRole::Comite, CodeRole::Observateur, CodeRole::Administrateur) ? null : $utilisateur->perimetre();
    }

    /**
     * Résultats d'un scrutin, uniquement après leur publication (R46, R54).
     */
    public function resultats(Request $request, Scrutin $scrutin): StreamedResponse|Response
    {
        abort_unless($scrutin->statut === StatutScrutin::ResultatsPublies, 404);
        // R54 : résultats masqués aux électeurs par le comité.
        abort_unless($scrutin->phase->edition->montreSesResultatsA($request->user()), 404);

        ['entete' => $entete, 'lignes' => $lignes] = $this->lignesExport->resultats($scrutin);

        return $this->exporter($request, 'resultats', $scrutin, "resultats-{$scrutin->code}", 'Résultats', $entete, $lignes);
    }

    /**
     * Archive de « Mes exports » (coupons, documents d'une phase) : téléchargeable par son seul auteur, autant de fois
     * que nécessaire jusqu'à son expiration (Export::DUREE_HEURES).
     */
    public function telecharger(Request $request, Export $export): BinaryFileResponse
    {
        abort_unless($export->user_id === $request->user()->id, 403);
        abort_unless($export->telechargeable(), 404);

        $export->vu_le ??= now();
        $export->save();

        return response()->download(Storage::disk('local')->path($export->cheminArchive()), $export->nom_fichier, ['Content-Type' => 'application/zip', 'Cache-Control' => 'no-store, private']);
    }

    /**
     * @param  'liste'|'resultats'|'emargement'  $type
     * @param  list<string>  $entete
     * @param  list<list<string|int|float>>  $lignes
     * @param  list<int>|null  $perimetre
     */
    private function exporter(Request $request, string $type, Scrutin $scrutin, string $nom, string $titre, array $entete, array $lignes, ?array $perimetre = null, ?bool $aVote = null): StreamedResponse|Response
    {
        $format = in_array($request->query('format'), self::FORMATS, true) ? $request->query('format') : 'csv';
        $fichier = Str::slug($nom).'.'.$format;

        return match ($format) {
            'xlsx' => response()->streamDownload(function () use ($entete, $lignes): void {
                $classeur = new Writer;
                $classeur->openToFile('php://output');
                $classeur->addRow(Row::fromValuesWithStyle($entete, (new Style)->withFontBold(true)));
                foreach ($lignes as $ligne) {
                    $classeur->addRow(Row::fromValues($ligne));
                }
                $classeur->close();
            }, $fichier, ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']),
            'pdf' => $this->pdf($request, $type, $scrutin, $fichier, $titre, $entete, $lignes, $perimetre, $aVote),
            default => response()->streamDownload(function () use ($entete, $lignes): void {
                $sortie = fopen('php://output', 'w');
                fwrite($sortie, "\xEF\xBB\xBF");
                fputcsv($sortie, $entete, ';', '"', '');
                foreach ($lignes as $ligne) {
                    fputcsv($sortie, array_map('strval', $ligne), ';', '"', '');
                }
                fclose($sortie);
            }, $fichier, ['Content-Type' => 'text/csv; charset=UTF-8']),
        };
    }

    /**
     * Une liste d'émargement change à chaque vote : elle n'est vérifiable en ligne qu'une fois le vote terminé.
     *
     * @param  'liste'|'resultats'|'emargement'  $type
     * @param  list<string>  $entete
     * @param  list<list<string|int|float>>  $lignes
     * @param  list<int>|null  $perimetre
     */
    private function pdf(Request $request, string $type, Scrutin $scrutin, string $fichier, string $titre, array $entete, array $lignes, ?array $perimetre, ?bool $aVote = null): Response
    {
        $edition = now();
        $verifiable = $type !== 'emargement' || $scrutin->voteTermine();
        $verification = ! $verifiable ? null : $this->lien->export($type, $scrutin, $this->lignesExport->empreinte($lignes), count($lignes), $edition, $perimetre, match ($aVote) {
            true => 'votants', false => 'abstentions', null => null,
        });

        $pdf = $this->tableauPdf->handle($titre, $scrutin->phase->libelle.' · '.$scrutin->libelle, $entete, $lignes, $edition, $request->user()->name, $verification, $type === 'emargement' ? 'Émargement' : null);

        return response($pdf, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$fichier.'"',
        ]);
    }
}
