<?php

namespace App\Services;

use App\Models\Parametre;

/**
 * Barème du tableau d'honneur (inspiré de smapp) : à partir de la moyenne d'un
 * élève, une distinction — Tableau d'honneur, Encouragements ou Félicitations —
 * est attribuée, la plus haute atteinte l'emportant.
 *
 * Deux garde-fous repris de smapp : seuls les élèves **classés** (avec une
 * moyenne) sont éligibles, et un plafond d'heures d'absences non justifiées
 * peut exclure un élève (condition de conduite). Les seuils sont réglables en
 * Configuration ; par défaut : Tableau d'honneur à partir de 75, Encouragements
 * à partir de 80, Félicitations à partir de 85 (sur /100). La distinction la
 * plus haute atteinte l'emporte : 75–80 Tableau d'honneur, 80–85 Encouragements,
 * 85–100 Félicitations.
 */
class BaremeDistinctions
{
    public const CLE = 'distinctions';

    /** Clés, de la plus haute distinction à la plus basse. */
    public const NIVEAUX = ['felicitations', 'encouragements', 'tableau_honneur'];

    public const LIBELLES = [
        'felicitations' => 'Félicitations',
        'encouragements' => 'Encouragements',
        'tableau_honneur' => "Tableau d'honneur",
    ];

    public const DEFAUTS = [
        'tableau_honneur' => 75.0,
        'encouragements' => 80.0,
        'felicitations' => 85.0,
    ];

    /**
     * @return array{tableau_honneur: float, encouragements: float, felicitations: float, heures_nj_max: int|null}
     */
    public static function valeurs(): array
    {
        $brut = json_decode(Parametre::get(self::CLE, '') ?: '{}', true);
        if (! is_array($brut)) {
            $brut = [];
        }

        $seuil = fn (string $cle) => isset($brut[$cle]) && is_numeric($brut[$cle])
            ? (float) $brut[$cle]
            : self::DEFAUTS[$cle];

        $max = $brut['heures_nj_max'] ?? null;

        return [
            'tableau_honneur' => $seuil('tableau_honneur'),
            'encouragements' => $seuil('encouragements'),
            'felicitations' => $seuil('felicitations'),
            'heures_nj_max' => ($max === null || $max === '') ? null : max(0, (int) $max),
        ];
    }

    /**
     * La distinction méritée (clé) ou null. La plus haute atteinte l'emporte ;
     * un plafond d'heures non justifiées, s'il est fixé, exclut d'office.
     */
    public static function distinction(?float $moyenne, ?int $heuresNonJustifiees): ?string
    {
        if ($moyenne === null) {
            return null;
        }

        $v = self::valeurs();

        if ($v['heures_nj_max'] !== null && (int) ($heuresNonJustifiees ?? 0) > $v['heures_nj_max']) {
            return null;
        }

        return match (true) {
            $moyenne >= $v['felicitations'] => 'felicitations',
            $moyenne >= $v['encouragements'] => 'encouragements',
            $moyenne >= $v['tableau_honneur'] => 'tableau_honneur',
            default => null,
        };
    }

    public static function libelle(string $cle): string
    {
        return self::LIBELLES[$cle] ?? $cle;
    }

    /**
     * @return array{tableau_honneur: float, encouragements: float, felicitations: float, heures_nj_max: int|null}
     */
    public static function definir(array $valeurs): array
    {
        $seuils = [];
        foreach (self::DEFAUTS as $cle => $defaut) {
            $seuils[$cle] = isset($valeurs[$cle]) && is_numeric($valeurs[$cle])
                ? max(0.0, min((float) BaremeApc::NOTE_MAXIMALE, (float) $valeurs[$cle]))
                : $defaut;
        }

        $max = $valeurs['heures_nj_max'] ?? null;
        $seuils['heures_nj_max'] = ($max === null || $max === '') ? null : max(0, (int) $max);

        Parametre::set(self::CLE, (string) json_encode($seuils));

        return self::valeurs();
    }
}
