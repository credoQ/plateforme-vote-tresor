@props(['code', 'titre', 'icone', 'action' => 'Retour à l’accueil', 'iconeAction' => 'house', 'lien' => null])
{{-- Page d'erreur HTTP (resources/views/errors) : gabarit des écrans hors connexion, sans dépendre de la session,
     de la base ni du compte connecté, pour s'afficher même quand l'application est en difficulté. --}}
<x-layouts.invite :titre="$titre">
    <div class="page-erreur">
        <span class="pastille-icone page-erreur__icone"><i data-lucide="{{ $icone }}"></i></span>
        <div class="surtitre">Erreur {{ $code }}</div>
        <h2>{{ $titre }}</h2>
        <p>{{ $slot }}</p>
        <a href="{{ $lien ?? url('/') }}" class="btn btn-primaire connexion__bouton"><i data-lucide="{{ $iconeAction }}"></i>{{ $action }}</a>
    </div>
</x-layouts.invite>
