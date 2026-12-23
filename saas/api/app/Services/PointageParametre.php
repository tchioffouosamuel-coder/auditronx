<?php

namespace App\Services;

use App\Models\Parametre;

/**
 * Réglage « pointage requis » (§assiduité) : décide si un enseignant doit avoir
 * pointé sa présence du jour avant de pouvoir accéder à l'appel des élèves, au
 * cahier de texte et à la déclaration des leçons.
 *
 * - **requis** (défaut) : comportement historique — pas de pointage, pas d'accès.
 * - **facultatif** : l'enseignant accède à l'appel et au cahier de texte même
 *   sans avoir pointé (établissements sans bornes, ou qui dissocient présence et
 *   saisie pédagogique).
 */
class PointageParametre
{
    /** Paramètre (table `parametres`) où l'établissement range ce choix. */
    public const CLE_POINTAGE_REQUIS = 'pointage_requis';

    /** Le pointage est-il requis pour accéder à l'appel / au cahier de texte ? */
    public static function requis(): bool
    {
        return Parametre::get(self::CLE_POINTAGE_REQUIS, '1') === '1';
    }

    /** Enregistre le choix et renvoie la nouvelle valeur. */
    public static function definir(bool $requis): bool
    {
        Parametre::set(self::CLE_POINTAGE_REQUIS, $requis ? '1' : '0');

        return $requis;
    }

    /** @return array{pointage_requis: bool} */
    public static function valeurs(): array
    {
        return ['pointage_requis' => self::requis()];
    }
}
