<!DOCTYPE html>
<html lang="fr">

<head>
    <meta charset="UTF-8">
    <title>Statistiques pédagogiques</title>
    <style>
        body { font-family: Arial, sans-serif; font-size: 9px; margin: 14px; }
        h1 { text-align: center; font-size: 15px; margin: 0 0 2px; }
        .sous { text-align: center; margin-bottom: 10px; color: #444; font-size: 10px; }
        table { width: 100%; border-collapse: collapse; }
        th, td { border: 1px solid #999; padding: 2px 3px; text-align: center; }
        th { background: #e8f1ed; font-size: 8px; }
        td.g { text-align: left; }
        .grp td { background: #f0f0f0; font-weight: bold; text-align: left; }
    </style>
</head>

<body>
    <h1>Statistiques pédagogiques</h1>
    <div class="sous">
        Trimestre {{ $trimestre }} · {{ $annee }} · couverture {{ $reference }}
    </div>

    <table>
        <thead>
            <tr>
                <th rowspan="2">Classe</th>
                <th rowspan="2">Matière</th>
                <th colspan="3">Évalués</th>
                <th colspan="3">Présentiel</th>
                <th colspan="3">Digitalisé</th>
                <th colspan="3">Heures</th>
                <th colspan="3">TP</th>
                <th rowspan="2">% Assid.</th>
                <th colspan="3">Notes ≥ seuil</th>
            </tr>
            <tr>
                <th>F</th><th>G</th><th>T</th>
                <th>LP</th><th>LF</th><th>%</th>
                <th>LP</th><th>LF</th><th>%</th>
                <th>HP</th><th>HF</th><th>%</th>
                <th>TPP</th><th>TPF</th><th>%</th>
                <th>F</th><th>G</th><th>T</th>
            </tr>
        </thead>
        <tbody>
            @php $classeCourante = null; @endphp
            @foreach ($lignes as $l)
                @if ($l['classe'] !== $classeCourante)
                    <tr class="grp"><td colspan="21">{{ $l['classe'] }}</td></tr>
                    @php $classeCourante = $l['classe']; @endphp
                @endif
                <tr>
                    <td class="g">{{ $l['classe'] }}</td>
                    <td class="g">{{ $l['code'] }} — {{ $l['nom'] }}</td>
                    <td>{{ $l['eleves']['f'] }}</td><td>{{ $l['eleves']['g'] }}</td><td>{{ $l['eleves']['t'] }}</td>
                    <td>{{ $l['presentiel']['prevues'] }}</td><td>{{ $l['presentiel']['faites'] }}</td><td>{{ $l['presentiel']['taux'] ?? '—' }}</td>
                    <td>{{ $l['digitalise']['prevues'] }}</td><td>{{ $l['digitalise']['faites'] }}</td><td>{{ $l['digitalise']['taux'] ?? '—' }}</td>
                    <td>{{ $l['heures']['prevues'] }}</td><td>{{ $l['heures']['faites'] }}</td><td>{{ $l['heures']['taux'] ?? '—' }}</td>
                    <td>{{ $l['tp']['prevues'] }}</td><td>{{ $l['tp']['faites'] }}</td><td>{{ $l['tp']['taux'] ?? '—' }}</td>
                    <td>{{ $l['assiduite']['taux'] ?? '—' }}</td>
                    <td>{{ $l['reussite']['f'] }}</td><td>{{ $l['reussite']['g'] }}</td><td>{{ $l['reussite']['t'] }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
</body>

</html>
