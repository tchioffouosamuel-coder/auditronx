<?php

namespace App\Http\Controllers\Traits;

use App\Models\Accreditation;
use App\Models\EmploiDuTemps;
use App\Models\Enseignant;
use App\Models\User;
use App\Services\PerimetreEncadrement;
use App\Services\ReferentielPersonnel;
use Illuminate\Database\Eloquent\Builder;

/**
 * Périmètre d'accès aux enseignants par accréditation (groupe/section, niveau).
 *
 * Une accréditation de groupe '*' donne accès à tous les enseignants (direction/
 * administration). Toute autre valeur de groupe restreint l'accès aux enseignants
 * de la même section (§3 du cahier des charges).
 *
 * Deux restrictions s'ajoutent indépendamment : l'étendue (le groupe) et
 * l'exclusion du personnel administratif (`exclut_administration`), portée par
 * les surveillants généraux — périmètre total sur l'enseignement, aucune
 * visibilité sur les fiches de l'administration.
 */
trait AccessibleEnseignants
{
    /**
     * Applique le périmètre d'accès de $user à une requête Enseignant.
     *
     * Comparaison insensible à la casse (`LOWER`) : `enseignants.section` et
     * `accreditations.groupe` sont saisis à la main depuis des années et
     * portent des variantes de casse pour une même section ("Industrielle"
     * / "industrielle", "STT" / "stt"...) — une égalité stricte ne verrait
     * qu'une partie des enseignants réellement de la section (ex. un censeur
     * industriel ne voyait que la moitié de son effectif).
     *
     * Même restreint, $user voit toujours sa propre fiche enseignant liée
     * (`User::enseignant`, §admin-mobile) : sinon un admin à accès restreint ne
     * verrait jamais ses propres scans personnels (journal, stats, etc.) dès
     * que sa fiche n'a pas la section de son accréditation (cas courant pour
     * le personnel administratif, sans section). Cette exception vaut aussi
     * pour l'exclusion administrative : un surveillant général rattaché à
     * l'administration garde accès à sa propre fiche.
     */
    protected function scopeAccessiblePar(Builder $query, User $user): Builder
    {
        $accreditation = $user->accreditation;

        if (! $accreditation) {
            return $query;
        }

        if (! $accreditation->estAccesTotal()) {
            if (PerimetreEncadrement::aPorteeStructuree($accreditation)) {
                // Portée par spécialités/classes : spécialité de base suivie, ou
                // enseigne dans une classe accessible.
                $ids = PerimetreEncadrement::enseignantIds($user) ?? [];
                $query->where(function (Builder $q) use ($ids, $user) {
                    $q->whereIn('id', $ids);
                    $this->ouSaPropreFiche($q, $user);
                });
            } else {
                // Ancien périmètre texte (section ↔ groupe), le temps de la transition.
                $query->where(function (Builder $q) use ($accreditation, $user) {
                    ReferentielPersonnel::filtrerSection($q, (string) $accreditation->groupe);
                    $this->ouSaPropreFiche($q, $user);
                });
            }
        }

        if ($accreditation->exclutAdministration()) {
            $query->where(function (Builder $q) use ($user) {
                $q->whereRaw("LOWER(TRIM(COALESCE(section, ''))) NOT LIKE ?", [
                    Accreditation::PREFIXE_SECTION_ADMINISTRATIVE . '%',
                ]);

                $this->ouSaPropreFiche($q, $user);
            });
        }

        return $query;
    }

    private function ouSaPropreFiche(Builder $query, User $user): void
    {
        if ($user->enseignant_id) {
            $query->orWhere('id', $user->enseignant_id);
        }
    }

    /** L'utilisateur peut-il agir sur cet enseignant (consultation, procuration, correction) ? */
    protected function peutAccederA(User $user, Enseignant $enseignant): bool
    {
        if ($user->enseignant_id === $enseignant->id) {
            return true;
        }

        $accreditation = $user->accreditation;

        if (! $accreditation) {
            return true;
        }

        if ($accreditation->exclutAdministration()
            && Accreditation::estSectionAdministrative($enseignant->section)) {
            return false;
        }

        if ($accreditation->estAccesTotal()) {
            return true;
        }

        if (PerimetreEncadrement::aPorteeStructuree($accreditation)) {
            $specialiteIds = PerimetreEncadrement::specialiteIds($user) ?? [];
            if ($enseignant->specialite_id && in_array($enseignant->specialite_id, $specialiteIds, true)) {
                return true;
            }
            $classeIds = PerimetreEncadrement::classeIds($user) ?? [];

            return EmploiDuTemps::where('enseignant_id', $enseignant->id)
                ->whereIn('classe_id', $classeIds)
                ->exists();
        }

        return ReferentielPersonnel::estDeLaSection($enseignant, $accreditation->groupe);
    }

    /** Query des enseignants accessibles par $user (base pour listes, exports, etc.). */
    protected function enseignantsAccessibles(User $user): Builder
    {
        return $this->scopeAccessiblePar(Enseignant::query(), $user);
    }
}
