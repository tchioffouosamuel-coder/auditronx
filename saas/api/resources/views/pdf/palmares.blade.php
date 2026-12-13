{{--
    Palmarès de l'établissement (§bulletins APC) — inspiré de smapp.
    Section I : les 10 meilleures moyennes toutes classes confondues.
    Section II : le podium (3 premiers) de chaque classe, deux classes par
    ligne. A4 portrait.
--}}
<!DOCTYPE html>
<html lang="fr">

<head>
    <meta charset="UTF-8">
    <title>{{ $titre }}</title>
    <style>
        @page { margin: 10mm; }
        body { font-family: "DejaVu Sans", sans-serif; font-size: 10px; line-height: 1.3; color: #111; }
        table { width: 100%; border-collapse: collapse; }
        .grille th, .grille td { border: 0.6px solid #333; padding: 3px 4px; }
        .grille th { background: #e4e8ee; font-size: 9px; }
        .nue, .nue td { border: none; }
        .c { text-align: center; }
        .b { font-weight: bold; }
        h1 { font-size: 15px; text-align: center; letter-spacing: 1px; margin: 4px 0 2px; color: #1f3864; }
        h2 { font-size: 11px; margin: 12px 0 5px; color: #1f3864; border-bottom: 0.6px solid #c8a24a; padding-bottom: 2px; }
        h3 { font-size: 10px; margin: 0 0 3px; color: #1f3864; }
        .sous-titre { text-align: center; font-size: 10px; margin-bottom: 6px; }
        .or { background: #fef3c7; color: #92400e; font-weight: bold; }
        .argent { background: #f1f5f9; font-weight: bold; }
        .bronze { background: #fdf4e7; font-weight: bold; }
        .bloc { page-break-inside: avoid; }
        .signatures td { border: none; text-align: center; height: 44px; vertical-align: top; padding-top: 12px; }
    </style>
</head>

<body>
    @include('pdf.partials.entete')
    <h1>{{ $titre }}</h1>
    <div class="sous-titre">{{ $periode }} — Année Scolaire : {{ $annee }}</div>

    <h2>I. Les dix meilleures moyennes de l'établissement</h2>
    <table class="grille">
        <thead>
            <tr>
                <th style="width:8%">Rang</th>
                <th style="width:46%">Nom et prénoms</th>
                <th style="width:20%">Classe</th>
                <th style="width:14%">Moyenne</th>
                <th style="width:12%">Rang classe</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($top as $t)
                <tr>
                    <td class="c {{ $t['position'] === 1 ? 'or' : ($t['position'] === 2 ? 'argent' : ($t['position'] === 3 ? 'bronze' : '')) }}">{{ $t['position'] }}</td>
                    <td>{{ $t['nom_complet'] }}</td>
                    <td class="c">{{ $t['classe'] }}</td>
                    <td class="c b">{{ $t['moyenne'] }} / 100</td>
                    <td class="c">{{ $t['rang_classe'] }}</td>
                </tr>
            @empty
                <tr><td colspan="5" class="c">Aucun élève classé pour cette période.</td></tr>
            @endforelse
        </tbody>
    </table>

    <h2>II. Podium par classe</h2>
    @php($medaille = ['or', 'argent', 'bronze'])
    <table class="nue">
        @foreach (array_chunk($classes, 2) as $paire)
            <tr class="nue">
                @foreach ($paire as $classe)
                    <td class="nue bloc" style="width:50%;vertical-align:top;padding:4px 6px 4px 0">
                        <h3>{{ $classe['code'] }}{{ $classe['nom'] && $classe['nom'] !== $classe['code'] ? ' — '.$classe['nom'] : '' }}</h3>
                        <table class="grille">
                            <thead>
                                <tr><th style="width:16%">Rang</th><th>Nom et prénoms</th><th style="width:24%">Moyenne</th></tr>
                            </thead>
                            <tbody>
                                @foreach ($classe['podium'] as $i => $e)
                                    <tr>
                                        <td class="c {{ $medaille[$i] ?? '' }}">{{ $e['rang'] }}</td>
                                        <td>{{ $e['nom_complet'] }}</td>
                                        <td class="c b">{{ $e['moyenne'] }} / 100</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </td>
                @endforeach
                @if (count($paire) === 1)
                    <td class="nue" style="width:50%"></td>
                @endif
            </tr>
        @endforeach
    </table>

    <table class="signatures" style="margin-top:14px">
        <tr>
            <td>Le Chef d'établissement</td>
        </tr>
    </table>
</body>

</html>
