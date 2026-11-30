<?php

namespace App\Livewire\Suivi;

use App\Actions\Suivi\PreparerExports;
use App\Enums\Suivi\StatutExport;
use App\Models\Export;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * « Mes exports » (module 08) : les archives ZIP demandées par la personne connectée (coupons d'accès, documents d'une
 * phase), à retélécharger tant qu'elles n'ont pas expiré, ou à retirer. Rafraîchie tant qu'une archive se prépare.
 */
class MesExports extends Component
{
    use WithPagination;

    #[Url]
    public string $recherche = '';

    #[Url]
    public string $statut = '';

    /**
     * Contrôle des droits à chaque requête du composant, mises à jour comprises.
     */
    public function boot(): void
    {
        Gate::authorize('observer');
    }

    public function updated(string $propriete): void
    {
        if (in_array($propriete, ['recherche', 'statut'], true)) {
            $this->resetPage();
        }
    }

    /**
     * @return LengthAwarePaginator<int, Export>
     */
    #[Computed]
    public function exports(): LengthAwarePaginator
    {
        $recherche = trim($this->recherche);

        return Export::de(Auth::user())
            ->when($recherche !== '', fn ($q) => $q->where(fn ($r) => $r->whereLike('libelle', "%{$recherche}%")->orWhereLike('nom_fichier', "%{$recherche}%")))
            ->when($this->statut === 'EXPIREE', fn ($q) => $q->where('statut', StatutExport::Prete->value)->where('expire_le', '<=', now()))
            ->when($this->statut === StatutExport::Prete->value, fn ($q) => $q->where('statut', StatutExport::Prete->value)->where('expire_le', '>', now()))
            ->when(in_array($this->statut, [StatutExport::EnCours->value, StatutExport::Echec->value], true), fn ($q) => $q->where('statut', $this->statut))
            ->latest('id')
            ->paginate(config('app.lignes_par_page'));
    }

    #[Computed]
    public function enPreparation(): bool
    {
        return collect($this->exports->items())->contains(fn (Export $export): bool => $export->enCours());
    }

    public function retirer(int $id, PreparerExports $exports): void
    {
        $export = Export::de(Auth::user())->findOrFail($id);
        $exports->retirer($export);
        unset($this->exports, $this->enPreparation);

        $this->dispatch('notifier', message: "« {$export->libelle} » est retiré de vos exports.", ton: 'succes');
    }

    public function render(): View
    {
        return view('livewire.suivi.mes-exports', [
            'statuts' => [StatutExport::EnCours->value => 'En préparation', StatutExport::Prete->value => 'Prête', 'EXPIREE' => 'Expirée', StatutExport::Echec->value => 'En échec'],
            'filtresActifs' => trim($this->recherche) !== '' || $this->statut !== '',
        ]);
    }
}
