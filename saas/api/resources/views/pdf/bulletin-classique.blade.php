{{--
    Bulletin de l'ancien système (classique), noté sur 20. Une page par élève.

    Tout est reçu calculé dans $donnees (voir CalculBulletinClassique) : la vue
    ne fait que mettre en forme. L'en-tête de l'établissement est le partiel
    commun à tous les PDF.
--}}
@php
    $note = fn ($v) => $v === null ? \App\Services\BaremeClassique::TIRET : number_format((float) $v, 2, ',', ' ');
    $coef = fn ($v) => rtrim(rtrim(number_format((float) $v, 1, ',', ' '), '0'), ',');
@endphp
<!doctype html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <style>
        * { font-family: DejaVu Sans, sans-serif; }
        body { font-size: 11px; color: #111; margin: 0; }
        .page { page-break-after: always; padding: 4px 2px; }
        .page:last-child { page-break-after: auto; }
        h1 { font-size: 15px; text-align: center; margin: 6px 0 2px; }
        .sous-titre { text-align: center; font-size: 11px; color: #444; margin-bottom: 8px; }
        .identite { width: 100%; border-collapse: collapse; margin-bottom: 8px; font-size: 11px; }
        .identite td { border: 1px solid #999; padding: 3px 6px; }
        .identite .cle { color: #555; width: 18%; }
        table.notes { width: 100%; border-collapse: collapse; }
        table.notes th, table.notes td { border: 1px solid #999; padding: 3px 5px; }
        table.notes th { background: #eef; font-size: 10px; text-transform: uppercase; letter-spacing: .3px; }
        table.notes td.c { text-align: center; }
        table.notes td.l { text-align: left; }
        table.notes tr.insuffisant td.moy { color: #b91c1c; font-weight: bold; }
        .synthese { width: 100%; border-collapse: collapse; margin-top: 8px; font-size: 11px; }
        .synthese td { border: 1px solid #999; padding: 4px 6px; }
        .synthese .cle { color: #555; }
        .synthese .grand { font-size: 14px; font-weight: bold; }
        .pied { margin-top: 10px; font-size: 10px; color: #555; display: flex; justify-content: space-between; }
    </style>
</head>
<body>
@foreach ($donnees['bulletins'] as $bulletin)
    @php($classe = $donnees['classe'])
    <div class="page">
        @include('pdf.partials.entete')

        <h1>Bulletin de notes — {{ $donnees['periode_libelle'] }}</h1>
        <div class="sous-titre">Année scolaire {{ $donnees['annee_scolaire'] }}</div>

        <table class="identite">
            <tr>
                <td class="cle">Élève</td>
                <td><strong>{{ $bulletin['eleve']['nom_complet'] }}</strong></td>
                <td class="cle">Matricule</td>
                <td>{{ $bulletin['eleve']['matricule_national'] ?? '—' }}</td>
            </tr>
            <tr>
                <td class="cle">Classe</td>
                <td>{{ $classe['code'] }}{{ $classe['nom'] ? ' — '.$classe['nom'] : '' }}</td>
                <td class="cle">Effectif</td>
                <td>{{ $bulletin['effectif'] }}</td>
            </tr>
        </table>

        <table class="notes">
            <thead>
                <tr>
                    <th class="l">Matière</th>
                    <th>Coef.</th>
                    <th>Moyenne /20</th>
                    <th>M × Coef</th>
                    <th>Rang</th>
                    <th>Min</th>
                    <th>Max</th>
                    <th class="l">Mention</th>
                    <th class="l">Enseignant</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($bulletin['lignes'] as $ligne)
                    <tr class="{{ $ligne['moyenne'] !== null && $ligne['moyenne'] < $donnees['bareme']['seuil_reussite'] ? 'insuffisant' : '' }}">
                        <td class="l">{{ $ligne['nom'] ?? $ligne['code'] }}</td>
                        <td class="c">{{ $coef($ligne['coefficient']) }}</td>
                        <td class="c moy">{{ $note($ligne['moyenne']) }}</td>
                        <td class="c">{{ $note($ligne['total']) }}</td>
                        <td class="c">{{ $ligne['rang_matiere'] ?? '—' }}</td>
                        <td class="c">{{ $note($ligne['min']) }}</td>
                        <td class="c">{{ $note($ligne['max']) }}</td>
                        <td class="l">{{ $ligne['mention'] ?? '—' }}</td>
                        <td class="l">{{ $ligne['enseignant'] ?? '—' }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>

        <table class="synthese">
            <tr>
                <td class="cle">Total des points</td>
                <td>{{ $note($bulletin['total_points']) }}</td>
                <td class="cle">Total des coefficients</td>
                <td>{{ $bulletin['total_coefficients'] !== null ? $coef($bulletin['total_coefficients']) : '—' }}</td>
            </tr>
            <tr>
                <td class="cle">Moyenne générale</td>
                <td class="grand">{{ $note($bulletin['moyenne_generale']) }} / 20</td>
                <td class="cle">Rang</td>
                <td class="grand">
                    {{ $bulletin['rang'] ?? '—' }}{{ $bulletin['ex_aequo'] ? ' ex æquo' : '' }}
                    @if ($bulletin['rang']) <span style="font-weight:normal;font-size:11px">/ {{ $bulletin['effectif_classe'] }}</span> @endif
                </td>
            </tr>
            <tr>
                <td class="cle">Mention</td>
                <td>{{ $bulletin['mention'] ?? '—' }}</td>
                <td class="cle">Décision</td>
                <td>{{ \App\Services\BaremeClassique::libelleDecision($bulletin['decision_proposee']) ?? '—' }}</td>
            </tr>
            <tr>
                <td class="cle">Moyenne de la classe</td>
                <td>{{ $note($bulletin['moyenne_classe']) }}</td>
                <td class="cle">Plus forte / plus faible</td>
                <td>{{ $note($bulletin['moyenne_max']) }} / {{ $note($bulletin['moyenne_min']) }}</td>
            </tr>
            @if (($bulletin['absences_non_justifiees'] ?? null) !== null || ($bulletin['absences_justifiees'] ?? null) !== null || ($bulletin['sanctions'] ?? null))
                <tr>
                    <td class="cle">Absences (nj / j)</td>
                    <td>{{ $bulletin['absences_non_justifiees'] ?? 0 }} h / {{ $bulletin['absences_justifiees'] ?? 0 }} h</td>
                    <td class="cle">Sanctions</td>
                    <td>{{ $bulletin['sanctions'] ?? '—' }}</td>
                </tr>
            @endif
            @if (!empty($bulletin['observation']))
                <tr>
                    <td class="cle">Observation du conseil</td>
                    <td colspan="3">{{ $bulletin['observation'] }}</td>
                </tr>
            @endif
        </table>

        <div class="pied">
            <span>Document établi le {{ now()->format('d/m/Y') }}.</span>
            <span>Ce qui est imprimé est ce qui est calculé — moyennes pondérées par coefficient.</span>
        </div>
    </div>
@endforeach
</body>
</html>
