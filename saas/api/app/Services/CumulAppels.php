<?php

namespace App\Services;

use App\Models\AppelEleve;
use Illuminate\Support\Collection;

/**
 * Cumul des heures d'absences issues des appels par séance.
 *
 * Une absence sur un créneau vaut le nombre de **périodes** de ce créneau
 * (pauses déduites, voir GrilleHoraire) — c'est l'unité du décompte scolaire.
 * Le total est réparti en heures justifiées / non justifiées selon le motif
 * figé à l'appel, et regroupé par inscription et par trimestre.
 *
 * C'est la source automatique du bloc CONDUITE du bulletin ; la saisie manuelle
 * par trimestre (AbsenceEleve) reste prioritaire quand elle est renseignée
 * (voir CalculBulletin::conduite).
 */
class CumulAppels
{
    /**
     * Heures d'absences cumulées, par inscription et par trimestre :
     * `[inscription_id => [trimestre => ['nj' => int, 'j' => int]]]`.
     *
     * @param  Collection<int, int>|array<int, int>  $inscriptionIds
     * @param  array<int, int>  $trimestres
     * @return array<int, array<int, array{nj: int, j: int}>>
     */
    public static function heures(Collection|array $inscriptionIds, string $anneeScolaire, array $trimestres): array
    {
        $ids = Collection::wrap($inscriptionIds);

        if ($ids->isEmpty() || $trimestres === []) {
            return [];
        }

        $appels = AppelEleve::query()
            ->with('emploiDuTemps:id,heure_debut,heure_fin')
            ->whereIn('inscription_id', $ids->all())
            ->where('annee_scolaire', $anneeScolaire)
            ->whereIn('trimestre', $trimestres)
            ->whereIn('statut', AppelEleve::STATUTS_ABSENCE)
            ->get();

        $cumul = [];

        foreach ($appels as $appel) {
            $edt = $appel->emploiDuTemps;
            $periodes = GrilleHoraire::periodesEntre($edt?->heure_debut, $edt?->heure_fin);

            $case = &$cumul[$appel->inscription_id][$appel->trimestre];
            $case['nj'] ??= 0;
            $case['j'] ??= 0;
            $case[$appel->justifie ? 'j' : 'nj'] += $periodes;
            unset($case);
        }

        return $cumul;
    }
}
