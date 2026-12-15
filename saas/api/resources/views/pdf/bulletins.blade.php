{{--
    Bulletins de compétences (§bulletins APC, lot 6) — un élève par page.

    Les données arrivent mises en forme par ImpressionBulletin::page() : la
    vue n'arrondit, ne compte et ne compare rien. Ce qui s'imprime est ce qui
    a été figé au calcul.

    Police Arial : le document ne contient que des caractères latins (pas de
    « ≥ » ni de cases ☐ ☒ — les choix s'impriment en « [X] / [ ] »), que
    Helvetica, substitut d'Arial dans dompdf, rend sans manque.
--}}
<!DOCTYPE html>
<html lang="fr">

<head>
    <meta charset="UTF-8">
    <title>Bulletins de compétences</title>
    <style>
        @page { margin: 9mm 9mm 8mm 9mm; }
        body { font-family: Arial, "Helvetica", sans-serif; font-size: 10.4px; line-height: 1.12; color: #111; }
        .page { position: relative; }
        .saut { page-break-after: always; }
        table { width: 100%; border-collapse: collapse; }
        .grille th, .grille td { border: 0.6px solid #222; padding: 1.2px 3px; }
        .grille th { font-weight: normal; font-size: 9.4px; text-align: center; vertical-align: top; }
        .grille th.g { text-align: left; }
        .c { text-align: center; }
        .r { text-align: right; }
        .b { font-weight: bold; }
        .i { font-style: italic; }
        .ens { display: block; font-size: 8px; color: #555; font-weight: normal; }
        .bloc td { background: #d9d9d9; font-weight: bold; }
        .total td { background: #d9d9d9; font-weight: bold; }
        .total td.normal { font-weight: normal; }
        .rouge { color: #c00000; }
        /* Modules à remédier : note finale sous le seuil de réussite. La ligne
           est teintée pour que l'élève et le parent repèrent d'un coup d'œil ce
           qu'il reste à reprendre. */
        .remedier td { background: #f4cccc; }
        .decision { margin: 2px 0 4px; }
        .grille td.lbl { background: #efefef; font-weight: bold; }
        h1 { font-size: 15px; text-align: center; color: #1f3864; margin: 2px 0 5px; }
        h2 { font-size: 11.2px; color: #1f3864; margin: 4px 0 2px; }
        .identite td { border: none; padding: 1.4px 0; font-size: 10px; }
        .ligne { font-size: 10px; margin: 1px 0; }
        /* Synthèse en trois colonnes (Résultats · Conduite · Profil), à la
           manière des bulletins smapp : chaque case empile « libellé : valeur ». */
        .synth { margin-top: 2px; }
        .synth th, .synth td { border: 0.6px solid #222; padding: 1.5px 5px; vertical-align: top; font-size: 9.4px; }
        .synth th { background: #d9d9d9; text-align: center; font-weight: bold; }
        .synth td p { margin: 0 0 1px; }
        .synth .k { color: #333; }
        .synth .v { font-weight: bold; }
        .legende td { border: none; padding: 1px 0; font-size: 8.4px; vertical-align: top; }
        .signatures { margin-top: 5px; }
        .signatures td { border: none; text-align: center; font-size: 9.4px; height: 38px; vertical-align: top; }
        .filigrane {
            position: absolute; top: 330px; left: 40px; width: 620px;
            text-align: center; font-size: 64px; font-weight: bold;
            color: #c8102e; opacity: 0.13; transform: rotate(-35deg);
        }
    </style>
</head>

<body>
    @foreach ($pages as $page)
        <div class="page {{ $loop->last ? '' : 'saut' }}">
            @if ($page['filigrane'])
                <div class="filigrane">{{ $page['filigrane'] }}</div>
            @endif

            @include('pdf.partials.entete')
            @include('pdf.partials.bulletin-identite', ['page' => $page])

            @if ($page['annuel'])
                @include('pdf.bulletin-annuel', ['page' => $page])
            @else
                @include('pdf.bulletin-trimestre', ['page' => $page])
            @endif

            @include('pdf.partials.bulletin-synthese', ['page' => $page])
        </div>
    @endforeach
</body>

</html>
