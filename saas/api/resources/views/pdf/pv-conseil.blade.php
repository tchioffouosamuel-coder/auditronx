{{--
    Procès-verbal du conseil de classe (§bulletins APC, lot 6), A4 paysage.

    Repris du PV officiel : bloc de statistiques (effectifs, participation,
    réussite, heures d'absences), premiers et derniers de la classe,
    récapitulatif des décisions et sanctions, résultats par élève (avec la
    sanction de conduite), compétences par module, et liste des participants.
--}}
<!DOCTYPE html>
<html lang="fr">

<head>
    <meta charset="UTF-8">
    <title>{{ $titre }}</title>
    <style>
        @page { margin: 9mm; }
        body { font-family: "DejaVu Sans", sans-serif; font-size: 11.5px; line-height: 1.25; color: #111; }
        table { width: 100%; border-collapse: collapse; table-layout: fixed; }
        .grille th, .grille td { border: 0.6px solid #333; padding: 2.6px 2.5px; word-wrap: break-word; }
        .grille th { background: #e4e8ee; font-size: 10.4px; }
        .stats th { background: #e4e8ee; text-align: left; width: 12%; }
        .stats td { width: 21.3%; font-weight: bold; }
        .c { text-align: center; }
        .b { font-weight: bold; }
        .nue, .nue td { border: none; }
        h1 { font-size: 15.5px; text-align: center; margin: 2px 0; }
        h2 { font-size: 12px; margin: 7px 0 3px; }
        .sous-titre { text-align: center; font-size: 11.5px; margin-bottom: 6px; }
        .resume td { border: none; padding: 1px 6px 1px 0; font-size: 11px; }
        .signatures td { border: none; text-align: center; height: 40px; vertical-align: top; }
        .filigrane {
            position: fixed; top: 220px; left: 120px; width: 800px; text-align: center;
            font-size: 80px; font-weight: bold; color: #c8102e; opacity: 0.12; transform: rotate(-25deg);
        }
        @if ($word ?? false)
            /* Word : forcer l'orientation paysage (le PV est large). */
            @page Section1 { size: 29.7cm 21cm; margin: 1cm; mso-page-orientation: landscape; }
            div.Section1 { page: Section1; }
        @endif
    </style>
</head>

<body>
    @if ($word ?? false)<div class="Section1">@endif
    @if ($filigrane)
        <div class="filigrane">{{ $filigrane }}</div>
    @endif

    @include('pdf.partials.entete')
    <h1>{{ $titre }}</h1>
    <div class="sous-titre">
        Classe : <span class="b">{{ $classe['nom'] ?: $classe['code'] }}</span> —
        {{ $periode }} — Année Scolaire : {{ $annee }}
    </div>

    {{-- Statistiques de la classe --}}
    <table class="grille stats">
        <tr>
            <th>Effectif (F / G / Total)</th>
            <td>{{ $filles }} / {{ $garcons }} / {{ $effectif }}</td>
            <th>Taux de participation</th>
            <td>{{ $taux_participation }}</td>
            <th>Moyenne la plus forte</th>
            <td>{{ $moyenne_max }}</td>
        </tr>
        <tr>
            <th>Élèves évalués</th>
            <td>{{ $evalues }}</td>
            <th>Moyennes ≥ {{ $seuil_moyenne }} / 100</th>
            <td>{{ $nb_moyennes_sup }} ({{ $pct_moyennes_sup }})</td>
            <th>Moyenne la plus faible</th>
            <td>{{ $moyenne_min }}</td>
        </tr>
        <tr>
            <th>Moyenne générale</th>
            <td>{{ $moyenne_classe }}</td>
            <th>Total heures d'absences</th>
            <td>{{ $total_heures_absences }} h</td>
            <th>Moyenne d'heures d'absences</th>
            <td>{{ $moyenne_heures_absences }} h</td>
        </tr>
    </table>

    {{-- Premiers et derniers de la classe, côte à côte --}}
    <table class="nue">
        <tr class="nue">
            <td class="nue" style="width:49%;padding-right:6px;vertical-align:top">
                <h2>Les premiers de la classe</h2>
                <table class="grille">
                    <thead>
                        <tr><th style="width:12%">Rang</th><th>Nom et prénoms</th><th style="width:12%">Sexe</th><th style="width:16%">Moyenne</th></tr>
                    </thead>
                    <tbody>
                        @forelse ($premiers as $p)
                            <tr><td class="c">{{ $p['rang'] }}</td><td>{{ $p['nom_complet'] }}</td><td class="c">{{ $p['sexe'] }}</td><td class="c b">{{ $p['moyenne'] }}</td></tr>
                        @empty
                            <tr><td colspan="4" class="c">—</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </td>
            <td class="nue" style="width:49%;vertical-align:top">
                <h2>Les derniers de la classe</h2>
                <table class="grille">
                    <thead>
                        <tr><th style="width:12%">Rang</th><th>Nom et prénoms</th><th style="width:12%">Sexe</th><th style="width:16%">Moyenne</th></tr>
                    </thead>
                    <tbody>
                        @forelse ($derniers as $p)
                            <tr><td class="c">{{ $p['rang'] }}</td><td>{{ $p['nom_complet'] }}</td><td class="c">{{ $p['sexe'] }}</td><td class="c b">{{ $p['moyenne'] }}</td></tr>
                        @empty
                            <tr><td colspan="4" class="c">—</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </td>
        </tr>
    </table>

    {{-- Récapitulatif décisions et sanctions --}}
    <table class="resume" style="margin-top:6px">
        <tr>
            <td class="b" style="width:11%">Décisions :</td>
            @foreach ($decisions as $libelle => $nombre)
                <td>{{ $libelle }} : <span class="b">{{ $nombre }}</span></td>
            @endforeach
        </tr>
        @if (count($sanctions))
            <tr>
                <td class="b">Sanctions :</td>
                @foreach ($sanctions as $s)
                    <td>{{ $s['libelle'] }} : <span class="b">{{ $s['nombre'] }}</span></td>
                @endforeach
            </tr>
        @endif
        @if (count($distinctions))
            <tr>
                <td class="b">Distinctions :</td>
                @foreach ($distinctions as $d)
                    <td>{{ $d['libelle'] }} : <span class="b">{{ $d['nombre'] }}</span></td>
                @endforeach
            </tr>
        @endif
    </table>

    <h2>Résultats par élève</h2>
    <table class="grille">
        <thead>
            <tr>
                <th style="width:5%">Rang</th>
                <th style="width:10%">Matricule national</th>
                <th style="width:18%">Nom et prénoms</th>
                <th style="width:4%">Sexe</th>
                <th style="width:7%">Statut</th>
                <th style="width:6%">Moyenne</th>
                <th style="width:5%">Mention</th>
                <th style="width:5%">Crédits</th>
                <th style="width:6%">Comp. non val.</th>
                <th style="width:5%">Abs. NJ (h)</th>
                <th style="width:10%">Sanction</th>
                <th style="width:9%">Décision</th>
                <th style="width:10%">Observation</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($eleves as $e)
                <tr>
                    <td class="c">{{ $e['rang'] }}</td>
                    <td>{{ $e['matricule'] }}</td>
                    <td>{{ $e['nom_complet'] }}</td>
                    <td class="c">{{ $e['sexe'] }}</td>
                    <td class="c">{{ $e['statut'] }}</td>
                    <td class="c b">{{ $e['moyenne'] }}</td>
                    <td class="c">{{ $e['mention'] }}</td>
                    <td class="c">{{ $e['credits'] }}</td>
                    <td class="c">{{ $e['non_validees'] }}</td>
                    <td class="c">{{ $e['absences_non_justifiees'] }}</td>
                    <td>{{ $e['sanction'] }}</td>
                    <td class="b">{{ $e['decision'] ?? '—' }}{{ $e['modifiee'] ? ' *' : '' }}</td>
                    <td>{{ $e['observation'] }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
    <div style="font-size:7px;margin-top:2px">* décision modifiée par le conseil de classe.</div>

    <h2>Compétences validées par module</h2>
    <table class="grille">
        <thead>
            <tr>
                <th style="width:56%">Module</th>
                <th style="width:10%">Élèves notés</th>
                <th style="width:12%">Élèves ayant validé</th>
                <th style="width:10%">Taux</th>
                <th style="width:12%">Moyenne du module</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($modules as $m)
                <tr>
                    <td>{{ $m['intitule'] }}</td>
                    <td class="c">{{ $m['notes'] }}</td>
                    <td class="c">{{ $m['validees'] }}</td>
                    <td class="c b">{{ $m['taux'] }}</td>
                    <td class="c">{{ $m['moyenne'] }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <h2>Liste des participants au conseil de classe</h2>
    <table class="grille">
        <thead>
            <tr><th style="width:5%">N°</th><th style="width:45%">Noms et prénoms</th><th style="width:25%">Fonction</th><th style="width:25%">Signature</th></tr>
        </thead>
        <tbody>
            @for ($i = 1; $i <= 10; $i++)
                <tr><td class="c">{{ $i }}</td><td>&nbsp;</td><td>&nbsp;</td><td>&nbsp;</td></tr>
            @endfor
        </tbody>
    </table>

    <table class="signatures" style="margin-top:10px">
        <tr>
            <td style="width:50%">Le Professeur principal</td>
            <td style="width:50%">
                Le Chef d'établissement, président du conseil
                @if ($valide_le)
                    <br><span style="font-size:7px">Conseil validé le {{ $valide_le }}</span>
                @endif
            </td>
        </tr>
    </table>
    @if ($word ?? false)</div>@endif
</body>

</html>
