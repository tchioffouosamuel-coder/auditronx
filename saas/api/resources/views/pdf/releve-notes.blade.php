{{--
    Relevé de notes annuel (§bulletins APC), A4 paysage, une page par
    module.

    Vierge : la liste d'appel et des cases vides. Rempli : les notes saisies,
    et un pied de statistiques.
    La vue ne calcule rien — voir App\Services\ReleveNotes.
--}}
<!DOCTYPE html>
<html lang="fr">

<head>
    <meta charset="UTF-8">
    <title>{{ $titre }}</title>
    <style>
        @page { margin: 9mm 9mm 11mm; }
        body { font-family: "DejaVu Sans", sans-serif; font-size: 9.4px; line-height: 1.3; color: #111; }
        table { width: 100%; border-collapse: collapse; }
        .grille th, .grille td { border: 0.6px solid #333; padding: 2px 3px; }
        .grille th { background: #e4e8ee; font-size: 8.6px; }
        .grille td { height: 4.8mm; line-height: 3.8mm; padding: 0 2px; }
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
                    <td colspan="2">Module : <span class="b">{{ $sans_module ? '……………………………………………………………' : $page['code'].' — '.$page['intitule'] }}</span></td>
                    <td>Crédit : <span class="b">{{ $sans_module ? '…………' : ($page['credit'] ?? '—') }}</span></td>
                    <td>Effectif : <span class="b">{{ $effectif }}</span></td>
                </tr>
                <tr>
                    <td colspan="4">Enseignant : <span class="b">{{ $page['enseignant'] ?: '…………………………………………' }}</span></td>
                </tr>
            </table>

            <div class="bareme">
                Deux évaluations par trimestre : moyenne des UEA sur {{ $bareme['uea'] }} +
                épreuve intégratrice sur {{ $bareme['integratrice'] }} = note sur 100. Moyenne annuelle =
                moyenne des trimestres complets.
                Seuil de réussite : {{ $bareme['seuil'] }} / 100.
            </div>

            <table class="grille">
                <thead>
                    <tr>
                        <th rowspan="2" style="width:4%">N°</th>
                        <th rowspan="2" style="width:13%">Matricule national</th>
                        <th rowspan="2" style="width:24%">Noms et prénoms</th>
                        @foreach ($trimestres as $trimestre)
                            <th class="seq" colspan="3" style="width:17.5%">Trimestre {{ $trimestre }}</th>
                        @endforeach
                        <th class="trim" rowspan="2" style="width:6.5%">Moyenne annuelle<br>/ 100</th>
                    </tr>
                    <tr>
                        @foreach ($trimestres as $trimestre)
                            <th class="seq">UEA<br>/ {{ $bareme['uea'] }}</th>
                            <th>Intég.<br>/ {{ $bareme['integratrice'] }}</th>
                            <th class="trim">Note<br>/ 100</th>
                        @endforeach
                    </tr>
                </thead>
                <tbody>
                    @forelse ($page['eleves'] as $eleve)
                        <tr>
                            <td class="c">{{ $eleve['numero'] }}</td>
                            <td>{{ $eleve['matricule'] }}</td>
                            <td>{{ $eleve['nom'] }}</td>
                            @foreach ($eleve['evaluations'] as $evaluation)
                                <td class="c seq">{{ $evaluation['uea'] }}</td>
                                <td class="c">{{ $evaluation['integratrice'] }}</td>
                                <td class="c trim {{ $evaluation['sous_seuil'] ? 'rouge' : '' }}">{{ $evaluation['note'] }}</td>
                            @endforeach
                            <td class="c trim {{ $eleve['sous_seuil'] ? 'rouge' : '' }}">{{ $eleve['moyenne_annuelle'] }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="{{ 4 + 3 * count($trimestres) }}" class="c">Aucun élève inscrit dans la classe pour cette année.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>

            @if ($page['statistiques'])
                <table class="resume" style="margin-top:5px">
                    <tr>
                        <td>Moyennes annuelles calculées : <span class="b">{{ $page['statistiques']['notes'] }} / {{ $effectif }}</span></td>
                        <td>Moyenne du module : <span class="b">{{ $page['statistiques']['moyenne'] ?: '—' }}</span></td>
                        <td>Élèves ayant atteint le seuil : <span class="b">{{ $page['statistiques']['validees'] }}</span></td>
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
                {{ $sans_module ? 'Relevé annuel — modèle vierge à compléter' : ($vierge ? 'Relevé annuel vierge' : 'Relevé annuel des notes saisies') }} — édité le {{ $edite_le }}
            </div>
        </div>
    @endforeach
</body>

</html>
