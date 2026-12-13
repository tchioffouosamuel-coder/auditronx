{{--
    Notes non remplies (§bulletins APC) : les modules dont les notes ne sont pas
    encore complètes au trimestre, avec l'enseignant à relancer, sa matière et
    la classe. A4 portrait.
--}}
<!DOCTYPE html>
<html lang="fr">

<head>
    <meta charset="UTF-8">
    <title>Notes non remplies</title>
    <style>
        @page { margin: 10mm; }
        body { font-family: "DejaVu Sans", sans-serif; font-size: 10px; line-height: 1.3; color: #111; }
        table { width: 100%; border-collapse: collapse; }
        .grille th, .grille td { border: 0.6px solid #333; padding: 3px 5px; }
        .grille th { background: #e4e8ee; font-size: 9px; text-align: left; }
        .c { text-align: center; }
        .b { font-weight: bold; }
        h1 { font-size: 14px; text-align: center; margin: 4px 0 2px; color: #1f3864; }
        .sous-titre { text-align: center; font-size: 10px; margin-bottom: 6px; }
        .vide { padding: 18px; text-align: center; color: #166534; font-weight: bold; }
    </style>
</head>

<body>
    @include('pdf.partials.entete')
    <h1>NOTES NON REMPLIES</h1>
    <div class="sous-titre">
        {{ $trimestre }}<sup>e</sup> trimestre — Année Scolaire : {{ $annee }} —
        <span class="b">{{ count($lignes) }}</span> module(s) à compléter
    </div>

    @if (count($lignes) === 0)
        <div class="vide">Toutes les notes sont saisies : rien à relancer. 🎉</div>
    @else
        <table class="grille">
            <thead>
                <tr>
                    <th style="width:5%" class="c">N°</th>
                    <th style="width:30%">Enseignant</th>
                    <th style="width:40%">Matière</th>
                    <th style="width:13%" class="c">Classe</th>
                    <th style="width:12%" class="c">Avancement</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($lignes as $i => $ligne)
                    <tr>
                        <td class="c">{{ $i + 1 }}</td>
                        <td>{{ $ligne['enseignant'] }}</td>
                        <td>{{ $ligne['matiere'] }}</td>
                        <td class="c">{{ $ligne['classe'] }}</td>
                        <td class="c">{{ $ligne['saisies'] }} / {{ $ligne['attendus'] }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif
</body>

</html>
