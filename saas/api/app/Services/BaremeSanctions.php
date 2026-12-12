<?php

namespace App\Services;

use App\Models\Parametre;

/**
 * Barème des sanctions par absences : une échelle paramétrable qui, à partir
 * d'un nombre d'heures d'absences **non justifiées**, attribue une sanction au
 * bloc CONDUITE du bulletin (ex. 8 h → Avertissement, 16 h → Blâme, 40 h →
 * Conseil de discipline).
 *
 * La sanction automatique ne s'applique que si aucune sanction n'a été saisie
 * à la main sur la page des absences (celle-ci prime, voir
 * CalculBulletin::conduite).
 */
class BaremeSanctions
{
    public const CLE_ECHELLE = 'sanctions_absences';

    /**
     * L'échelle, paliers triés du plus exigeant au plus faible : on lit le
     * premier palier dont le seuil est atteint.
     *
     * @return array<int, array{heures: int, libelle: string}>
     */
    public static function echelle(): array
    {
        $brut = json_decode(Parametre::get(self::CLE_ECHELLE, '') ?: '[]', true);

        if (! is_array($brut)) {
            return [];
        }

        $paliers = [];
        foreach ($brut as $palier) {
            $heures = (int) ($palier['heures'] ?? 0);
            $libelle = trim((string) ($palier['libelle'] ?? ''));
            if ($heures > 0 && $libelle !== '') {
                $paliers[] = ['heures' => $heures, 'libelle' => $libelle];
            }
        }

        usort($paliers, fn (array $a, array $b) => $b['heures'] <=> $a['heures']);

        return $paliers;
    }

    /** La sanction méritée par un nombre d'heures non justifiées, ou null. */
    public static function pour(?int $heuresNonJustifiees): ?string
    {
        if ($heuresNonJustifiees === null || $heuresNonJustifiees <= 0) {
            return null;
        }

        foreach (self::echelle() as $palier) {
            if ($heuresNonJustifiees >= $palier['heures']) {
                return $palier['libelle'];
            }
        }

        return null;
    }

    /** @return array{echelle: array<int, array{heures: int, libelle: string}>} */
    public static function valeurs(): array
    {
        return ['echelle' => self::echelle()];
    }

    /**
     * Remplace l'échelle. Les paliers vides sont ignorés ; le reste est trié et
     * stocké du plus haut seuil au plus bas.
     *
     * @param  array<int, array{heures?: mixed, libelle?: mixed}>  $echelle
     * @return array{echelle: array<int, array{heures: int, libelle: string}>}
     */
    public static function definir(array $echelle): array
    {
        $paliers = [];
        foreach ($echelle as $palier) {
            $heures = (int) ($palier['heures'] ?? 0);
            $libelle = trim((string) ($palier['libelle'] ?? ''));
            if ($heures > 0 && $libelle !== '') {
                $paliers[$heures] = ['heures' => $heures, 'libelle' => $libelle];
            }
        }

        krsort($paliers);
        $paliers = array_values($paliers);

        Parametre::set(self::CLE_ECHELLE, (string) json_encode($paliers));

        return ['echelle' => $paliers];
    }
}
