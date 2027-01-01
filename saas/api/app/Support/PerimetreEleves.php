<?php

namespace App\Support;

use App\Models\ClasseDiscipline;
use App\Models\ClasseModule;
use App\Models\EmploiDuTemps;
use App\Models\Enseignant;
use App\Models\User;
use App\Services\PerimetreEncadrement;

/**
 * Qui lit quelles fiches élèves et inscriptions.
 *
 * - compte du backoffice : le périmètre de son accréditation ;
 * - enseignant : les classes où il intervient (emploi du temps, module ou
 *   matière attribués) ;
 * - tout autre porteur de jeton (borne, passerelle) : aucune.
 */
class PerimetreEleves
{
    /** @return array<int, int>|null  `null` = toutes les classes */
    public static function classeIds(mixed $principal): ?array
    {
        if ($principal instanceof User) {
            return PerimetreEncadrement::classeIds($principal);
        }

        if (! $principal instanceof Enseignant) {
            return [];
        }

        return collect([EmploiDuTemps::class, ClasseModule::class, ClasseDiscipline::class])
            ->flatMap(fn (string $modele) => $modele::query()
                ->where('enseignant_id', $principal->id)
                ->distinct()
                ->pluck('classe_id'))
            ->filter()
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();
    }
}
