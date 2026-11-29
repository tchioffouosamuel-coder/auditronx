<?php

namespace App\Support;

use App\Models\ClasseModule;
use App\Models\Enseignant;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * Qui voit quelles notes.
 *
 * - un compte du backoffice (User) voit et saisit toutes les notes ;
 * - un enseignant (Enseignant, app mobile ou portail web) ne voit et ne
 *   saisit que les modules qui lui sont **attribués** dans la maquette des
 *   classes (`classe_module.enseignant_id`).
 *
 * La règle est écrite ici une fois : la grille, l'avancement, le classeur et
 * le relevé l'appliquent tous, et un écran qui l'oublierait montrerait à un
 * enseignant les notes d'un collègue.
 */
class PerimetreNotes
{
    /**
     * L'enseignant dont le périmètre s'applique, ou `null` pour un compte qui
     * voit tout.
     */
    public static function enseignant(mixed $principal): ?Enseignant
    {
        return $principal instanceof Enseignant ? $principal : null;
    }

    public static function voitTout(mixed $principal): bool
    {
        return $principal instanceof User;
    }

    public static function autorise(mixed $principal, ClasseModule $ligne): bool
    {
        if (self::voitTout($principal)) {
            return true;
        }

        $enseignant = self::enseignant($principal);

        return $enseignant !== null && (int) $ligne->enseignant_id === (int) $enseignant->id;
    }

    /**
     * Les lignes de maquette que ce principal peut voir.
     *
     * @param  Collection<int, ClasseModule>  $lignes
     * @return Collection<int, ClasseModule>
     */
    public static function filtre(mixed $principal, Collection $lignes): Collection
    {
        if (self::voitTout($principal)) {
            return $lignes;
        }

        return $lignes->filter(fn (ClasseModule $ligne) => self::autorise($principal, $ligne))->values();
    }
}
