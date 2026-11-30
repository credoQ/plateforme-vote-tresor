{{-- Mes exports : archives ZIP de la personne connectée, filtrées sans recharger la page ; rafraîchies toutes les
     quatre secondes tant qu'une archive de la page se prépare. --}}
<div @if ($this->enPreparation) wire:poll.4s @endif>
    <div class="barre-filtres">
        <x-filtre libelle="Recherche" pour="filtre-recherche" large>
            <div class="champ-icone"><i data-lucide="search"></i><input id="filtre-recherche" type="search" class="champ" wire:model.live.debounce.400ms="recherche" placeholder="Archive ou fichier"></div>
        </x-filtre>
        <x-filtre libelle="Statut" pour="filtre-statut">
            <x-select-recherche compact wire:ignore>
                <select id="filtre-statut" class="champ" wire:model.live="statut">
                    <option value="">Tous les statuts</option>
                    @foreach ($statuts as $valeur => $libelle)
                        <option value="{{ $valeur }}" @selected($statut === $valeur)>{{ $libelle }}</option>
                    @endforeach
                </select>
            </x-select-recherche>
        </x-filtre>
        <x-fin-filtres :total="$this->exports->total()" libelle="archive(s)" :actifs="$filtresActifs" :reinitialiser="route('exports.index')" />
    </div>
    <div class="tableau-defilant" wire:loading.class="est-en-chargement">
        <table class="tableau tableau--fiches">
            <thead><tr><th>Archive</th><th>Demandée le</th><th>Statut</th><th>Disponible jusqu’au</th><th class="actions">Actions</th></tr></thead>
            <tbody>
                @forelse ($this->exports as $export)
                    <tr wire:key="export-{{ $export->id }}">
                        <td>
                            <strong>{{ $export->libelle }}</strong>
                            <div class="aide">{{ $export->nom_fichier }}@if ($export->tailleLisible()) · {{ $export->tailleLisible() }}@endif</div>
                        </td>
                        <td>{{ $export->created_at->timezone('Africa/Porto-Novo')->format('d/m/Y H:i') }}</td>
                        <td>
                            <span class="badge {{ $export->badgeStatut() }}">{{ $export->libelleStatut() }}</span>
                            @if ($export->enCours())
                                <div class="aide"><span class="chiffres">{{ $export->fait }} / {{ $export->total }}</span> document(s)</div>
                            @endif
                        </td>
                        <td>{{ $export->expire_le ? $export->disponibleJusqua() : '-' }}</td>
                        <td class="actions">
                            @if ($export->telechargeable())
                                <a href="{{ route('exports.telecharger', $export) }}" class="btn btn-secondaire btn--sm"><i data-lucide="download"></i>Télécharger</a>
                            @endif
                            @unless ($export->enCours())
                                <button type="button" class="btn btn-discret btn--sm" wire:click="retirer({{ $export->id }})" aria-label="Retirer {{ $export->libelle }}"><i data-lucide="trash-2"></i>Retirer</button>
                            @endunless
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="5"><div class="etat-vide"><i data-lucide="folder-archive"></i><p>{{ $filtresActifs ? 'Aucune archive ne correspond aux filtres.' : 'Aucune archive. Les archives ZIP des codes d’accès et des phases arrivent ici.' }}</p></div></td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    {{ $this->exports->onEachSide(1)->links('pagination.tresor-livewire', ['libelle' => 'archives']) }}
</div>
