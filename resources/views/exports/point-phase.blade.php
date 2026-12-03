{{-- Point sur une phase (ExportController::pointPhase) : participation de la phase, scrutins classés par taux, lauréates
     et points d'attention ; dans la version détaillée, la participation de chaque scrutin par structure. Dompdf ne lit pas les variables CSS : couleurs de la charte recopiées (bleu Trésor, gris). --}}
<x-pdf.document :titre="($parStructure ? 'Point par structure : ' : 'Point sur la phase : ').$point['libelle']" :type="$parStructure ? 'Point par structure' : 'Point sur la phase'" :edite-le="$editeLe" :edite-par="$editePar">
    <style>
        h2 { font-size: 10.5pt; margin: 14px 0 4px; color: #0054A0; text-transform: uppercase; }
        table.chiffres { width: 100%; border-collapse: separate; border-spacing: 6px 0; margin: 6px -6px 4px; }
        table.chiffres td { width: 25%; border: 1px solid #d8dde3; border-radius: 6px; padding: 6px 8px; vertical-align: top; }
        .chiffre__libelle { font-size: 7pt; color: #5b6573; text-transform: uppercase; letter-spacing: 1px; }
        .chiffre__valeur { font-size: 15pt; font-weight: bold; color: #003a70; }
        .mention { font-size: 8pt; color: #5b6573; }
        table.donnees td { font-size: 8pt; }
        table.donnees td.nombre { white-space: nowrap; }
        h3 { font-size: 9pt; margin: 12px 0 3px; color: #003a70; }
        h3 span { font-weight: normal; color: #5b6573; }
        .barre { width: 100%; height: 8px; background: #EFF5F9; border-radius: 4px; }
        .barre__plein { height: 8px; background: #0054A0; border-radius: 4px; }
        td.colonne-barre { width: 24%; }
    </style>

    <h1>{{ $parStructure ? 'Point sur la phase par structure' : 'Point sur la phase' }}</h1>
    <p class="sous-titre">{{ $edition->libelle }} · <strong>{{ $point['libelle'] }}</strong> · @if ($point['debut'])du {{ $point['debut'] }} au {{ $point['fin'] }}@else dates à planifier @endif · statut : <strong>{{ $point['statut'] }}</strong></p>

    <h2>Participation</h2>
    <table class="chiffres">
        <tr>
            <td><div class="chiffre__libelle">Inscrits</div><div class="chiffre__valeur">{{ number_format($point['inscrits'], 0, ',', ' ') }}</div></td>
            <td><div class="chiffre__libelle">Votants</div><div class="chiffre__valeur">{{ number_format($point['votants'], 0, ',', ' ') }}</div></td>
            <td><div class="chiffre__libelle">Taux de participation</div><div class="chiffre__valeur">{{ number_format($point['taux'], 1, ',', ' ') }} %</div></td>
            <td><div class="chiffre__libelle">Scrutins publiés</div><div class="chiffre__valeur">{{ $point['termines'] }} / {{ count($point['scrutins']) }}</div></td>
        </tr>
    </table>

    <h2>Scrutins</h2>
    <x-pdf.scrutins-de-phase :phase="$point" />

    @if ($parStructure)
        <h2>Participation par structure</h2>
        <p class="mention">Pour chaque scrutin, dans l’ordre du tableau ci-dessus, les structures au plus fort taux de participation d’abord.</p>
        @foreach ($point['scrutins'] as $scrutin)
            <h3>{{ $scrutin['code'] }} · {{ $scrutin['libelle'] }} <span>· {{ $scrutin['votants'] }} votant(s) sur {{ $scrutin['inscrits'] }} inscrit(s), {{ number_format($scrutin['taux'], 1, ',', ' ') }} %</span></h3>
            @if ($scrutin['structures'] === [])
                <p class="mention">Aucun inscrit.</p>
            @else
                <table class="donnees">
                    <thead><tr><th>Structure</th><th class="nombre">Inscrits</th><th class="nombre">Votants</th><th class="nombre">Abstentions</th><th class="nombre">Taux</th><th></th></tr></thead>
                    <tbody>
                        @foreach ($scrutin['structures'] as $structure)
                            <tr>
                                <td><strong>{{ $structure['code'] }}</strong> · {{ $structure['libelle'] }}</td>
                                <td class="nombre">{{ $structure['inscrits'] }}</td>
                                <td class="nombre">{{ $structure['votants'] }}</td>
                                <td class="nombre">{{ $structure['inscrits'] - $structure['votants'] }}</td>
                                <td class="nombre">{{ number_format($structure['taux'], 1, ',', ' ') }} %</td>
                                <td class="colonne-barre"><div class="barre"><div class="barre__plein" style="width: {{ $structure['taux'] }}%"></div></div></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @endif
        @endforeach
    @endif
</x-pdf.document>
