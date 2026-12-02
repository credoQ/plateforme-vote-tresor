{{-- Palmarès : filtres appliqués pendant la saisie. La liste des phases dépend de l'édition choisie : sa clé
     (wire:key) change avec l'année, pour que Livewire la reconstruise malgré wire:ignore. --}}
<div>
    <div class="titre-page">
        <div>
            <div class="surtitre">{{ $edition?->libelle ?? 'Résultats' }}</div>
            <h1>Palmarès</h1>
        </div>
    </div>

    @if ($palmares === null)
        <div class="carte"><div class="carte__corps"><div class="etat-vide"><i data-lucide="trophy"></i><p>Aucun résultat n’est disponible pour l’instant.</p></div></div></div>
    @else
        <div class="carte espace-bloc">
            <div class="barre-filtres">
                <x-filtre libelle="Recherche" pour="filtre-recherche" large>
                    <div class="champ-icone"><i data-lucide="search"></i><input id="filtre-recherche" type="search" class="champ" wire:model.live.debounce.400ms="recherche" placeholder="Zone de vote, lauréate ou matricule"></div>
                </x-filtre>
                <x-filtre libelle="Édition" pour="filtre-annee">
                    <x-select-recherche compact wire:ignore>
                        <select id="filtre-annee" class="champ" wire:model.live="annee">
                            @foreach ($annees as $choix)
                                <option value="{{ $choix }}" @selected($edition->annee === $choix)>{{ $choix }}</option>
                            @endforeach
                        </select>
                    </x-select-recherche>
                </x-filtre>
                <x-filtre libelle="Phase" pour="filtre-phase">
                    <x-select-recherche compact wire:ignore wire:key="filtre-phase-{{ $edition->annee }}">
                        <select id="filtre-phase" class="champ" wire:model.live="phase">
                            <option value="">Toutes les phases</option>
                            @foreach ($phases as $choix)
                                <option value="{{ $choix->numero }}" @selected($phase === (string) $choix->numero)>{{ $choix->libelle }}</option>
                            @endforeach
                        </select>
                    </x-select-recherche>
                </x-filtre>
                <x-fin-filtres :total="$totalScrutins" libelle="résultat(s)" :actifs="$filtresActifs" :reinitialiser="route('palmares', ['annee' => $edition->annee])" />
            </div>
        </div>

        <div wire:loading.class="est-en-chargement">
            @if ($palmares['femmes_modeles']->isNotEmpty())
                <div class="grille-tuiles espace-bloc">
                    @foreach ($palmares['femmes_modeles'] as $femme)
                        <div class="tuile tuile--heros" wire:key="femme-modele-{{ $femme->id }}">
                            <div class="tuile__haut"><span class="surtitre">Femme modèle du Trésor {{ $edition->annee }}</span><span class="tuile__icone"><i data-lucide="crown"></i></span></div>
                            <div class="tuile__valeur">{{ $femme->agent->nomComplet() }}</div>
                            <div class="tuile__detail">{{ $femme->scrutin->libelle }} · {{ $femme->nb_voix }} voix</div>
                        </div>
                    @endforeach
                </div>
            @endif

            @forelse ($palmares['phases'] as $phaseDuPalmares)
                <section class="carte espace-bloc" wire:key="phase-{{ $edition->annee }}-{{ $phaseDuPalmares['numero'] }}">
                    <div class="carte__entete"><h2>{{ $phaseDuPalmares['phase'] }}</h2><span class="carte__entete-fin aide">{{ $phaseDuPalmares['scrutins']->count() }} résultat(s) publié(s)</span></div>
                    <div class="tableau-defilant">
                        <table class="tableau tableau--fiches">
                            <thead><tr><th>Zone de vote</th><th>Lauréate(s)</th><th>Matricule</th><th class="nombre">Voix</th><th class="actions">Documents</th></tr></thead>
                            <tbody>
                                @foreach ($phaseDuPalmares['scrutins'] as $resultat)
                                    <tr wire:key="resultat-{{ $resultat['id'] }}">
                                        <td><strong>{{ $resultat['libelle'] }}</strong> <span class="aide">· {{ $resultat['code'] }}</span></td>
                                        @if ($resultat['laureates']->isEmpty())
                                            <td colspan="3"><span class="aide">Aucune lauréate (aucune voix)</span></td>
                                        @else
                                            <td>@foreach ($resultat['laureates'] as $laureate)<div><span class="badge badge--accent">Lauréate</span> {{ $laureate['agent'] }}</div>@endforeach</td>
                                            <td>@foreach ($resultat['laureates'] as $laureate)<div>{{ $laureate['matricule'] }}</div>@endforeach</td>
                                            <td class="nombre">@foreach ($resultat['laureates'] as $laureate)<div>{{ $laureate['voix'] }}</div>@endforeach</td>
                                        @endif
                                        <td class="actions">
                                            <a href="{{ route('exports.resultats', [$resultat['cle'], 'format' => 'pdf']) }}" class="btn btn-discret btn--icone" title="Résultats (PDF)" aria-label="Résultats de {{ $resultat['libelle'] }} (PDF)"><i data-lucide="file-down"></i></a>
                                            @if ($resultat['procesVerbal'])
                                                <a href="{{ route('resultats.proces-verbal', $resultat['cle']) }}" target="_blank" rel="noopener" class="btn btn-discret btn--icone" title="Procès-verbal" aria-label="Procès-verbal de {{ $resultat['libelle'] }}"><i data-lucide="file-text"></i></a>
                                            @endif
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </section>
            @empty
                <div class="carte"><div class="carte__corps"><div class="etat-vide"><i data-lucide="trophy"></i><p>{{ $filtresActifs ? 'Aucun résultat ne correspond aux filtres.' : 'Aucun résultat publié pour l’instant.' }}</p></div></div></div>
            @endforelse
        </div>
    @endif
</div>
