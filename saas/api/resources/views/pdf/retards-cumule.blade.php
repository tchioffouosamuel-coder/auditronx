<!DOCTYPE html>
<html lang="fr">

<head>
    <meta charset="UTF-8">
    <title>Bilan mensuel d'assiduité et de ponctualité</title>
    <style>
        body {
            font-family: Arial, sans-serif;
            font-size: 12px;
            line-height: 1.3;
            margin: 10px
        }

        h1 {
            text-align: center;
            font-size: 17px;
            margin: 5px 0;
            text-transform: uppercase
        }

        table {
            width: 100%;
            border-collapse: collapse;
            margin: 8px 0
        }

        th,
        td {
            border: 1px solid #000;
            padding: 4px 4px;
            text-align: center
        }

        th {
            background: #e0e0e0;
            font-size: 11px
        }

        td {
            font-size: 11px
        }

        .text-left {
            text-align: left !important
        }

        .bold {
            font-weight: bold
        }

        .footer {
            margin-top: 15px;
            font-size: 9px;
            text-align: center;
            border-top: 1px solid #000;
            padding-top: 5px
        }

        .summary {
            margin: 10px 0;
            padding: 6px;
            border: 1px solid #000;
            font-size: 10px
        }

        .retard-col {
            background: #fff3cd
        }

        .anticip-col {
            background: #cfe2ff
        }

        .absence-col {
            background: #f8d7da
        }

        .total-col {
            background: #d4edda;
            font-weight: bold
        }

        .assiduite-col {
            background: #e2e3e5;
            font-weight: bold
        }
    </style>
</head>

