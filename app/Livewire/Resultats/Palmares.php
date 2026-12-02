<?php

namespace App\Livewire\Resultats;

use App\Actions\Resultats\EtablirPalmares;
use App\Enums\Editions\StatutEdition;
use App\Models\Candidate;
use App\Models\Edition;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Résultats d'une édition (R53, R54), à partir des seuls résultats publiés : femmes modèles, puis chaque scrutin publié
 * de chaque phase (la plus récente d'abord) avec ses lauréates et ses documents, filtrés par édition, phase et
 * recherche (zone de vote, lauréate, matricule) sans recharger la page. Ouvert à tout utilisateur connecté ; un électeur ne
 * voit que les éditions dont le comité laisse les résultats visibles (R54).
 */
class Palmares extends Component
{
    #[Url]
    public string $annee = '';

    #[Url]
    public string $phase = '';

    #[Url]
    public string $recherche = '';

    public function boot(): void
    {
        abort_unless(Auth::check(), 403);
    }

    /**
     * Une édition demandée dans l'adresse (/palmares/{edition}) devient l'année affichée.
     */
    public function mount(?int $editionId = null): void
    {
        if ($editionId !== null && $this->annee === '') {
            $this->annee = (string) Edition::whereKey($editionId)->value('annee');
        }
    }

    public function updatedAnnee(): void
    {
        $this->phase = '';
    }

    /**
     * Édition demandée, sinon l'édition en cours, sinon la plus récente.
     */
    #[Computed]
    public function edition(): ?Edition
    {
        $visibles = fn (): Builder => Edition::resultatsVisiblesPour(Auth::user());

        return ((int) $this->annee > 0 ? $visibles()->where('annee', (int) $this->annee)->first() : null)
            ?? $visibles()->where('statut', StatutEdition::EnCours->value)->first()
            ?? $visibles()->orderByDesc('annee')->first();
    }

    /**
     * @return array{femmes_modeles: Collection<int, Candidate>, phases: Collection<int, array<string, mixed>>}|null
     */
    #[Computed]
    public function palmares(): ?array
    {
        if ($this->edition === null) {
            return null;
        }

        $palmares = app(EtablirPalmares::class)->handle($this->edition);
        $terme = mb_strtolower(trim($this->recherche));
        $phase = (int) $this->phase ?: null;

        $palmares['phases'] = $palmares['phases']
            ->filter(fn (array $ligne): bool => $phase === null || $ligne['numero'] === $phase)
            ->map(fn (array $ligne): array => [...$ligne, 'scrutins' => $ligne['scrutins']
                ->filter(fn (array $scrutin): bool => $terme === '' || str_contains($this->texteRecherche($scrutin), $terme))
                ->values()])
            ->filter(fn (array $ligne): bool => $ligne['scrutins']->isNotEmpty())
            ->values();

        return $palmares;
    }

    public function render(): View
    {
        return view('livewire.resultats.palmares', [
            'edition' => $this->edition,
            'palmares' => $this->palmares,
            'annees' => Edition::resultatsVisiblesPour(Auth::user())->orderByDesc('annee')->pluck('annee'),
            'phases' => $this->edition?->phases()->orderBy('numero')->get(['numero', 'libelle']) ?? collect(),
            'totalScrutins' => $this->palmares === null ? 0 : $this->palmares['phases']->sum(fn (array $ligne): int => $ligne['scrutins']->count()),
            'filtresActifs' => trim($this->recherche) !== '' || $this->phase !== '',
        ]);
    }

    /**
     * Texte d'un scrutin sur lequel porte la recherche : code et zone de vote, nom et matricule de ses lauréates.
     *
     * @param  array{code: string, libelle: string, laureates: Collection<int, array{agent: string, matricule: string}>}  $scrutin
     */
    private function texteRecherche(array $scrutin): string
    {
        return mb_strtolower(implode(' ', [
            $scrutin['code'],
            $scrutin['libelle'],
            ...$scrutin['laureates']->map(fn (array $l): string => $l['agent'].' '.$l['matricule'])->all(),
        ]));
    }
}
