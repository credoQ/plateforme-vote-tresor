<?php

namespace App\Livewire\Electeur;

use App\Enums\Editions\StatutEdition;
use App\Enums\Editions\StatutPhase;
use App\Enums\Scrutins\StatutScrutin;
use App\Models\Candidate;
use App\Models\Edition;
use App\Models\Inscription;
use App\Models\Scrutin;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Livewire\Attributes\Computed;
use Livewire\Component;

/**
 * Accueil de l'espace électeur : son scrutin de la phase ouverte, sa qualification et les résultats publiés.
 * L'état du scrutin se rafraîchit seul pendant une phase ouverte. La candidature (retrait, photo du bulletin) n'y
 * apparaît pas : elle se gère par le point focal, le comité ou l'administrateur (R32). Aucun choix de vote n'y
 * transite. Quand le comité masque les résultats de l'édition en cours, l'électeur n'en voit rien : ni résultats
 * publiés (la carte disparaît, et son scrutin s'affiche « Clos »), ni qualification, ni titre de femme modèle (R54).
 */
class Accueil extends Component
{
    /**
     * Seul un utilisateur connecté y accède, à chaque requête du composant.
     */
    public function boot(): void
    {
        abort_unless(Auth::check(), 403);
    }

    #[Computed]
    public function inscription(): ?Inscription
    {
        $agentId = $this->utilisateur()->agent_id;

        return $agentId === null ? null : Inscription::query()
            ->with('scrutin.phase.edition')
            ->where('agent_id', $agentId)
            ->whereHas('scrutin.phase', fn ($phase) => $phase->where('statut', StatutPhase::Ouverte->value))
            ->first();
    }

    public function render(): View
    {
        $utilisateur = $this->utilisateur()->loadMissing('agent');
        $scrutin = $this->inscription?->scrutin;
        $resultatsVisibles = Edition::enCours()->resultatsVisiblesPour($utilisateur)->exists();

        return view('livewire.electeur.accueil', [
            'prenom' => $utilisateur->agent ? Str::of($utilisateur->agent->prenoms)->before(' ')->toString() : $utilisateur->name,
            'affectation' => $utilisateur->agent?->affectationLe(),
            'qualification' => $utilisateur->agent_id === null || ! $resultatsVisibles ? null : $this->qualification($utilisateur->agent_id),
            'femmeModele' => $resultatsVisibles ? $this->femmeModele($utilisateur->agent_id) : null,
            'inscription' => $this->inscription,
            'scrutin' => $scrutin,
            'statutDuScrutin' => $this->statutAffiche($scrutin, $resultatsVisibles),
            'peutVoter' => $scrutin !== null && ! $this->inscription->a_vote && $scrutin->statut === StatutScrutin::Ouvert && $utilisateur->can('voter'),
            'nbCandidates' => $scrutin?->statut === StatutScrutin::Ouvert ? $scrutin->candidates()->actives()->count() : null,
            'resultatsVisibles' => $resultatsVisibles,
            'resultats' => $resultatsVisibles ? $this->resultats($utilisateur->agent_id) : ['miens' => new Collection, 'phases' => []],
            'echeance' => $this->prochaineEcheance($scrutin),
        ]);
    }

    /**
     * Prochain changement prévu de l'état du scrutin (ouverture, puis fermeture) tant que l'électeur n'a pas voté :
     * la page se rafraîchit une seule fois à ce moment-là, au lieu d'interroger le serveur chaque minute. Le délai est
     * calculé par le serveur (l'horloge du téléphone peut être fausse) ; null s'il n'y a rien à attendre.
     *
     * @return array{horodatage: int, secondes: int}|null
     */
    private function prochaineEcheance(?Scrutin $scrutin): ?array
    {
        if ($scrutin === null || $this->inscription->a_vote) {
            return null;
        }

        $echeance = collect([$scrutin->date_heure_ouverture, $scrutin->date_heure_fermeture])
            ->filter(fn ($date): bool => $date !== null && $date->isFuture())
            ->min();

        return $echeance === null ? null : ['horodatage' => $echeance->getTimestamp(), 'secondes' => (int) now()->diffInSeconds($echeance)];
    }

