<?php

namespace App\Services;

use App\Models\Parametre;

/**
 * Barème des sanctions par absences : des **intervalles** d'heures d'absences
 * **non justifiées** qui attribuent une sanction au bloc CONDUITE du bulletin
 * (ex. [8–15 h] → Avertissement, [16–39 h] → Blâme, [40 h et plus] → Conseil de
 * discipline). Chaque palier a un minimum et un maximum (vide = « et plus »).
 *
 * La sanction automatique ne s'applique que si aucune sanction n'a été saisie
 * à la main sur la page des absences (celle-ci prime, voir
 * CalculBulletin::conduite).
 */
class BaremeSanctions
{
    public const CLE_ECHELLE = 'sanctions_absences';

    /**
     * L'échelle, intervalles triés par minimum croissant.
     *
     * @return array<int, array{min: int, max: int|null, libelle: string}>
     */
    public static function echelle(): array
    {
        $brut = json_decode(Parametre::get(self::CLE_ECHELLE, '') ?: '[]', true);

        if (! is_array($brut)) {
            return [];
        }

        $paliers = [];
        foreach ($brut as $palier) {
            // Compat : ancien format { heures } (seuil « à partir de »).
            $min = (int) ($palier['min'] ?? $palier['heures'] ?? 0);
            $max = self::entierOuNull($palier['max'] ?? null);
            $libelle = trim((string) ($palier['libelle'] ?? ''));

            if ($min >= 0 && $libelle !== '' && ($max === null || $max >= $min)) {
                $paliers[] = ['min' => $min, 'max' => $max, 'libelle' => $libelle];
            }
        }

        usort($paliers, fn (array $a, array $b) => $a['min'] <=> $b['min']);

        return $paliers;
    }

    /** La sanction méritée par un nombre d'heures non justifiées, ou null. */
    public static function pour(?int $heuresNonJustifiees): ?string
    {
        // 0 h est éligible : un intervalle peut commencer à 0 (ex. [0–6 h] → RAS).
        if ($heuresNonJustifiees === null || $heuresNonJustifiees < 0) {
            return null;
        }

        foreach (self::echelle() as $palier) {
            if ($heuresNonJustifiees >= $palier['min'] && ($palier['max'] === null || $heuresNonJustifiees <= $palier['max'])) {
                return $palier['libelle'];
            }
        }

        return null;
    }

    /** @return array{echelle: array<int, array{min: int, max: int|null, libelle: string}>} */
    public static function valeurs(): array
    {
        return ['echelle' => self::echelle()];
    }

    /**
     * Remplace l'échelle. Les paliers vides ou incohérents (max < min) sont
     * ignorés ; le reste est trié par minimum croissant.
     *
     * @param  array<int, array{min?: mixed, max?: mixed, libelle?: mixed}>  $echelle
     * @return array{echelle: array<int, array{min: int, max: int|null, libelle: string}>}
     */
    public static function definir(array $echelle): array
    {
        $paliers = [];
        foreach ($echelle as $palier) {
            $min = (int) ($palier['min'] ?? 0);
            $max = self::entierOuNull($palier['max'] ?? null);
            $libelle = trim((string) ($palier['libelle'] ?? ''));

            if ($min >= 0 && $libelle !== '' && ($max === null || $max >= $min)) {
                $paliers[] = ['min' => $min, 'max' => $max, 'libelle' => $libelle];
            }
        }

        usort($paliers, fn (array $a, array $b) => $a['min'] <=> $b['min']);

        Parametre::set(self::CLE_ECHELLE, (string) json_encode($paliers));

        return ['echelle' => $paliers];
    }

    private static function entierOuNull(mixed $valeur): ?int
    {
        return ($valeur === null || $valeur === '') ? null : max(0, (int) $valeur);
    }
}
