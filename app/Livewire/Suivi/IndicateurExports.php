<?php

namespace App\Livewire\Suivi;

use App\Enums\Suivi\StatutExport;
use App\Models\Export;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * « Mes exports » dans l'en-tête : les dernières archives de la personne connectée. Tant qu'une archive se prépare,
 * l'indicateur vérifie son état toutes les quatre secondes et prévient dès qu'elle est prête, ou en échec.
 */
class IndicateurExports extends Component
{
    /**
     * Archives en préparation suivies depuis l'affichage.
     *
     * @var list<int>
     */
    public array $suivies = [];

    public function mount(): void
    {
        $this->suivies = $this->enPreparation();
    }

    /**
     * @return Collection<int, Export>
     */
    #[Computed]
    public function dernieres(): Collection
    {
        return Export::de(Auth::user())->latest('id')->limit(5)->get();
    }

    /**
     * Archives prêtes, pas encore téléchargées et toujours disponibles.
     */
    #[Computed]
    public function nonVues(): int
    {
        return Export::de(Auth::user())->where('statut', StatutExport::Prete->value)->whereNull('vu_le')->where('expire_le', '>', now())->count();
    }

    /**
     * Un écran vient de lancer une préparation : l'indicateur la suit.
     */
    #[On('export-demande')]
    public function suivre(): void
    {
        $this->suivies = array_values(array_unique([...$this->suivies, ...$this->enPreparation()]));
        unset($this->dernieres);
    }

    /**
     * Appelée toutes les quatre secondes tant qu'une archive se prépare : prévient de celles qui viennent de se terminer.
     */
    public function verifier(): void
    {
        $terminees = Export::de(Auth::user())->whereKey($this->suivies)->where('statut', '!=', StatutExport::EnCours->value)->get();
        foreach ($terminees as $export) {
            $export->statut === StatutExport::Prete
                ? $this->dispatch('notifier', message: "« {$export->libelle} » est prête : téléchargez-la depuis « Mes exports ».", ton: 'succes')
                : $this->dispatch('erreur', message: "« {$export->libelle} » n’a pas pu être préparée. Relancez-la ; si l’échec se répète, consultez l’écran « Tâches en échec ».");
        }

        $restantes = Export::de(Auth::user())->whereKey($this->suivies)->where('statut', StatutExport::EnCours->value)->pluck('id')->all();
        $this->suivies = array_values($restantes);
        unset($this->dernieres, $this->nonVues);
    }

    public function render(): View
    {
        return view('livewire.suivi.indicateur-exports');
    }

    /**
     * @return list<int>
     */
    private function enPreparation(): array
    {
        return Export::de(Auth::user())->where('statut', StatutExport::EnCours->value)->pluck('id')->all();
    }
}