<body>
    @include('pdf.partials.entete')
    <h1>Bilan mensuel d'assiduité et de
        ponctualité<br>{{ \Carbon\Carbon::createFromFormat('m', $mois)->locale('fr')->translatedFormat('F') }}
        {{ $annee }}</h1>
    @if (count($data) === 0)
        <div style="text-align:center;padding:20px;border:1px solid #000;margin:20px 0"><strong>Aucune donnée
                disponible</strong><br>Tous les enseignants sont ponctuels ou aucun emploi du temps configuré.</div>
    @else
        <div class="summary"><strong>RÉSUMÉ GLOBAL:</strong> {{ count($data) }} enseignant(s) concerné(s) | Total
            périodes (présence): {{ number_format(array_sum(array_column($data, 'periodes_presence')), 1) }} | Total
            périodes (absence): {{ number_format(array_sum(array_column($data, 'periodes_absence')), 1) }} |
            <strong>TOTAL
                GÉNÉRAL: {{ number_format(array_sum(array_column($data, 'periodes_totales')), 1) }} périodes</strong>
        </div>
        <table>
            <thead>
                <tr>
                    <th rowspan="2" style="width:3%">N°</th>
                    <th rowspan="2" style="width:18%">Nom</th>
                    <th rowspan="2" style="width:9%">Téléphone</th>
                    <th rowspan="2" style="width:8%">Matricule</th>
                    <th rowspan="2" style="width:10%">Spécialité</th>
                    <th colspan="3" class="retard-col">RETARDS</th>
                    <th colspan="2" class="anticip-col">ANTICIPATIONS</th>
                    <th colspan="2" class="absence-col">ABSENCES</th>
                    <th rowspan="2" class="total-col" style="width:7%">TOTAL<br>Périodes</th>
                    <th rowspan="2" class="assiduite-col">Taux<br>d'assiduité</th>
                    <th rowspan="2" class="assiduite-col">Taux<br>ponctualité</th>
                    @if (!empty($classement))
                        <th rowspan="2" class="assiduite-col">Rang</th>
                    @endif
                </tr>
                <tr>
                    <th class="retard-col">Jours</th>
                    <th class="retard-col">Min.</th>
                    <th class="retard-col">Pér.</th>
                    <th class="anticip-col">Jours</th>
                    <th class="anticip-col">Min.</th>
                    <th class="absence-col">Jours</th>
                    <th class="absence-col">Pér.</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($data as $ens)
                    <tr>
                        <td>{{ $loop->iteration }}</td>
                        <td class="text-left bold">{{ strtoupper($ens['nom']) }}</td>
                        <td>{{ $ens['tel'] ?? '-' }}</td>
                        <td>{{ $ens['matricule'] ?? '-' }}</td>
                        <td class="text-left">{{ $ens['specialite'] ?? '-' }}</td>
                        <td class="retard-col">{{ $ens['nb_jours_retard'] }}</td>
                        <td class="retard-col">{{ $ens['total_retard_minutes'] }}</td>
                        <td class="retard-col bold">
                            {{ number_format(max(0, ($ens['total_retard_minutes'] - 10) / 40), 1) }}
                        </td>
                        <td class="anticip-col">{{ $ens['nb_jours_anticipation'] }}</td>
                        <td class="anticip-col">{{ $ens['total_anticipation_minutes'] }}</td>
                        <td class="absence-col">{{ $ens['nb_jours_absence'] }}</td>
                        <td class="absence-col bold">{{ $ens['periodes_absence'] }}</td>
                        <td class="total-col">{{ $ens['periodes_totales'] }}</td>
                        <td class="assiduite-col">{{ number_format($ens['taux_assiduite'], 1) }}%</td>
                        <td class="assiduite-col">{{ number_format($ens['taux_ponctualite'], 1) }}%</td>
                        @if (!empty($classement))
                            <td class="assiduite-col">{{ $loop->iteration }}</td>
                        @endif
                    </tr>
                @endforeach
            </tbody>
            <tfoot>
                <tr style="background:#e0e0e0;font-weight:bold">
                    <td colspan="5" class="text-left">TOTAUX</td>
                    <td class="retard-col">{{ array_sum(array_column($data, 'nb_jours_retard')) }}</td>
                    <td class="retard-col">{{ array_sum(array_column($data, 'total_retard_minutes')) }}</td>
                    <td class="retard-col">
                        {{ number_format(array_sum(array_map(fn($e) => max(0, ($e['total_retard_minutes'] - 10) / 40), $data)), 1) }}
                    </td>
                    <td class="anticip-col">{{ array_sum(array_column($data, 'nb_jours_anticipation')) }}</td>
                    <td class="anticip-col">{{ array_sum(array_column($data, 'total_anticipation_minutes')) }}</td>
                    <td class="absence-col">{{ array_sum(array_column($data, 'nb_jours_absence')) }}</td>
                    <td class="absence-col">{{ number_format(array_sum(array_column($data, 'periodes_absence')), 1) }}
                    </td>
                    <td class="total-col">{{ number_format(array_sum(array_column($data, 'periodes_totales')), 1) }}
                    </td>
                    <td class="assiduite-col"></td>
                    <td class="assiduite-col"></td>
                    @if (!empty($classement))
                        <td class="assiduite-col"></td>
                    @endif
                </tr>
            </tfoot>
        </table>
        <div style="margin-top:8px;font-size:9px"><strong>LÉGENDE:</strong> <span
                style="background:#fff3cd;padding:2px 4px;border:1px solid #000">RETARDS</span> = Arrivée en retard
            &nbsp; <span style="background:#cfe2ff;padding:2px 4px;border:1px solid #000">ANTICIPATIONS</span> = Départ
            anticipé &nbsp; <span style="background:#f8d7da;padding:2px 4px;border:1px solid #000">ABSENCES</span> =
            Absence complète &nbsp; <strong>Pér.</strong> = Périodes de 40 min à rattraper</div>
        <p style="font-size:9px"><strong>NOTE:</strong>
            {{ !empty($classement) ? 'Classement par ordre décroissant du taux de ponctualité (départagé par un coefficient régressif sur les minutes de retard cumulées).' : 'Classement par ordre alphabétique des noms.' }}
            Les jours signalés sont considérés comme valides pour le taux d'assiduité.</p>
    @endif
    @php($ville = app(\App\Services\EnteteEtablissement::class)->ville())
    <div style="margin-top:10px;text-align:right;font-size:10px">Fait à {{ $ville ?: '……………………' }}, le
        {{ \Carbon\Carbon::now()->locale('fr')->translatedFormat('d F Y') }}<br><br><br><br><strong>Le
            Proviseur</strong></div>
    <div class="footer">Document généré le {{ \Carbon\Carbon::now()->format('d/m/Y à H:i') }} | Auditron-X | LTMG
        {{ \Carbon\Carbon::now()->format('Y') }}</div>
</body>

</html>
