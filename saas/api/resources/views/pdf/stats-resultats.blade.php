<!DOCTYPE html>
<html lang="fr">

<head>
    <meta charset="UTF-8">
    <title>Statistiques des résultats</title>
    <style>
        body { font-family: Arial, sans-serif; font-size: 9px; margin: 14px; }
        h1 { text-align: center; font-size: 15px; margin: 0 0 2px; }
        h2 { font-size: 11px; margin: 12px 0 3px; }
        .sous { text-align: center; margin-bottom: 8px; color: #444; }
        table { width: 100%; border-collapse: collapse; margin-bottom: 4px; }
        th, td { border: 1px solid #999; padding: 2px 4px; text-align: center; }
        th { background: #e8f1ed; }
        td.g, th.g { text-align: left; }
        .nd { color: #999; }
    </style>
</head>

@php
    $cell = fn ($v) => $v === null ? '<span class="nd">—</span>' : $v;
    $bloc = function ($nom, $b) use ($cell) {
        return '<tr><td class="g">'.e($nom).'</td>'
            .'<td>'.$b['effectif']['t'].'</td>'
            .'<td>'.$b['evalues']['t'].'</td>'
            .'<td>'.$cell($b['participation']['t']).'</td>'
            .'<td>'.$b['moy_sup']['t'].'</td>'
            .'<td>'.$cell($b['reussite']['t']).'</td>'
            .'<td>'.$cell($b['min']['t']).'</td>'
            .'<td>'.$cell($b['max']['t']).'</td>'
            .'<td>'.$cell($b['moyenne']['t']).'</td></tr>';
    };
    $entete = '<tr><th class="g">Groupe</th><th>Effectif</th><th>Évalués</th><th>Part. %</th><th>Moy ≥ seuil</th><th>Réussite %</th><th>Min /20</th><th>Max /20</th><th>Moy. gén. /20</th></tr>';
@endphp

<body>
    @include('pdf.partials.entete')

    <h1>Statistiques des résultats</h1>
    <div class="sous">Trimestre {{ $trimestre }} · {{ $annee }}</div>

    <h2>Résultats globaux</h2>
    <table>{!! $entete !!}{!! $bloc('Total', $bilan['global']) !!}</table>

    <h2>Par cycle</h2>
    <table>{!! $entete !!}@foreach ($bilan['par_cycle'] as $g){!! $bloc($g['groupe'], $g) !!}@endforeach</table>

    <h2>Par niveau</h2>
    <table>{!! $entete !!}@foreach ($bilan['par_niveau'] as $g){!! $bloc($g['groupe'], $g) !!}@endforeach</table>

    <h2>Par classe</h2>
    <table>{!! $entete !!}@foreach ($bilan['par_classe'] as $g){!! $bloc($g['groupe'], $g) !!}@endforeach</table>

    <h2>Classement des classes</h2>
    <table>
        <tr><th>Rang</th><th class="g">Classe</th><th>Réussite % (T)</th><th>Moy. gén. /20 (T)</th></tr>
        @foreach ($bilan['classement'] as $c)
            <tr><td>{{ $c['rang'] }}</td><td class="g">{{ $c['classe'] }}</td>
                <td>{!! $cell($c['reussite']['t']) !!}</td><td>{!! $cell($c['moyenne']['t']) !!}</td></tr>
        @endforeach
    </table>

    @foreach ($bilan['palmares'] as $p)
        <div style="clear:both;">&nbsp;</div>
        <table style="width:49%; float:left; margin-right:2%;">
            <tr><th colspan="5" class="g">Les 10 meilleurs élèves — {{ $p['label'] }}</th></tr>
            <tr><th>N°</th><th class="g">Élève</th><th>Classe</th><th>Moy. /20</th><th>Moy. /100</th></tr>
            @foreach ($p['meilleurs'] as $i => $e)
                <tr><td>{{ $i + 1 }}</td><td class="g">{{ $e['eleve'] }}</td><td>{{ $e['classe'] }}</td><td>{{ $e['moyenne'] }}</td><td>{{ $e['moyenne_sur_100'] ?? '' }}</td></tr>
            @endforeach
        </table>
        <table style="width:49%; float:left;">
            <tr><th colspan="5" class="g">Les 10 plus faibles élèves — {{ $p['label'] }}</th></tr>
            <tr><th>N°</th><th class="g">Élève</th><th>Classe</th><th>Moy. /20</th><th>Moy. /100</th></tr>
            @foreach ($p['faibles'] as $i => $e)
                <tr><td>{{ $i + 1 }}</td><td class="g">{{ $e['eleve'] }}</td><td>{{ $e['classe'] }}</td><td>{{ $e['moyenne'] }}</td><td>{{ $e['moyenne_sur_100'] ?? '' }}</td></tr>
            @endforeach
        </table>
    @endforeach
</body>

</html>
