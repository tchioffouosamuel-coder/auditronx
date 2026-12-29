<!DOCTYPE html>
<html lang="fr">

<head>
    <meta charset="UTF-8">
    <title>Palmarès</title>
    <style>
        body { font-family: Arial, sans-serif; font-size: 11px; margin: 20px; }
        h1 { text-align: center; font-size: 16px; margin: 0 0 2px; }
        .sous { text-align: center; margin-bottom: 12px; color: #444; }
        h2 { font-size: 13px; margin: 14px 0 4px; }
        table { width: 100%; border-collapse: collapse; margin-bottom: 8px; }
        th, td { border: 1px solid #999; padding: 3px 6px; }
        th { background: #e8f1ed; }
        td.c { text-align: center; }
    </style>
</head>

<body>
    @include('pdf.partials.entete')

    <h1>Palmarès — {{ $data['critere'] }}</h1>
    <div class="sous">Trimestre {{ $data['trimestre'] }} · {{ $data['annee_scolaire'] }} · Top {{ $data['top'] }}</div>

    @foreach ($data['groupes'] as $groupe)
        <h2>{{ $groupe['titre'] }}</h2>
        <table>
            <tr><th class="c">Rang</th><th>Élève</th><th>Classe</th><th class="c">Sexe</th><th class="c">Moyenne /20</th><th class="c">Moyenne /100</th></tr>
            @forelse ($groupe['eleves'] as $e)
                <tr>
                    <td class="c">{{ $e['rang'] }}</td>
                    <td>{{ $e['eleve'] }}</td>
                    <td>{{ $e['classe'] }}</td>
                    <td class="c">{{ $e['sexe'] }}</td>
                    <td class="c">{{ number_format($e['moyenne'], 2, ',', ' ') }}</td>
                    <td class="c">{{ number_format($e['moyenne_sur_100'] ?? $e['moyenne'] * 5, 2, ',', ' ') }}</td>
                </tr>
            @empty
                <tr><td colspan="6" class="c">Aucun élève évalué.</td></tr>
            @endforelse
        </table>
    @endforeach
</body>

</html>
