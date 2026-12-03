<x-layouts.app :titre="'Résultats · '.$phase->libelle" :ariane="['Pilotage', 'Éditions', (string) $phase->edition->annee, 'Résultats de la phase']" actif="editions">
    <div class="titre-page">
        <div>
            <h1>Résultats de la phase</h1>
            <p>{{ $phase->edition->libelle }} · {{ $phase->libelle }}</p>
        </div>
        <div class="titre-page__actions">
            <a wire:navigate href="{{ route('editions.show', [$phase->edition, 'phase' => $phase->numero]) }}" class="btn btn-tertiaire"><i data-lucide="arrow-left"></i>Retour à l’édition</a>
            <x-menu-documents>
                <a href="{{ route('exports.point-phase', $phase) }}" class="menu-deroulant__lien" role="menuitem"><i data-lucide="file-chart-column"></i>Point sur la phase</a>
                <a href="{{ route('exports.point-phase', [$phase, 'structures' => 1]) }}" class="menu-deroulant__lien" role="menuitem"><i data-lucide="building-2"></i>Point par structure</a>
                @if ($qualifieesDisponibles)
                    <a href="{{ route('exports.qualifiees', $phase) }}" class="menu-deroulant__lien" role="menuitem"><i data-lucide="award"></i>Lauréates qualifiées</a>
                @endif
            </x-menu-documents>
        </div>
    </div>

    <div class="carte espace-bloc">
        <livewire:suivi.archives-de-phase :phase="$phase" :key="'archives-phase-'.$phase->id" />
    </div>

    <livewire:resultats.resultats-de-la-phase :phase="$phase" />
</x-layouts.app>
