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
 * à `section`/`departement`, géré dans les traits). Ce fallback texte restera
 * tant que toutes les accréditations n'auront pas été re-rattachées à une
 * portée structurée (l'entité Département, elle, a déjà été retirée).
 */
class PerimetreEncadrement
{
    /**
     * L'accréditation du principal, ou null. Seul un compte backoffice (User)
     * en porte une : un Enseignant (token mobile) n'a pas de périmètre
     * d'encadrement ici — son accès est tenu par ses propres contrôleurs.
     */
    private static function accreditation(mixed $user): ?Accreditation
    {
        return $user instanceof User ? $user->accreditation : null;
    }

    /** $user a-t-il accès à cette classe (par son périmètre d'encadrement) ? */
    public static function peutAccederClasse(mixed $user, int $classeId): bool
    {
        $ids = self::classeIds($user instanceof User ? $user : null);

        return $ids === null || in_array($classeId, $ids, true);
    }

    /** L'accréditation décrit-elle sa portée par spécialités/classes (vs. texte) ? */
    public static function aPorteeStructuree(?Accreditation $accreditation): bool
    {
        return $accreditation !== null && $accreditation->aPorteeStructuree();
    }

    /**
     * Ids des classes dans le périmètre de $user : classes des spécialités
     * suivies + classes directement confiées. `null` = accès total (toutes).
     *
     * @return array<int, int>|null
     */
    public static function classeIds(mixed $user): ?array
    {
        $accreditation = self::accreditation($user);

        // Pas de portée structurée (accès total, aucune accréditation, ou ancien
        // périmètre texte) = aucune restriction par classe → null.
        if (! $accreditation || $accreditation->estAccesTotal() || ! self::aPorteeStructuree($accreditation)) {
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
    public static function specialiteIds(mixed $user): ?array
    {
        $accreditation = self::accreditation($user);

        if (! $accreditation || $accreditation->estAccesTotal() || ! self::aPorteeStructuree($accreditation)) {
            return null;
        }

        return $accreditation->specialites()->pluck('specialites.id')->all();
    }

    /**
     * Ids des départements (groupes de matières transversales) confiés à $user.
     * `null` = accès total ou non structuré.
     *
     * @return array<int, int>|null
     */
    public static function departementIds(mixed $user): ?array
    {
        $accreditation = self::accreditation($user);

        if (! $accreditation || $accreditation->estAccesTotal() || ! self::aPorteeStructuree($accreditation)) {
            return null;
        }

        return $accreditation->departements()->pluck('departements.id')->all();
    }

    /**
     * Ids des disciplines rattachées aux départements confiés à $user. `null` =
     * accès total ou non structuré.
     *
     * @return array<int, int>|null
     */
    public static function departementDisciplineIds(mixed $user): ?array
    {
        $departementIds = self::departementIds($user);

        if ($departementIds === null) {
            return null;
        }

        return \App\Models\Discipline::query()
            ->whereHas('departements', fn ($q) => $q->whereIn('departements.id', $departementIds))
            ->pluck('id')
            ->all();
    }

    /**
     * Ids des enseignants dans le périmètre de $user : ceux dont la spécialité
     * de base est suivie, plus ceux qui enseignent dans une classe accessible.
     * `null` = accès total.
     *
     * @return array<int, int>|null
     */
    public static function enseignantIds(mixed $user): ?array
    {
        $specialiteIds = self::specialiteIds($user);
        $classeIds = self::classeIds($user);
        $departementDisciplineIds = self::departementDisciplineIds($user);

        if ($specialiteIds === null && $classeIds === null && $departementDisciplineIds === null) {
            return null;
        }

        $parSpecialite = \App\Models\Enseignant::query()
            ->whereIn('specialite_id', $specialiteIds ?? [])
            ->pluck('id');

        $parCours = EmploiDuTemps::query()
            ->whereIn('classe_id', $classeIds ?? [])
            ->distinct()
            ->pluck('enseignant_id');

        // Les enseignants qui assurent une matière d'un département confié : le
        // responsable pédagogique du département suit aussi ses enseignants.
        $parDepartement = EmploiDuTemps::query()
            ->whereIn('discipline_id', $departementDisciplineIds ?? [])
            ->distinct()
            ->pluck('enseignant_id');

        return $parSpecialite->merge($parCours)->merge($parDepartement)->filter()->unique()->values()->all();
    }
}
