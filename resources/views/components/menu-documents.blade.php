@props(['libelle' => 'Documents', 'icone' => 'file-chart-column', 'petit' => false])
{{-- Menu déroulant de documents (.menu-deroulant) : un bouton secondaire ouvre la liste des liens passés dans le slot,
     chacun en <a class="menu-deroulant__lien">. État d'ouverture en Alpine, sans aller-retour serveur ; fermé par un
     clic au dehors, Échap ou le choix d'un lien. --}}
<div class="menu-deroulant" x-data="{ ouvert: false }" x-on:click.outside="ouvert = false" x-on:keydown.escape.window="ouvert = false">
    <button type="button" @class(['btn', 'btn-secondaire', 'btn--sm' => $petit]) x-on:click="ouvert = ! ouvert" x-bind:aria-expanded="ouvert" aria-haspopup="menu">
        <i data-lucide="{{ $icone }}"></i>{{ $libelle }}<i data-lucide="chevron-down" class="menu-deroulant__chevron"></i>
    </button>
    <div class="menu-deroulant__panneau" role="menu" x-show="ouvert" x-on:click="ouvert = false" x-transition.opacity.duration.150ms x-cloak>
        {{ $slot }}
    </div>
</div>
