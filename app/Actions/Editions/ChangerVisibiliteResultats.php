<?php

namespace App\Actions\Editions;

use App\Actions\Audit\Journaliser;
use App\Enums\Audit\ActionAuditee;
use App\Models\Edition;
use Illuminate\Support\Facades\DB;

/**
 * Rend les résultats d'une édition visibles par les électeurs, ou les leur masque (R54). Réglable à tout moment par
 * le comité : masqués, les électeurs ne voient ni le palmarès, ni les résultats publiés, ni leur qualification, et
 * ne reçoivent pas les e-mails de publication. Les profils de gestion voient toujours tout.
 */
class ChangerVisibiliteResultats
{
    public function __construct(private Journaliser $journal) {}

    public function handle(Edition $edition, bool $visibles): Edition
    {
        return DB::transaction(function () use ($edition, $visibles): Edition {
            $edition = Edition::lockForUpdate()->findOrFail($edition->id);

            if ($edition->resultats_visibles !== $visibles) {
                $edition->update(['resultats_visibles' => $visibles]);
                $this->journal->handle(ActionAuditee::VisibiliteResultatsModifiee, $edition, ['annee' => $edition->annee, 'visibles' => $visibles]);
            }

            return $edition;
        });
    }
}
