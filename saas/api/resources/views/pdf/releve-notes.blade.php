{{--
    Relevé de notes trimestriel (§bulletins APC), A4 portrait, une page par
    module.

    Vierge : la liste d'appel et des cases vides, assez hautes pour être
    remplies au stylo. Rempli : les notes saisies, et un pied de statistiques.
    La vue ne calcule rien — voir App\Services\ReleveNotes.
--}}
<!DOCTYPE html>
<html lang="fr">

<head>
    <meta charset="UTF-8">
    <title>{{ $titre }}</title>
    <style>
        @page { margin: 9mm 9mm 11mm; }
        body { font-family: "DejaVu Sans", sans-serif; font-size: 8.4px; color: #111; }
        table { width: 100%; border-collapse: collapse; }
        .grille th, .grille td { border: 0.6px solid #333; padding: 2px 3px; }
        .grille th { background: #e4e8ee; font-size: 7.6px; }
        .grille td { height: {{ $vierge ? '15px' : '12px' }}; }
        .grille .seq { background: #f4f6f9; }
        .grille .trim { background: #fdf3dc; font-weight: bold; }
        .c { text-align: center; }
        .b { font-weight: bold; }
        .rouge { color: #c8102e; }
        h1 { font-size: 13px; text-align: center; margin: 2px 0 4px; text-transform: uppercase; }
        .identite td { border: none; padding: 1px 6px 1px 0; font-size: 8.8px; }
        .bareme { font-size: 7.6px; margin: 4px 0; }
        .resume td { border: none; padding: 1px 8px 1px 0; font-size: 8.4px; }
        .signatures td { border: none; text-align: center; vertical-align: top; height: 48px; font-size: 8.6px; }
        .page { page-break-after: always; }
        .page:last-child { page-break-after: auto; }
    </style>
</head>

<body>
    @foreach ($pages as $page)
        <div class="page">
            @include('pdf.partials.entete')
            <h1>{{ $titre }}</h1>

            <table class="identite">
                <tr>
                    <td>Classe : <span class="b">{{ $classe['nom'] ?: $classe['code'] }}</span></td>
                    <td>Spécialité : <span class="b">{{ $classe['specialite'] ?: '—' }}</span></td>
                    <td>Niveau : <span class="b">{{ $classe['niveau'] ?: '—' }}</span></td>
                    <td>Année scolaire : <span class="b">{{ $annee }}</span></td>
                </tr>
                <tr>
                    <td colspan="2">Module : <span class="b">{{ $page['code'] }} — {{ $page['intitule'] }}</span></td>
                    <td>Crédit : <span class="b">{{ $page['credit'] ?? '—' }}</span></td>
                    <td>Effectif : <span class="b">{{ $effectif }}</span></td>
                </tr>
                <tr>
                    <td colspan="4">Enseignant : <span class="b">{{ $page['enseignant'] ?: '…………………………………………' }}</span></td>
                </tr>
            </table>

            <div class="bareme">
                Chaque séquence : moyenne des UEA sur {{ $bareme['uea'] }} + épreuve intégratrice sur
                {{ $bareme['integratrice'] }} = note sur 100. Note trimestrielle = moyenne des deux séquences.
                Seuil de réussite : {{ $bareme['seuil'] }} / 100.
            </div>

            <table class="grille">
                <thead>
                    <tr>
                        <th rowspan="2" style="width:4%">N°</th>
                        <th rowspan="2" style="width:13%">Matricule</th>
                        <th rowspan="2">Noms et prénoms</th>
                        <th colspan="3" class="seq">Séquence 1</th>
                        <th colspan="3" class="seq">Séquence 2</th>
                        <th rowspan="2" class="trim" style="width:9%">Note trim.<br>/ 100</th>
                    </tr>
                    <tr>
                        <th class="seq" style="width:6.5%">UEA<br>/ {{ $bareme['uea'] }}</th>
                        <th class="seq" style="width:6.5%">Intég.<br>/ {{ $bareme['integratrice'] }}</th>
                        <th class="seq" style="width:6.5%">Note<br>/ 100</th>
                        <th class="seq" style="width:6.5%">UEA<br>/ {{ $bareme['uea'] }}</th>
                        <th class="seq" style="width:6.5%">Intég.<br>/ {{ $bareme['integratrice'] }}</th>
                        <th class="seq" style="width:6.5%">Note<br>/ 100</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($page['eleves'] as $eleve)
                        <tr>
                            <td class="c">{{ $eleve['numero'] }}</td>
                            <td>{{ $eleve['matricule'] }}</td>
                            <td>{{ $eleve['nom'] }}</td>
                            <td class="c">{{ $eleve['seq1_uea'] }}</td>
                            <td class="c">{{ $eleve['seq1_integratrice'] }}</td>
                            <td class="c b">{{ $eleve['seq1_note'] }}</td>
                            <td class="c">{{ $eleve['seq2_uea'] }}</td>
                            <td class="c">{{ $eleve['seq2_integratrice'] }}</td>
                            <td class="c b">{{ $eleve['seq2_note'] }}</td>
                            <td class="c trim {{ $eleve['sous_seuil'] ? 'rouge' : '' }}">{{ $eleve['note_trimestre'] }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="10" class="c">Aucun élève inscrit dans la classe pour cette année.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>

            @if ($page['statistiques'])
                <table class="resume" style="margin-top:5px">
                    <tr>
                        <td>Notes trimestrielles complètes : <span class="b">{{ $page['statistiques']['notes'] }} / {{ $effectif }}</span></td>
                        <td>Moyenne du module : <span class="b">{{ $page['statistiques']['moyenne'] ?: '—' }}</span></td>
                        <td>Compétences validées : <span class="b">{{ $page['statistiques']['validees'] }}</span></td>
                        <td>Plus haute : {{ $page['statistiques']['plus_haute'] ?: '—' }}</td>
                        <td>Plus basse : {{ $page['statistiques']['plus_basse'] ?: '—' }}</td>
                    </tr>
                </table>
            @endif

            <table class="signatures" style="margin-top:10px">
                <tr>
                    <td>L'enseignant<br><span style="font-size:7.4px">(nom, date et signature)</span></td>
                    <td>Le chef de département</td>
                    <td>Le censeur</td>
                </tr>
            </table>
            <div style="font-size:7px;text-align:right">
                {{ $vierge ? 'Relevé vierge' : 'Relevé des notes saisies' }} — édité le {{ $edite_le }}
            </div>
        </div>
    @endforeach
</body>

</html>