    /**
     * État du scrutin affiché à l'électeur : « Clos » tant que ses résultats sont validés ou publiés mais masqués par le
     * comité (R54), pour ne pas annoncer des résultats qu'il ne peut pas consulter.
     */
    private function statutAffiche(?Scrutin $scrutin, bool $resultatsVisibles): ?StatutScrutin
    {
        if ($scrutin === null) {
            return null;
        }

        $resultatsArretes = in_array($scrutin->statut, [StatutScrutin::ResultatsValides, StatutScrutin::ResultatsPublies], true);

        return $resultatsArretes && ! $resultatsVisibles ? StatutScrutin::Clos : $scrutin->statut;
    }

    private function utilisateur(): User
    {
        /** @var User */
        return Auth::user();
    }

    /**
     * Annonces de la plateforme (module 08) : résultats publiés de l'édition en cours. D'abord ceux des scrutins où
     * l'agent est inscrit, avec leur PDF ; puis, pour chaque phase qui en a, la plus récente d'abord, le nombre de
     * résultats publiés, qui mène à la page des résultats filtrée sur la phase.
     *
     * @return array{miens: Collection<int, Scrutin>, phases: list<array{numero: int, libelle: string, publies: int, total: int}>}
     */
    private function resultats(?int $agentId): array
    {
        $edition = Edition::enCours()->first();
        if ($edition === null) {
            return ['miens' => new Collection, 'phases' => []];
        }

        $miens = $agentId === null ? new Collection : Scrutin::query()
            ->with(['phase', 'procesVerbal'])
            ->whereHas('phase', fn ($phase) => $phase->where('edition_id', $edition->id))
            ->whereHas('inscriptions', fn ($inscription) => $inscription->where('agent_id', $agentId))
            ->where('statut', StatutScrutin::ResultatsPublies->value)
            ->get()
            ->sortByDesc(fn (Scrutin $scrutin): int => $scrutin->phase->numero)
            ->values();

        $phases = $edition->phases()
            ->withCount([
                'scrutins as total' => fn ($scrutin) => $scrutin->where('statut', '!=', StatutScrutin::Annule->value),
                'scrutins as publies' => fn ($scrutin) => $scrutin->where('statut', StatutScrutin::ResultatsPublies->value),
            ])
            ->reorder('numero', 'desc')
            ->get()
            ->filter(fn ($phase): bool => $phase->publies > 0)
            ->map(fn ($phase): array => ['numero' => $phase->numero, 'libelle' => $phase->libelle, 'publies' => (int) $phase->publies, 'total' => (int) $phase->total])
            ->values()
            ->all();

        return ['miens' => $miens, 'phases' => $phases];
    }

    /**
     * Titre de femme modèle du Trésor de l'agent dans l'édition en cours (R53) : année et scrutin, sinon null.
     *
     * @return array{annee: int, scrutin: string}|null
     */
    private function femmeModele(?int $agentId): ?array
    {
        $edition = $agentId === null ? null : Edition::enCours()->first();
        $elue = $edition?->femmesModeles()->firstWhere('agent_id', $agentId);

        return $elue === null ? null : ['annee' => $edition->annee, 'scrutin' => $elue->scrutin->libelle];
    }

    /**
     * Dernière qualification de l'agent dans l'édition en cours (R35, R52), tant que la phase pour laquelle
     * elle est qualifiée n'est pas clôturée : la plateforme l'affiche aussi à celles qui n'ont pas d'adresse e-mail.
     *
     * @return array{scrutin: string, rang: int, phase: string}|null
     */
    private function qualification(int $agentId): ?array
    {
        $laureate = Candidate::query()
            ->with('scrutin.phase')
            ->where('agent_id', $agentId)
            ->where('est_laureate', true)
            ->actives()
            ->whereHas('scrutin', fn ($scrutin) => $scrutin
                ->where('statut', StatutScrutin::ResultatsPublies->value)
                ->whereHas('phase.edition', fn ($edition) => $edition->where('statut', StatutEdition::EnCours->value)))
            ->get()
            ->sortByDesc(fn (Candidate $candidate): int => $candidate->scrutin->phase->numero)
            ->first();

        $phaseSuivante = $laureate?->scrutin->phase->phaseSuivante();

        if ($phaseSuivante === null || $phaseSuivante->statut === StatutPhase::Cloturee) {
            return null;
        }

        return ['scrutin' => $laureate->scrutin->libelle, 'rang' => $laureate->rang, 'phase' => $phaseSuivante->libelle];
    }
}
