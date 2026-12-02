<?php

namespace App\Actions\Editions;

use App\Actions\Audit\Journaliser;
use App\Enums\Audit\ActionAuditee;
use App\Enums\Editions\SourceFemmeModele;
use App\Models\Edition;
use App\Models\Export;
use App\Models\ProcesVerbal;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Supprime une édition d'essai et tout ce qu'elle a produit : phases, collèges, scrutins, listes électorales,
 * candidates, bulletins, procès-verbaux, archives de « Mes exports » et femmes modèles issues de la plateforme. Le
 * journal d'audit est conservé (ajout seul) et reçoit une entrée de la suppression. Les photos des candidates restent
 * sur le disque.
 */
class SupprimerEdition
{
    public function __construct(private Journaliser $journal) {}

    /**
     * @return array{scrutins: int, inscriptions: int, candidates: int, bulletins: int}
     */
    public function handle(Edition $edition): array
    {
        $fichiers = [];

        $bilan = DB::transaction(function () use ($edition, &$fichiers): array {
            $edition = Edition::lockForUpdate()->findOrFail($edition->id);
            $phases = $edition->phases()->pluck('id');
            $scrutins = DB::table('scrutins')->whereIn('phase_id', $phases)->pluck('id');
            $candidates = DB::table('candidates')->whereIn('scrutin_id', $scrutins);

            $bilan = [
                'scrutins' => $scrutins->count(),
                'inscriptions' => DB::table('inscriptions')->whereIn('scrutin_id', $scrutins)->count(),
                'candidates' => (clone $candidates)->count(),
                'bulletins' => DB::table('bulletins')->whereIn('scrutin_id', $scrutins)->count(),
            ];

            $fichiers = [
                ...ProcesVerbal::whereIn('scrutin_id', $scrutins)->whereNotNull('fichier')->pluck('fichier')->all(),
                ...Export::whereIn('phase_id', $phases)->get()->map->cheminArchive()->all(),
            ];

            // Les bulletins sont immuables (R44) et un procès-verbal publié est archivé (R55) : les verrous de la base ne
            // sont levés que dans cette transaction, et reviennent même en cas d'échec.
            DB::statement('ALTER TABLE bulletins DISABLE TRIGGER bulletins_immuables');
            DB::table('bulletins')->whereIn('scrutin_id', $scrutins)->delete();
            DB::statement('ALTER TABLE bulletins ENABLE TRIGGER bulletins_immuables');
            DB::statement('ALTER TABLE proces_verbaux DISABLE TRIGGER proces_verbaux_archives');
            DB::table('proces_verbaux')->whereIn('scrutin_id', $scrutins)->delete();
            DB::statement('ALTER TABLE proces_verbaux ENABLE TRIGGER proces_verbaux_archives');
            (clone $candidates)->update(['candidate_source_id' => null]);
            DB::table('scrutins')->whereIn('id', $scrutins)->delete();
            DB::table('femmes_modeles')->where('edition_id', $edition->id)->where('source', SourceFemmeModele::Plateforme->value)->delete();
            $edition->delete();

            $this->journal->handle(ActionAuditee::EditionSupprimee, null, ['annee' => $edition->annee, 'libelle' => $edition->libelle, ...$bilan]);

            return $bilan;
        });

        Storage::disk('local')->delete($fichiers);

        return $bilan;
    }
}
