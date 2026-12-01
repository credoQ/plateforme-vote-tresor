{{-- Point sur un scrutin (ExportController::point) : participation, quorum, participation par structure et par heure,
     candidates, voix une fois le dépouillement visible, et liste d'émargement en annexe facultative.
     Dompdf ne lit pas les variables CSS : couleurs de la charte recopiées (bleu Trésor, or, gris). --}}
<x-pdf.document :titre="'Point sur le scrutin '.$scrutin->code" type="Point sur le scrutin" :edite-le="$editeLe" :edite-par="$editePar">
    <style>
        h2 { font-size: 10.5pt; margin: 14px 0 4px; color: #0054A0; text-transform: uppercase; }
        table.chiffres { width: 100%; border-collapse: separate; border-spacing: 6px 0; margin: 6px -6px 4px; }
        table.chiffres td { width: 25%; border: 1px solid #d8dde3; border-radius: 6px; padding: 6px 8px; vertical-align: top; }
        .chiffre__libelle { font-size: 7pt; color: #5b6573; text-transform: uppercase; letter-spacing: 1px; }
        .chiffre__valeur { font-size: 15pt; font-weight: bold; color: #003a70; }
        .chiffre__detail { font-size: 7.5pt; color: #5b6573; }
        .barre { width: 100%; height: 8px; background: #EFF5F9; border-radius: 4px; }
        .barre__plein { height: 8px; background: #0054A0; border-radius: 4px; }
        .barre__plein--or { background: #E0A800; }
        td.colonne-barre { width: 24%; }
        .mention { font-size: 8pt; color: #5b6573; }
        .laureate { font-weight: bold; }
        .saut { page-break-before: always; }
    </style>

    <h1>Point sur le scrutin</h1>
    <p class="sous-titre">{{ $scrutin->phase->edition->libelle }} · {{ $scrutin->phase->libelle }} · <strong>{{ $scrutin->libelle }}</strong> ({{ $scrutin->code }})</p>
    <p>
        {{ $scrutin->poleElectoral?->code->libelle() ?? 'Toute la DGTCP' }} · statut : <strong>{{ $scrutin->statut->libelle() }}</strong>
        @if ($scrutin->date_heure_ouverture)
            · vote du {{ $scrutin->date_heure_ouverture->timezone($fuseau)->format('d/m/Y à H:i') }} au {{ $scrutin->date_heure_fermeture->timezone($fuseau)->format('d/m/Y à H:i') }}
        @endif
        @if ($restreint)<br><span class="mention">Données limitées à votre structure.</span>@endif
    </p>

    <h2>Participation</h2>
    <table class="chiffres">
        <tr>
            <td><div class="chiffre__libelle">Inscrits</div><div class="chiffre__valeur">{{ number_format($point['participation']['inscrits'], 0, ',', ' ') }}</div></td>
            <td><div class="chiffre__libelle">Votants</div><div class="chiffre__valeur">{{ number_format($point['participation']['votants'], 0, ',', ' ') }}</div></td>
            <td><div class="chiffre__libelle">N’ont pas voté</div><div class="chiffre__valeur">{{ number_format($point['participation']['abstentions'], 0, ',', ' ') }}</div></td>
            <td>
                <div class="chiffre__libelle">Taux de participation</div>
                <div class="chiffre__valeur">{{ number_format($point['participation']['taux'], 1, ',', ' ') }} %</div>
                @if ($point['quorum'])
                    <div class="chiffre__detail">Quorum {{ number_format($point['quorum']['seuil'], 1, ',', ' ') }} % : {{ $point['quorum']['atteint'] ? 'atteint' : 'non atteint' }}</div>
                @endif
            </td>
        </tr>
    </table>

    @if (count($point['structures']) > 1)
        <h2>Participation par structure</h2>
        <table class="donnees">
            <thead><tr><th>Structure</th><th class="nombre">Inscrits</th><th class="nombre">Votants</th><th class="nombre">Taux</th><th></th></tr></thead>
            <tbody>
                @foreach ($point['structures'] as $structure)
                    <tr>
                        <td><strong>{{ $structure['code'] }}</strong> · {{ $structure['libelle'] }}</td>
                        <td class="nombre">{{ $structure['inscrits'] }}</td>
                        <td class="nombre">{{ $structure['votants'] }}</td>
                        <td class="nombre">{{ number_format($structure['taux'], 1, ',', ' ') }} %</td>
                        <td class="colonne-barre"><div class="barre"><div class="barre__plein" style="width: {{ $structure['taux'] }}%"></div></div></td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif

    @if ($point['heures'] !== [])
        <h2>Votes par heure</h2>
        <table class="donnees">
            <thead><tr><th>Créneau</th><th class="nombre">Votes</th><th class="nombre">Part</th><th></th></tr></thead>
            <tbody>
                @foreach ($point['heures'] as $heure)
                    <tr>
                        <td>{{ $heure['libelle'] }}</td>
                        <td class="nombre">{{ $heure['votes'] }}</td>
                        <td class="nombre">{{ number_format($heure['part'], 1, ',', ' ') }} %</td>
                        <td class="colonne-barre"><div class="barre"><div class="barre__plein" style="width: {{ $heure['part'] }}%"></div></div></td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif

    <h2>Candidates</h2>
    @if ($point['candidates'] === [])
        <p class="mention">Aucune candidate.</p>
    @elseif ($avecVoix)
        @if ($provisoire)<p class="mention">Résultats provisoires, en attente de validation ou de publication.</p>@endif
        <table class="donnees">
            <thead><tr><th class="nombre">Rang</th><th>Candidate</th><th>Structure</th><th class="nombre">Voix</th><th class="nombre">%</th><th></th><th>Résultat</th></tr></thead>
            <tbody>
                @foreach ($point['candidates'] as $candidate)
                    <tr @class(['laureate' => $candidate['laureate']])>
                        <td class="nombre">{{ $candidate['rang'] ?? '' }}</td>
                        <td>{{ $candidate['nom'] }}</td>
                        <td>{{ $candidate['structure'] }}</td>
                        <td class="nombre">{{ $candidate['voix'] ?? '' }}</td>
                        <td class="nombre">{{ $candidate['pourcentage'] === null ? '' : number_format($candidate['pourcentage'], 1, ',', ' ') }}</td>
                        <td class="colonne-barre">@if ($candidate['pourcentage'] !== null)<div class="barre"><div @class(['barre__plein', 'barre__plein--or' => $candidate['laureate']]) style="width: {{ $candidate['pourcentage'] }}%"></div></div>@endif</td>
                        <td>{{ ! $candidate['active'] ? 'Désistée' : ($candidate['laureate'] ? 'Lauréate' : '') }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @else
        <p class="mention">Les voix ne sont connues qu’après le dépouillement.</p>
        <table class="donnees">
            <thead><tr><th>Candidate</th><th>Structure</th><th>Statut</th></tr></thead>
            <tbody>
                @foreach ($point['candidates'] as $candidate)
                    <tr><td>{{ $candidate['nom'] }}</td><td>{{ $candidate['structure'] }}</td><td>{{ $candidate['active'] ? 'Active' : 'Désistée' }}</td></tr>
                @endforeach
            </tbody>
        </table>
    @endif

    @if ($emargement)
        <div class="saut"></div>
        <h1>Liste d’émargement</h1>
        <p class="sous-titre">{{ $scrutin->libelle }} · {{ count($emargement['lignes']) }} inscrit(s)</p>
        <table class="donnees">
            <thead><tr>@foreach ($emargement['entete'] as $colonne)<th>{{ $colonne }}</th>@endforeach</tr></thead>
            <tbody>
                @foreach ($emargement['lignes'] as $ligne)
                    <tr>@foreach ($ligne as $valeur)<td>{{ $valeur }}</td>@endforeach</tr>
                @endforeach
            </tbody>
        </table>
    @endif
</x-pdf.document>
