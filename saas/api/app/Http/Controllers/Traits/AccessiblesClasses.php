<?php

namespace App\Http\Controllers\Traits;

use App\Models\Classe;
use App\Services\PerimetreEncadrement;
use Illuminate\Database\Eloquent\Builder;

/**
 * Périmètre d'accès aux **classes** (rôle disciplinaire : surveillant général,
 * et plus généralement toute accréditation à portée structurée).
 *
 * Une accréditation à accès total, sans accréditation, ou à l'ancien périmètre
 * texte (non structuré) n'est PAS restreinte par classe — elle les voit toutes
 * (comportement historique préservé). Seules les accréditations qui déclarent
 * des spécialités et/ou des classes sont limitées à leur périmètre.
 */
trait AccessiblesClasses
{
    protected function scopeClassesAccessibles(Builder $query, mixed $user): Builder
    {
        $ids = PerimetreEncadrement::classeIds($user);

        if ($ids !== null) {
            $query->whereIn('id', $ids);
        }

        return $query;
    }

    /** Query des classes dans le périmètre de $user. */
    protected function classesAccessibles(mixed $user): Builder
    {
        return $this->scopeClassesAccessibles(Classe::query(), $user);
    }

    /** Interrompt la requête (403) si la classe est hors du périmètre de $user. */
    protected function assertPeutAccederClasse(mixed $user, int $classeId): void
    {
        abort_unless(
            PerimetreEncadrement::peutAccederClasse($user, $classeId),
            403,
            "Cette classe n'est pas dans votre périmètre.",
        );
    }
}
