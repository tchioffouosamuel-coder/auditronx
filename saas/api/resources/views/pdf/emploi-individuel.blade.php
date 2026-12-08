<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <style>
        @page { margin: 10mm; }
        body { font-family: Arial, sans-serif; font-size: 12px; color: #111; }
        h1 { text-align: center; font-size: 17px; margin: 4px 0; text-transform: uppercase; }
        .sous-titre { text-align: center; font-size: 12px; margin-bottom: 10px; color: #444; }
        table { width: 100%; border-collapse: collapse; }
        .grille th, .grille td {
            border: 1px solid #333; padding: 6px 5px; text-align: center; vertical-align: middle;
        }
        .grille thead th { background: #e4e8ee; font-size: 11px; }
        .grille .creneau { background: #f4f6f9; font-weight: bold; white-space: nowrap; width: 90px; }
        .cours .classe { font-weight: bold; }
        .cours .discipline { font-size: 11px; color: #333; }
        .cours .salle { font-size: 10px; color: #777; }
        .vide { color: #ccc; }
        .note { margin-top: 10px; font-size: 10px; color: #666; }
    </style>
</head>
<body>
    @include('pdf.partials.entete')

    <h1>Emploi du temps</h1>
    <p class="sous-titre">
        {{ $enseignant->nom }}@if ($enseignant->matricule) · {{ $enseignant->matricule }}@endif
    </p>

    @if ($creneaux->isEmpty())
        <p class="sous-titre">Aucun cours n’est programmé pour cet enseignant.</p>
    @else
        <table class="grille">
            <thead>
                <tr>
                    <th class="creneau">Horaire</th>
                    @foreach ($jours as $jour)
                        <th>{{ $jour['nom'] }}</th>
                    @endforeach
                </tr>
            </thead>
            <tbody>
                @foreach ($creneaux as $creneau)
                    <tr>
                        <td class="creneau">{{ $creneau['debut'] }}<br>{{ $creneau['fin'] }}</td>
                        @foreach ($jours as $jour)
                            @php($cours = $grille[$jour['num']][$creneau['debut'].'-'.$creneau['fin']] ?? null)
                            <td class="cours">
                                @if ($cours)
                                    <div class="classe">{{ $cours->classe?->code ?? '—' }}</div>
                                    <div class="discipline">{{ $cours->discipline?->code ?? $cours->discipline?->nom ?? '' }}</div>
                                    @if ($cours->salle)
                                        <div class="salle">{{ $cours->salle }}</div>
                                    @endif
                                @else
                                    <span class="vide">—</span>
                                @endif
                            </td>
                        @endforeach
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif

    <p class="note">Classe · matière{{ ' ' }}dans chaque case. Généré le {{ now()->format('d/m/Y') }}.</p>
</body>
</html>
