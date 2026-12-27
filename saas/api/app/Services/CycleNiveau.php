<?php

namespace App\Services;

use Illuminate\Support\Str;

/**
 * Cycle d'enseignement (1 ou 2) déduit du niveau d'une classe.
 *
 * Le cycle porté par la spécialité ne convient pas à une classe : une même
 * spécialité (SH, F3…) court de la 1ère année à la Terminale, et la plupart
 * des classes du premier cycle n'ont pas de spécialité.
 */
class CycleNiveau
{
    /** Le cycle, ou null si le niveau est vide ou inconnu (jamais deviné). */
    public static function depuis(?string $niveau): ?int
    {
        $n = Str::of((string) $niveau)->ascii()->lower()->squish()->toString();

        return match (true) {
            // « 1ère année » à « 4ème année » du technique : à tester avant
            // « 1ère », qui seule désigne la Première.
            (bool) preg_match('/^[1-4] ?(ere|iere|er|re|e|eme|nd|nde)? ?annee\b/', $n) => 1,
            (bool) preg_match('/^[3-6] ?(e|eme)\b/', $n) => 1,
            (bool) preg_match('/^(form ?)?[1-5]$/', $n) => 1,
            (bool) preg_match('/^(2 ?(nde|nd|de)|1 ?(ere|iere|re)|tle|seconde|premiere|probatoire|terminale)\b/', $n) => 2,
            // Lower / Upper Sixth, saisis aussi 6 et 7 à la suite des Forms.
            (bool) preg_match('/^((lower|upper) ?six(th)?\b|(form ?)?[67]$)/', $n) => 2,
            default => null,
        };
    }
}
