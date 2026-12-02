<?php

namespace App\Livewire\Resultats;

use App\Actions\Resultats\TraiterResultatsEnLot;
use App\Enums\Scrutins\StatutScrutin;
use App\Models\Candidate;
use App\Models\Phase;
use App\Models\Scrutin;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Résultats des scrutins dépouillés d'une phase (module 07), pour le comité : validation et publication groupées des
 * scrutins cochés (R51). Seuls se cochent les scrutins qu'une action peut traiter : dépouillés sans égalité à
 * départager pour la validation, validés au procès-verbal généré pour la publication.
 */
class ResultatsDeLaPhase extends Component
{
    #[Locked]
    public int $phaseId;

    /**
     * Filtre : '' (tous), 'valider' (à valider) ou 'publier' (à publier).
     */
    #[Url(except: '')]
    public string $filtre = '';

    /**
     * Scrutins cochés (identifiants).
     *
     * @var list<string>
     */
    public array $selection = [];

    /**
     * Contrôle des droits à chaque requête du composant.
     */
    public function boot(): void
    {
        Gate::authorize('piloter');
    }

    public function mount(Phase $phase): void
    {
        $this->phaseId = $phase->id;
    }

    public function updatedFiltre(): void
    {
        $this->selection = [];
    }

    #[Computed]
    public function phase(): Phase
    {
        return Phase::with('edition')->findOrFail($this->phaseId);
    }

    /**
     * Scrutins dépouillés de la phase, prêts pour l'affichage.
     *
     * @return list<array{id: string, code: string, libelle: string, statut: string, badge: string, inscrits: int, votants: int, taux: float, laureates: string, validable: bool, publiable: bool, remarque: string|null}>
     */
    #[Computed]
    public function depouilles(): array
    {
        return Scrutin::query()
            ->where('phase_id', $this->phaseId)
            ->whereHas('procesVerbal')
            ->with(['procesVerbal', 'laureates.agent'])
            ->orderBy('code')
            ->get()
            ->map(function (Scrutin $scrutin): array {
                $pv = $scrutin->procesVerbal;
                $validable = $scrutin->statut === StatutScrutin::Clos && ! $pv->egalite_a_departager;
                $publiable = $scrutin->statut === StatutScrutin::ResultatsValides && $pv->fichier !== null;

                return [
                    'id' => (string) $scrutin->id,
                    'code' => $scrutin->code,
                    'libelle' => $scrutin->libelle,
                    'statut' => $scrutin->statut->libelle(),
                    'badge' => $scrutin->statut->badge(),
                    'inscrits' => $pv->nb_inscrits,
                    'votants' => $pv->nb_votants,
                    'taux' => (float) $pv->taux_participation,
                    'laureates' => $scrutin->laureates->map(fn (Candidate $c): string => $c->agent->nomComplet())->implode(', '),
                    'validable' => $validable,
                    'publiable' => $publiable,
                    'remarque' => match (true) {
                        $scrutin->statut === StatutScrutin::Clos && $pv->egalite_a_departager => 'Égalité à départager',
                        $scrutin->statut === StatutScrutin::ResultatsValides && $pv->fichier === null => 'Procès-verbal en préparation',
                        default => null,
                    },
                ];
            })
            ->all();
    }

    /**
     * Scrutins dépouillés retenus par le filtre.
     *
     * @return list<array<string, mixed>>
     */
    #[Computed]
    public function lignes(): array
    {
        return collect($this->depouilles)
            ->filter(fn (array $ligne): bool => match ($this->filtre) {
                'valider' => $ligne['validable'],
                'publier' => $ligne['publiable'],
                default => true,
            })
            ->values()
            ->all();
    }

    /**
     * @return array{valider: list<string>, publier: list<string>}
     */
    #[Computed]
    public function cochables(): array
    {
        $lignes = collect($this->lignes);

        return [
            'valider' => $lignes->where('validable', true)->pluck('id')->all(),
            'publier' => $lignes->where('publiable', true)->pluck('id')->all(),
        ];
    }

    /**
     * Coche tous les scrutins traitables de la liste, ou les décoche s'ils le sont déjà.
     */
    public function basculerTout(): void
    {
        $traitables = array_values(array_unique([...$this->cochables['valider'], ...$this->cochables['publier']]));
        $this->selection = array_diff($traitables, $this->selection) === [] ? [] : $traitables;
    }

    public function validerSelection(TraiterResultatsEnLot $lot): void
    {
        $scrutins = array_values(array_intersect($this->selection, $this->cochables['valider']));
        $this->rendreCompte($lot->valider($this->phase, $scrutins, Auth::user()), 'validé(s)', 'Les procès-verbaux se génèrent en arrière-plan ; la publication sera possible dès qu’ils seront prêts.');
    }

    public function publierSelection(TraiterResultatsEnLot $lot): void
    {
        $scrutins = array_values(array_intersect($this->selection, $this->cochables['publier']));
        $this->rendreCompte($lot->publier($this->phase, $scrutins), 'publié(s)', 'Les inscrits sont prévenus et les lauréates qualifiées pour la phase suivante.');
    }

    /**
     * @param  array{traites: list<string>, refus: array<string, string>}  $bilan
     */
    private function rendreCompte(array $bilan, string $participe, string $suite): void
    {
        $this->selection = [];
        unset($this->depouilles, $this->lignes, $this->cochables);

        if ($bilan['traites'] !== []) {
            $this->dispatch('notifier', message: count($bilan['traites'])." scrutin(s) {$participe}. {$suite}", ton: 'succes');
        }

        if ($bilan['refus'] !== []) {
            $details = collect($bilan['refus'])->map(fn (string $motif, string $code): string => "{$code} : {$motif}")->implode(' ');
            $this->dispatch('erreur', message: count($bilan['refus'])." scrutin(s) non traité(s). {$details}");
        }
    }

    public function render(): View
    {
        $depouilles = collect($this->depouilles);

        return view('livewire.resultats.resultats-de-la-phase', [
            'totalValidables' => $depouilles->where('validable', true)->count(),
            'totalPubliables' => $depouilles->where('publiable', true)->count(),
            'aValider' => count(array_intersect($this->selection, $this->cochables['valider'])),
            'aPublier' => count(array_intersect($this->selection, $this->cochables['publier'])),
            'toutCoche' => $this->selection !== [] && array_diff([...$this->cochables['valider'], ...$this->cochables['publier']], $this->selection) === [],
            'enPreparation' => $depouilles->contains('remarque', 'Procès-verbal en préparation'),
        ]);
    }
}
