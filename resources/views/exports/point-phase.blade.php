{{-- Point sur une phase (ExportController::pointPhase) : participation de la phase, scrutins classés par taux, lauréates
     et points d'attention. Dompdf ne lit pas les variables CSS : couleurs de la charte recopiées (bleu Trésor, gris). --}}
<x-pdf.document :titre="'Point sur la phase : '.$point['libelle']" type="Point sur la phase" :edite-le="$editeLe" :edite-par="$editePar">
    <style>
        h2 { font-size: 10.5pt; margin: 14px 0 4px; color: #0054A0; text-transform: uppercase; }
        table.chiffres { width: 100%; border-collapse: separate; border-spacing: 6px 0; margin: 6px -6px 4px; }
        table.chiffres td { width: 25%; border: 1px solid #d8dde3; border-radius: 6px; padding: 6px 8px; vertical-align: top; }
        .chiffre__libelle { font-size: 7pt; color: #5b6573; text-transform: uppercase; letter-spacing: 1px; }
        .chiffre__valeur { font-size: 15pt; font-weight: bold; color: #003a70; }
        .mention { font-size: 8pt; color: #5b6573; }
        table.donnees td { font-size: 8pt; }
        table.donnees td.nombre { white-space: nowrap; }
    </style>

    <h1>Point sur la phase</h1>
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
</x-pdf.document>
