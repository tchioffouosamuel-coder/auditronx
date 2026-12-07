<?php

namespace App\Services;

use App\Models\Parametre;

/**
 * Trimestres ouverts à la saisie des notes, par année scolaire.
 *
 * Un enseignant ne saisit que dans un trimestre ouvert ; la Direction ouvre et
 * ferme depuis Configuration. Le réglage vaut pour tout l'établissement (et non
 * par classe) : c'est le calendrier scolaire, commun à tous.
 *
 * Par défaut — année sans réglage — **seul le premier trimestre est ouvert**.
 * Les suivants s'ouvrent explicitement le moment venu, ce qui évite qu'une
 * note du T2 soit saisie avant même la fin du T1.
 */
class TrimestresOuverts
{
    private const CLE = 'apc.trimestres_ouverts';

    /**
     * Les numéros de trimestres ouverts pour une année.
     *
     * @return array<int, int>
     */
    public static function ouverts(string $annee): array
    {
        $map = self::carte();

        if (isset($map[$annee]) && is_array($map[$annee])) {
            return self::nettoyer($map[$annee]);
        }

        return [1];
    }

    public static function estOuvert(string $annee, int $trimestre): bool
    {
        return in_array($trimestre, self::ouverts($annee), true);
    }

    /**
     * Fixe la liste des trimestres ouverts d'une année et la renvoie nettoyée
     * (numéros dans la plage, dédoublonnés, triés).
     *
     * @param  array<int, int|string>  $ouverts
     * @return array<int, int>
     */
    public static function definir(string $annee, array $ouverts): array
    {
        $propres = self::nettoyer($ouverts);

        $map = self::carte();
        $map[$annee] = $propres;
        Parametre::set(self::CLE, (string) json_encode($map));

        return $propres;
    }

    /** @return array<string, mixed> */
    private static function carte(): array
    {
        $brut = json_decode(Parametre::get(self::CLE, '') ?: '{}', true);

        return is_array($brut) ? $brut : [];
    }

    /**
     * @param  array<int, int|string>  $trimestres
     * @return array<int, int>
     */
    private static function nettoyer(array $trimestres): array
    {
        $max = BaremeApc::nombreTrimestres();

        $propres = array_values(array_unique(array_filter(
            array_map('intval', $trimestres),
            fn (int $t) => $t >= 1 && $t <= $max,
        )));

        sort($propres);

        return $propres;
    }
}
