{{--
    Tableau(x) d'honneur (§bulletins APC) — inspiré de smapp. Une classe par
    page : les élèves classés sont regroupés par distinction (Félicitations,
    Encouragements, Tableau d'honneur) selon le barème, triés par rang. Sert
    aussi bien au document d'une classe qu'au lot de toutes les classes.
--}}
<!DOCTYPE html>
<html lang="fr">

<head>
    <meta charset="UTF-8">
    <title>Tableau d'honneur</title>
    <style>
        @page { margin: 10mm; }
        body { font-family: "DejaVu Sans", sans-serif; font-size: 10px; line-height: 1.3; color: #111; }
        .page { position: relative; }
        .saut { page-break-after: always; }
        table { width: 100%; border-collapse: collapse; }
        .grille th, .grille td { border: 0.6px solid #333; padding: 3px 4px; }
        .grille th { background: #e4e8ee; font-size: 9px; }
        .c { text-align: center; }
        .b { font-weight: bold; }
        h1 { font-size: 15px; text-align: center; letter-spacing: 1px; margin: 4px 0 2px; color: #1f3864; }
        h2 { font-size: 11px; margin: 12px 0 4px; color: #1f3864; }
        .sous-titre { text-align: center; font-size: 10px; margin-bottom: 4px; }
        .note { text-align: center; font-size: 8.5px; color: #555; margin-bottom: 4px; }
        .pastille { display: inline-block; background: #fff7e6; border: 0.6px solid #d4af37; border-radius: 3px; padding: 1px 6px; font-size: 9px; color: #7a5c00; }
        .signatures td { border: none; text-align: center; height: 44px; vertical-align: top; padding-top: 10px; }
        .vide { padding: 18px; text-align: center; color: #777; font-style: italic; }
        .filigrane {
            position: absolute; top: 240px; left: 70px; width: 600px; text-align: center;
            font-size: 76px; font-weight: bold; color: #c8102e; opacity: 0.12; transform: rotate(-28deg);
        }
    </style>
</head>

<body>
    @forelse ($pages as $page)
        <div class="page {{ $loop->last ? '' : 'saut' }}">
            @if ($page['filigrane'])
                <div class="filigrane">{{ $page['filigrane'] }}</div>
            @endif

            @include('pdf.partials.entete')
            <h1>{{ $page['titre'] }}</h1>
            <div class="sous-titre">
                Classe : <span class="b">{{ $page['classe']['nom'] ?: $page['classe']['code'] }}</span> —
                {{ $page['periode'] }} — Année Scolaire : {{ $page['annee'] }}
            </div>
            <div class="note">
                Les élèves classés sont distingués selon leur moyenne générale
                @if ($page['heures_nj_max'] !== null)
                    et une conduite d'au plus {{ $page['heures_nj_max'] }} h d'absences non justifiées.
                @else
                    .
                @endif
            </div>

            @forelse ($page['distinctions'] as $groupe)
                <h2>{{ mb_strtoupper($groupe['libelle'], 'UTF-8') }}
                    <span class="pastille">Moyenne ≥ {{ $groupe['seuil'] }} / 100</span>
                </h2>
                <table class="grille">
                    <thead>
                        <tr>
                            <th style="width:8%">Rang</th>
                            <th style="width:16%">Matricule national</th>
                            <th style="width:44%">Nom et prénoms</th>
                            <th style="width:8%">Sexe</th>
                            <th style="width:12%">Moyenne</th>
                            <th style="width:12%">Mention</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($groupe['eleves'] as $e)
                            <tr>
                                <td class="c">{{ $e['rang'] }}</td>
                                <td>{{ $e['matricule'] }}</td>
                                <td>{{ $e['nom_complet'] }}</td>
                                <td class="c">{{ $e['sexe'] }}</td>
                                <td class="c b">{{ $e['moyenne'] }} / 100</td>
                                <td class="c">{{ $e['mention'] }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @empty
                <div class="vide">Aucun élève ne remplit les conditions d'une distinction pour cette période.</div>
            @endforelse

            <table class="signatures" style="margin-top:18px">
                <tr>
                    <td style="width:50%">Le Professeur principal</td>
                    <td style="width:50%">
                        Le Chef d'établissement
                        @if ($page['valide_le'])
                            <br><span style="font-size:7px">Conseil validé le {{ $page['valide_le'] }}</span>
                        @endif
                    </td>
                </tr>
            </table>
        </div>
    @empty
        <div class="vide">Aucune classe avec des bulletins calculés pour cette période.</div>
    @endforelse
</body>

</html>
