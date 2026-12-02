{{-- Point sur une édition (ExportController::pointEdition) : participation de chaque phase et de chaque scrutin, quorum,
     lauréates et femmes modèles. Dompdf ne lit pas les variables CSS : couleurs de la charte recopiées (bleu Trésor, or, gris). --}}
<x-pdf.document :titre="'Point sur l’édition '.$edition->annee" type="Point sur l’édition" :edite-le="$editeLe" :edite-par="$editePar">
    <style>
        h2 { font-size: 10.5pt; margin: 14px 0 4px; color: #0054A0; text-transform: uppercase; }
        table.chiffres { width: 100%; border-collapse: separate; border-spacing: 6px 0; margin: 6px -6px 4px; }
        table.chiffres td { width: 33%; border: 1px solid #d8dde3; border-radius: 6px; padding: 6px 8px; vertical-align: top; }
        .chiffre__libelle { font-size: 7pt; color: #5b6573; text-transform: uppercase; letter-spacing: 1px; }
        .chiffre__valeur { font-size: 15pt; font-weight: bold; color: #003a70; }
        .barre { width: 100%; height: 8px; background: #EFF5F9; border-radius: 4px; }
        .barre__plein { height: 8px; background: #0054A0; border-radius: 4px; }
        td.colonne-barre { width: 16%; }
        .mention { font-size: 8pt; color: #5b6573; }
        table.donnees td { font-size: 8pt; }
        table.donnees td.nombre { white-space: nowrap; }
        .laureate { font-weight: bold; }
    </style>

    <h1>Point sur l’édition {{ $edition->annee }}</h1>
    <p class="sous-titre">{{ $edition->libelle }} · du {{ $edition->date_debut->format('d/m/Y') }} au {{ $edition->date_fin->format('d/m/Y') }} · statut : <strong>{{ $edition->statut->libelle() }}</strong></p>

    <h2>Participation</h2>
    <table class="chiffres">
        <tr>
            <td><div class="chiffre__libelle">Agents inscrits</div><div class="chiffre__valeur">{{ number_format($point['global']['inscrits'], 0, ',', ' ') }}</div></td>
            <td><div class="chiffre__libelle">Agents ayant voté</div><div class="chiffre__valeur">{{ number_format($point['global']['votants'], 0, ',', ' ') }}</div></td>
            <td><div class="chiffre__libelle">Taux de participation</div><div class="chiffre__valeur">{{ number_format($point['global']['taux'], 1, ',', ' ') }} %</div></td>
        </tr>
    </table>
    <p class="mention">Chaque agent est compté une fois, même s’il a voté dans plusieurs phases.</p>

    <h2>Phases</h2>
    <table class="donnees">
        <thead><tr><th>Phase</th><th>Dates</th><th>Statut</th><th class="nombre">Scrutins publiés</th><th class="nombre">Inscrits</th><th class="nombre">Votants</th><th class="nombre">Taux</th><th></th></tr></thead>
        <tbody>
            @foreach ($point['phases'] as $phase)
                <tr>
                    <td><strong>{{ $phase['libelle'] }}</strong></td>
                    <td>@if ($phase['debut']){{ $phase['debut'] }} – {{ $phase['fin'] }}@else À planifier @endif</td>
                    <td>{{ $phase['statut'] }}</td>
                    <td class="nombre">{{ $phase['termines'] }} / {{ count($phase['scrutins']) }}</td>
                    <td class="nombre">{{ number_format($phase['inscrits'], 0, ',', ' ') }}</td>
                    <td class="nombre">{{ number_format($phase['votants'], 0, ',', ' ') }}</td>
                    <td class="nombre">{{ number_format($phase['taux'], 1, ',', ' ') }} %</td>
                    <td class="colonne-barre"><div class="barre"><div class="barre__plein" style="width: {{ $phase['taux'] }}%"></div></div></td>
                </tr>
            @endforeach
        </tbody>
    </table>

    @if ($point['femmesModeles'] !== [])
        <h2>Femmes modèles du Trésor {{ $edition->annee }}</h2>
        <table class="donnees">
            <thead><tr><th>Lauréate</th><th>Scrutin</th></tr></thead>
            <tbody>
                @foreach ($point['femmesModeles'] as $femmeModele)
                    <tr class="laureate"><td>{{ $femmeModele['nom'] }}</td><td>{{ $femmeModele['scrutin'] }}</td></tr>
                @endforeach
            </tbody>
        </table>
    @endif

    @foreach ($point['phases'] as $phase)
        <h2>{{ $phase['libelle'] }} : scrutins</h2>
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
                            <td>{{ implode(', ', $scrutin['laureates']) }}@if ($scrutin['provisoire']) <span class="mention">(provisoire)</span>@endif</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    @endforeach
</x-pdf.document>
