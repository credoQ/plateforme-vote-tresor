{{-- Scrutins d'une phase et points d'attention (ex æquo à départager, scrutins sans votant), pour les points PDF de
     la phase et de l'édition (FaireLePointDeLaPhase). Dompdf ne lit pas les variables CSS : couleurs de la charte recopiées. --}}
@props(['phase'])
<style>
    .attention { border: 1px solid #F2D27A; border-left: 3px solid #E0A800; border-radius: 6px; background: #FFF9E8; padding: 6px 10px; margin: 6px 0 10px; }
    .attention__titre { font-size: 8pt; font-weight: bold; text-transform: uppercase; letter-spacing: 1px; color: #1f2a37; margin: 0 0 4px; }
    .attention ul { margin: 2px 0 6px 14px; padding: 0; font-size: 8pt; }
    .attention p { margin: 2px 0; font-size: 8pt; }
</style>
@if ($phase['scrutins'] === [])
    <p class="mention">Aucun scrutin généré.</p>
@else
    <table class="donnees">
        <thead><tr><th>Scrutin</th><th>Statut</th><th class="nombre">Inscrits</th><th class="nombre">Votants</th><th class="nombre">Taux</th><th>Quorum</th><th>Lauréate(s)</th></tr></thead>
        <tbody>
            @foreach ($phase['scrutins'] as $scrutin)
                <tr>
                    <td><strong>{{ $scrutin['code'] }}</strong> · {{ $scrutin['libelle'] }}</td>
                    <td>{{ $scrutin['statut'] }}</td>
                    <td class="nombre">{{ $scrutin['inscrits'] }}</td>
                    <td class="nombre">{{ $scrutin['votants'] }}</td>
                    <td class="nombre">{{ number_format($scrutin['taux'], 1, ',', ' ') }} %</td>
                    <td>@if ($scrutin['quorum'] !== null){{ $scrutin['quorum'] ? 'Atteint' : 'Non atteint' }}@endif</td>
                    <td>@if ($scrutin['aucuneLaureate'])<span class="mention">Aucune : {{ $scrutin['sansVotant'] ? 'aucun votant' : 'aucune voix' }}</span>@endif{{ implode(', ', $scrutin['laureates']) }}@if ($scrutin['aDepartager']) <span class="mention">{{ $scrutin['laureates'] === [] ? '' : '+ ' }}ex æquo à départager</span>@elseif ($scrutin['provisoire'] && ! $scrutin['aucuneLaureate']) <span class="mention">(provisoire)</span>@endif</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    @if ($phase['attention']['visible'])
        <div class="attention">
            <p class="attention__titre">Points d’attention</p>
            @if ($phase['attention']['egalites'] === [] && $phase['attention']['sansVotant'] === [])
                <p>Aucun scrutin à départager ni sans votant.</p>
            @endif
            @if ($phase['attention']['egalites'] !== [])
                <p><strong>Scrutins à départager (ex æquo) : {{ count($phase['attention']['egalites']) }}</strong></p>
                <ul>
                    @foreach ($phase['attention']['egalites'] as $egalite)
                        <li><strong>{{ $egalite['code'] }}</strong> · {{ $egalite['libelle'] }} : {{ implode(', ', $egalite['candidates']) }}, {{ $egalite['voix'] }} voix chacune</li>
                    @endforeach
                </ul>
            @endif
            @if ($phase['attention']['sansVotant'] !== [])
                <p><strong>Scrutins sans aucun votant (0 %), candidates éliminées : {{ count($phase['attention']['sansVotant']) }}</strong></p>
                <ul>
                    @foreach ($phase['attention']['sansVotant'] as $scrutin)
                        <li><strong>{{ $scrutin['code'] }}</strong> · {{ $scrutin['libelle'] }} : {{ $scrutin['inscrits'] }} inscrit(s)</li>
                    @endforeach
                </ul>
            @endif
        </div>
    @endif
@endif
