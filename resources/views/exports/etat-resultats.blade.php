{{-- État des résultats d'un scrutin (ExportController::etatResultats) : chiffres du procès-verbal et classement des
     candidates. Dompdf ne lit pas les variables CSS : couleurs de la charte recopiées (bleu Trésor, or, gris, attente). --}}
<x-pdf.document :titre="'Résultats '.$etat['etat'].' '.$scrutin->code" :type="'Résultats '.$etat['etat']" :edite-le="$editeLe" :edite-par="$editePar">
    <style>
        h2 { font-size: 10.5pt; margin: 14px 0 4px; color: #0054A0; text-transform: uppercase; }
        table.chiffres { width: 100%; border-collapse: separate; border-spacing: 6px 0; margin: 6px -6px 4px; }
        table.chiffres td { width: 20%; border: 1px solid #d8dde3; border-radius: 6px; padding: 6px 8px; vertical-align: top; }
        .chiffre__libelle { font-size: 7pt; color: #5b6573; text-transform: uppercase; letter-spacing: 1px; }
        .chiffre__valeur { font-size: 15pt; font-weight: bold; color: #003a70; }
        .chiffre__detail { font-size: 7.5pt; color: #5b6573; }
        .avertissement { margin: 8px 0 4px; padding: 8px 10px; border: 1px solid #F0D49A; border-radius: 6px; background: #FDF6E7; color: #7A4B00; font-size: 8.5pt; }
        .mention { font-size: 8pt; color: #5b6573; }
        tr.laureate td { font-weight: bold; }
        .etiquette { display: inline-block; padding: 1px 7px; border-radius: 8px; font-size: 7.5pt; font-weight: bold; white-space: nowrap; }
        .etiquette--laureate { background: #FDF6E0; color: #7A5A00; border: 1px solid #E0A800; }
        .etiquette--exaequo { background: #FDF6E7; color: #7A4B00; border: 1px solid #F0D49A; }
    </style>

    <h1>Résultats {{ $etat['etat'] }}</h1>
    <p class="sous-titre">{{ $scrutin->phase->edition->libelle }} · {{ $scrutin->phase->libelle }} · <strong>{{ $scrutin->libelle }}</strong> ({{ $scrutin->code }})</p>
    <p>
        {{ $scrutin->poleElectoral?->code->libelle() ?? 'Toute la DGTCP' }}
        @if ($scrutin->date_heure_ouverture)
            · vote du {{ $scrutin->date_heure_ouverture->timezone('Africa/Porto-Novo')->format('d/m/Y à H:i') }} au {{ $scrutin->date_heure_fermeture->timezone('Africa/Porto-Novo')->format('d/m/Y à H:i') }}
        @endif
        @if ($etat['numeroPv'])<br>Procès-verbal n° <strong>{{ $etat['numeroPv'] }}</strong>@endif
    </p>

    @if ($etat['provisoire'])
        <div class="avertissement"><strong>Résultats provisoires.</strong> Issus du dépouillement automatique, ils ne deviennent définitifs qu’après leur validation et leur publication par le comité d’organisation.</div>
    @endif

    <h2>Participation</h2>
    <table class="chiffres">
        <tr>
            <td><div class="chiffre__libelle">Inscrits</div><div class="chiffre__valeur">{{ number_format($etat['chiffres']['inscrits'], 0, ',', ' ') }}</div></td>
            <td><div class="chiffre__libelle">Votants</div><div class="chiffre__valeur">{{ number_format($etat['chiffres']['votants'], 0, ',', ' ') }}</div></td>
            <td><div class="chiffre__libelle">Bulletins blancs</div><div class="chiffre__valeur">{{ number_format($etat['chiffres']['blancs'], 0, ',', ' ') }}</div></td>
            <td><div class="chiffre__libelle">Suffrages exprimés</div><div class="chiffre__valeur">{{ number_format($etat['chiffres']['exprimes'], 0, ',', ' ') }}</div></td>
            <td>
                <div class="chiffre__libelle">Participation</div>
                <div class="chiffre__valeur">{{ number_format($etat['chiffres']['taux'], 2, ',', ' ') }} %</div>
                @if ($etat['quorum'])
                    <div class="chiffre__detail">Quorum {{ number_format($etat['quorum']['seuil'], 0, ',', ' ') }} % : {{ $etat['quorum']['atteint'] ? 'atteint' : 'non atteint' }}</div>
                @endif
            </td>
        </tr>
    </table>

    <h2>Classement des candidates</h2>
    <table class="donnees">
        <thead><tr><th class="nombre">Rang</th><th>Candidate</th><th>Matricule</th><th class="nombre">Voix</th><th class="nombre">%</th><th>Résultat</th></tr></thead>
        <tbody>
            @foreach ($etat['candidates'] as $candidate)
                <tr @class(['laureate' => $candidate['laureate']])>
                    <td class="nombre">{{ $candidate['rang'] }}</td>
                    <td>{{ $candidate['nom'] }}</td>
                    <td>{{ $candidate['matricule'] }}</td>
                    <td class="nombre">{{ $candidate['voix'] }}</td>
                    <td class="nombre">{{ number_format($candidate['pourcentage'], 2, ',', ' ') }}</td>
                    <td>
                        @if ($candidate['laureate'])<span class="etiquette etiquette--laureate">Lauréate</span>@endif
                        @if ($candidate['exAequo'])<span class="etiquette etiquette--exaequo">Ex-æquo</span>@endif
                    </td>
                </tr>
            @endforeach
        </tbody>
    </table>
    @if ($etat['egalite'])
        <p class="mention">Les candidates ex-æquo seront départagées par le comité d’organisation.</p>
    @endif
    @if ($etat['motifDepartage'])
        <p class="mention">Départage par le comité : {{ $etat['motifDepartage'] }}</p>
    @endif

</x-pdf.document>
