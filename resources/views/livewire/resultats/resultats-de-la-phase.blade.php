{{-- Résultats des scrutins dépouillés d'une phase : validation et publication groupées des scrutins cochés. La liste se
     rafraîchit seule tant qu'un procès-verbal validé est en préparation. --}}
<div @if ($enPreparation) wire:poll.5s @endif>
    <section class="carte espace-bloc">
        <div class="carte__entete">
            <h2>Scrutins dépouillés</h2>
            <div class="carte__entete-fin">
                <nav class="segment" aria-label="Scrutins affichés">
                    <button type="button" wire:click="$set('filtre', '')" @class(['est-actif' => $filtre === '']) @if ($filtre === '') aria-current="true" @endif>Tous</button>
                    <button type="button" wire:click="$set('filtre', 'valider')" @class(['est-actif' => $filtre === 'valider']) @if ($filtre === 'valider') aria-current="true" @endif>À valider ({{ $totalValidables }})</button>
                    <button type="button" wire:click="$set('filtre', 'publier')" @class(['est-actif' => $filtre === 'publier']) @if ($filtre === 'publier') aria-current="true" @endif>À publier ({{ $totalPubliables }})</button>
                </nav>
            </div>
        </div>

        <div class="barre-selection" @if ($selection === []) hidden @endif>
            <span><strong class="chiffres">{{ count($selection) }}</strong> scrutin(s) coché(s)</span>
            <div class="barre-selection__actions">
                @if ($aValider > 0)
                    <button type="button" class="btn btn-primaire btn--sm" wire:loading.attr="disabled" wire:target="validerSelection"
                            x-on:click="window.confirmer({ titre: @js('Valider les résultats de '.$aValider.' scrutin(s) ?'), texte: 'Chaque scrutin reçoit son procès-verbal numéroté ; ses résultats ne pourront plus être dépouillés de nouveau.', bouton: 'Valider les résultats' }).then((ok) => ok && $wire.validerSelection())">
                        <i data-lucide="badge-check"></i>Valider ({{ $aValider }})
                    </button>
                @endif
                @if ($aPublier > 0)
                    <button type="button" @class(['btn btn--sm', 'btn-primaire' => $aValider === 0, 'btn-secondaire' => $aValider > 0]) wire:loading.attr="disabled" wire:target="publierSelection"
                            x-on:click="window.confirmer({ titre: @js('Publier les résultats de '.$aPublier.' scrutin(s) ?'), texte: 'Les résultats et les procès-verbaux deviendront visibles de tous. Les inscrits seront prévenus et les lauréates qualifiées pour la phase suivante.', bouton: 'Publier les résultats' }).then((ok) => ok && $wire.publierSelection())">
                        <i data-lucide="megaphone"></i>Publier ({{ $aPublier }})
                    </button>
                @endif
                <button type="button" class="btn btn-tertiaire btn--sm" wire:click="$set('selection', [])"><i data-lucide="x"></i>Vider la sélection</button>
            </div>
        </div>

        <div class="tableau-defilant" wire:loading.class="est-en-chargement">
            <table class="tableau tableau--fiches">
                <thead><tr>
                    <th class="colonne-case"><input type="checkbox" class="case-tableau" aria-label="Cocher tous les scrutins à traiter" @checked($toutCoche) wire:click="basculerTout"></th>
                    <th>Scrutin</th><th>Statut</th><th class="nombre">Votants</th><th class="nombre">Taux</th><th>Lauréate(s)</th>
                </tr></thead>
                <tbody>
                    @forelse ($this->lignes as $ligne)
                        <tr wire:key="scrutin-{{ $ligne['id'] }}">
                            <td class="colonne-case">
                                <input type="checkbox" class="case-tableau" value="{{ $ligne['id'] }}" wire:model.live="selection" aria-label="Cocher {{ $ligne['code'] }}" @disabled(! $ligne['validable'] && ! $ligne['publiable'])>
                            </td>
                            <td><a wire:navigate href="{{ route('scrutins.show', $ligne['id']) }}"><strong>{{ $ligne['code'] }}</strong></a><div class="aide">{{ $ligne['libelle'] }}</div></td>
                            <td>
                                <span class="badge {{ $ligne['badge'] }}">{{ $ligne['statut'] }}</span>
                                @if ($ligne['remarque'])<div class="aide">{{ $ligne['remarque'] }}</div>@endif
                            </td>
                            <td class="nombre">{{ $ligne['votants'] }} / {{ $ligne['inscrits'] }}</td>
                            <td class="nombre">{{ number_format($ligne['taux'], 1, ',', ' ') }} %</td>
                            <td>{{ $ligne['laureates'] !== '' ? $ligne['laureates'] : 'Aucune' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="6"><div class="etat-vide"><i data-lucide="trophy"></i><p>{{ $filtre === '' ? 'Aucun scrutin dépouillé dans cette phase.' : 'Aucun scrutin dans ce cas.' }}</p></div></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>
</div>
