{{-- Lauréates d'une phase qualifiées pour la phase suivante (ExportController::qualifiees), regroupées par pôle.
     Dompdf ne lit pas les variables CSS : couleurs de la charte recopiées (bleu Trésor, or, gris). --}}
<x-pdf.document :titre="'Lauréates qualifiées · '.$phase->libelle" type="Lauréates qualifiées" :edite-le="$editeLe" :edite-par="$editePar">
    <style>
        h2 { font-size: 10.5pt; margin: 14px 0 4px; color: #0054A0; text-transform: uppercase; }
        .mention { font-size: 8pt; color: #5b6573; }
        .provisoire { border: 1px solid #F2D27A; border-left: 3px solid #E0A800; border-radius: 6px; background: #FFF9E8; padding: 6px 10px; margin: 6px 0 10px; font-size: 8.5pt; }
        table.donnees td { font-size: 8pt; }
        table.donnees td.nombre { white-space: nowrap; }
        .etiquette { display: inline-block; padding: 1px 6px; border-radius: 8px; font-size: 7pt; font-weight: bold; background: #FDF6E0; color: #7A5A00; border: 1px solid #E0A800; }
        ul { margin: 2px 0 6px 14px; padding: 0; font-size: 8pt; }
    </style>

    <h1>Lauréates qualifiées</h1>
    <p class="sous-titre">{{ $phase->edition->libelle }} · <strong>{{ $phase->libelle }}</strong> · qualifiées pour : <strong>{{ $suivante->libelle }}</strong></p>

    @if ($etat['provisoire'])
        <div class="provisoire"><strong>État provisoire.</strong> {{ count($etat['enAttente']) }} scrutin(s) de la phase n’ont pas encore leurs résultats publiés : leurs lauréates n’y figurent pas.</div>
    @endif

    <p><strong>{{ $etat['total'] }}</strong> lauréate(s) qualifiée(s).</p>

    @forelse ($etat['poles'] as $pole)
        <h2>{{ $pole['libelle'] }} : {{ count($pole['qualifiees']) }} qualifiée(s)</h2>
        <table class="donnees">
            <thead><tr><th class="nombre">N°</th><th>Lauréate</th><th>Matricule</th><th>Zone de vote</th><th class="nombre">Voix</th><th class="nombre">%</th><th></th></tr></thead>
            <tbody>
                @foreach ($pole['qualifiees'] as $qualifiee)
                    <tr>
                        <td class="nombre">{{ $loop->iteration }}</td>
                        <td><strong>{{ $qualifiee['nom'] }}</strong></td>
                        <td>{{ $qualifiee['matricule'] }}</td>
                        <td>{{ $qualifiee['zone'] }}</td>
                        <td class="nombre">{{ $qualifiee['voix'] }}</td>
                        <td class="nombre">{{ number_format($qualifiee['pourcentage'], 1, ',', ' ') }}</td>
                        <td>@if ($qualifiee['exAequo'])<span class="etiquette">Ex æquo</span>@endif</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @empty
        <p class="mention">Aucune lauréate qualifiée pour l’instant.</p>
    @endforelse

    @if ($etat['sansLaureate'] !== [])
        <h2>Scrutins sans lauréate (aucune voix)</h2>
        <ul>
            @foreach ($etat['sansLaureate'] as $zone)
                <li>{{ $zone }}</li>
            @endforeach
        </ul>
    @endif

    @if ($etat['enAttente'] !== [])
        <h2>Scrutins aux résultats non publiés</h2>
        <ul>
            @foreach ($etat['enAttente'] as $scrutin)
                <li>{{ $scrutin['zone'] }} : {{ $scrutin['statut'] }}</li>
            @endforeach
        </ul>
    @endif
</x-pdf.document>
