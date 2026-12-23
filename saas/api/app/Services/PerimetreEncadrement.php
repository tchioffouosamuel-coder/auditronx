<?php

namespace App\Services;

use App\Models\Accreditation;
use App\Models\Classe;
use App\Models\EmploiDuTemps;
use App\Models\User;

/**
 * Périmètre d'encadrement d'une accréditation, recentré sur la **Spécialité**
 * (voir la mémoire projet `refonte-specialites-roles`).
 *
 * Deux portées structurées, non exclusives, portées par l'accréditation :
 * - **spécialités** (rôle pédagogique : animateur / censeur) → les classes de
 *   ces spécialités, et par ricochet leurs cours, matières et enseignants ;
 * - **classes** (rôle disciplinaire : surveillant général) → une sélection
 *   libre de classes dont on suit la discipline (absences, sanctions).
 *
 * Mode **dual** le temps de la transition : si l'accréditation ne porte aucune
 * portée structurée, on retombe sur l'ancien périmètre texte (`groupe` comparé
 * à `section`/`departement`, géré dans les traits). La phase 3 retirera le
 * texte une fois toutes les accréditations re-rattachées.
 */
class PerimetreEncadrement
{
    /** L'accréditation décrit-elle sa portée par spécialités/classes (vs. texte) ? */
    public static function aPorteeStructuree(?Accreditation $accreditation): bool
    {
        if (! $accreditation) {
            return false;
        }

        return $accreditation->specialites()->exists() || $accreditation->classes()->exists();
    }

    /**
     * Ids des classes dans le périmètre de $user : classes des spécialités
     * suivies + classes directement confiées. `null` = accès total (toutes).
     *
     * @return array<int, int>|null
     */
    public static function classeIds(?User $user): ?array
    {
        $accreditation = $user?->accreditation;

        if (! $accreditation || $accreditation->estAccesTotal()) {
            return null;
        }

        $parSpecialite = Classe::query()
            ->whereIn('specialite_id', $accreditation->specialites()->select('specialites.id'))
            ->pluck('id');

        $directes = $accreditation->classes()->pluck('classes.id');

        return $parSpecialite->merge($directes)->unique()->values()->all();
    }

    /**
     * Ids des spécialités suivies par $user. `null` = accès total.
     *
     * @return array<int, int>|null
     */
    public static function specialiteIds(?User $user): ?array
    {
        $accreditation = $user?->accreditation;

        if (! $accreditation || $accreditation->estAccesTotal()) {
            return null;
        }

        return $accreditation->specialites()->pluck('specialites.id')->all();
    }

    /**
     * Ids des enseignants dans le périmètre de $user : ceux dont la spécialité
     * de base est suivie, plus ceux qui enseignent dans une classe accessible.
     * `null` = accès total.
     *
     * @return array<int, int>|null
     */
    public static function enseignantIds(?User $user): ?array
    {
        $specialiteIds = self::specialiteIds($user);
        $classeIds = self::classeIds($user);

        if ($specialiteIds === null && $classeIds === null) {
            return null;
        }

        $parSpecialite = \App\Models\Enseignant::query()
            ->whereIn('specialite_id', $specialiteIds ?? [])
            ->pluck('id');

        $parCours = EmploiDuTemps::query()
            ->whereIn('classe_id', $classeIds ?? [])
            ->distinct()
            ->pluck('enseignant_id');

        return $parSpecialite->merge($parCours)->filter()->unique()->values()->all();
    }
}
