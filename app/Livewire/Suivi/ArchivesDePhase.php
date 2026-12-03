<?php

namespace App\Livewire\Suivi;

use App\Actions\Suivi\ArchiverDocumentsDePhase;
use App\Models\Export;
use App\Models\Phase;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Archives ZIP d'une phase (module 08) : listes électorales de tous les scrutins, avec les zones de vote sans scrutin,
 * listes des candidates, procès-verbaux, résultats provisoires et définitifs, un PDF par scrutin. Préparées en file d'attente, elles rejoignent « Mes exports ».
 * Comité, administrateur et observateur : l'archive couvre toute la DGTCP.
 */
class ArchivesDePhase extends Component
{
    #[Locked]
    public int $phaseId;

    public function mount(Phase $phase): void
    {
        Gate::authorize('observer');
        $this->phaseId = $phase->id;
    }

    #[Computed]
    public function phase(): Phase
    {
        return Phase::with('edition')->withCount('scrutins')->findOrFail($this->phaseId);
    }

    /**
     * Dernière archive de chaque type de la personne connectée pour la phase, ou null.
     *
     * @return array<string, Export|null>
     */
    #[Computed]
    public function archives(): array
    {
        $archiver = app(ArchiverDocumentsDePhase::class);

        return collect(ArchiverDocumentsDePhase::TYPES)->map(fn (string $libelle, string $type): ?Export => $archiver->derniere((int) Auth::id(), $this->phase, $type))->all();
    }

    /**
     * Archives qui ont du contenu pour la phase : seules leurs boutons s'affichent.
     *
     * @return array<string, string>
     */
    #[Computed]
    public function proposees(): array
    {
        $disponibles = app(ArchiverDocumentsDePhase::class)->disponibles($this->phase);

        return array_filter(ArchiverDocumentsDePhase::TYPES, fn (string $type): bool => $disponibles[$type] > 0, ARRAY_FILTER_USE_KEY);
    }

    #[Computed]
    public function enCours(): bool
    {
        return collect($this->archives)->contains(fn (?Export $export): bool => $export?->enCours() ?? false);
    }

    public function preparer(string $type, ArchiverDocumentsDePhase $archiver): void
    {
        Gate::authorize('observer');
        abort_unless(isset(ArchiverDocumentsDePhase::TYPES[$type]), 404);

        $nombre = $archiver->lancer(Auth::user(), $this->phase, $type);
        unset($this->archives, $this->enCours, $this->proposees);

        if ($nombre === 0) {
            $this->dispatch('erreur', message: ArchiverDocumentsDePhase::VIDE[$type]);

            return;
        }

        $this->dispatch('export-demande');
        $this->dispatch('notifier', message: "Préparation de l’archive : {$nombre} document(s). Vous la retrouverez ici et dans « Mes exports » dès qu’elle sera prête.", ton: 'succes');
    }

    public function render(): View
    {
        return view('livewire.suivi.archives-de-phase', ['types' => ArchiverDocumentsDePhase::TYPES]);
    }
}
