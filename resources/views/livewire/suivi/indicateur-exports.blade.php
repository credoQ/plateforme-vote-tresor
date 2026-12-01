<div class="menu-exports" x-data="{ ouvert: false }" x-on:click.outside="ouvert = false" x-on:keydown.escape.window="ouvert = false" @if ($suivies) wire:poll.4s="verifier" @endif>
    <button type="button" class="icone-bouton" x-on:click="ouvert = ! ouvert" x-bind:aria-expanded="ouvert" aria-haspopup="menu" aria-controls="menu-exports" aria-label="Mes exports{{ $this->nonVues > 0 ? ', '.$this->nonVues.' archive(s) prête(s)' : '' }}" title="Mes exports">
        @if ($suivies)
            <span class="roue" aria-hidden="true"></span>
        @else
            <i data-lucide="bell"></i>
        @endif
        @if ($this->nonVues > 0)
            <span class="compteur-notif" aria-hidden="true">{{ $this->nonVues > 9 ? '9+' : $this->nonVues }}</span>
        @endif
    </button>
    <div class="menu-profil__panneau menu-exports__panneau" id="menu-exports" role="menu" x-show="ouvert" x-transition.opacity.duration.150ms x-cloak>
        <div class="menu-profil__entete">
            <strong>Mes exports</strong>
            <small>{{ $this->nonVues > 0 ? $this->nonVues.' archive(s) prête(s) à télécharger' : 'Archives gardées deux heures' }}</small>
        </div>
        <div class="menu-profil__groupe">
            @forelse ($this->dernieres as $export)
                <div class="menu-exports__ligne" wire:key="indicateur-export-{{ $export->id }}">
                    <div class="menu-exports__texte">
                        <strong>{{ $export->libelle }}</strong>
                        <small>{{ $export->created_at->timezone('Africa/Porto-Novo')->format('d/m H:i') }}@if ($export->enCours()) · {{ $export->fait }} / {{ $export->total }}@endif</small>
                    </div>
                    @if ($export->telechargeable())
                        <a href="{{ route('exports.telecharger', $export) }}" class="btn btn-secondaire btn--sm" role="menuitem"><i data-lucide="download"></i>ZIP</a>
                    @else
                        <span class="badge {{ $export->badgeStatut() }}">{{ $export->libelleStatut() }}</span>
                    @endif
                </div>
            @empty
                <p class="menu-exports__vide">Aucune archive récente.</p>
            @endforelse
        </div>
        <div class="menu-profil__groupe">
            <a wire:navigate href="{{ route('exports.index') }}" class="menu-profil__lien" role="menuitem"><i data-lucide="folder-archive"></i>Tous mes exports</a>
        </div>
    </div>
</div>
