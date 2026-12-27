<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

/**
 * Moyennes des élèves pour une période, par inscription. Partagé par les
 * statistiques de résultats et le palmarès.
 *
 * - **générales** : moyenne de l'élève toutes matières, pondérée (crédit pour
 *   les modules APC, coefficient pour les matières classiques).
 * - **parDiscipline** : moyenne de l'élève dans une seule matière.
 *
 * Un élève relève d'un seul système : les deux sources ne se recoupent pas.
 */
class MoyennesEleves
{
    /**
     * @param  array<int, int>|null  $classeIds
     * @return array<int, float>  inscription_id => moyenne
     */
    public static function generales(string $annee, int $trimestre, ?array $classeIds): array
    {
        $cumul = [];
        $ajoute = function (int $inscription, float $note, float $poids) use (&$cumul) {
            $cumul[$inscription] ??= [0.0, 0.0];
            $cumul[$inscription][0] += $note * $poids;
            $cumul[$inscription][1] += $poids;
        };

        DB::table('notes_modules as nm')
            ->join('classe_module as cm', 'cm.id', '=', 'nm.classe_module_id')
            ->join('inscriptions as i', 'i.id', '=', 'nm.inscription_id')
            ->where('nm.trimestre', $trimestre)
            ->whereNotNull('nm.note_finale')
            ->where('i.annee_scolaire', $annee)
            ->when($classeIds !== null, fn ($q) => $q->whereIn('cm.classe_id', $classeIds))
            ->groupBy('i.id', 'cm.id', 'cm.credit')
            ->selectRaw('i.id as inscription_id, cm.credit as poids, avg(nm.note_finale) as note')
            ->get()
            ->each(fn ($r) => $ajoute((int) $r->inscription_id, (float) $r->note, max(0.5, (float) ($r->poids ?: 1))));

        DB::table('notes_disciplines as nd')
            ->join('classe_discipline as cd', 'cd.id', '=', 'nd.classe_discipline_id')
            ->join('inscriptions as i', 'i.id', '=', 'nd.inscription_id')
            ->where('nd.trimestre', $trimestre)
            ->where('i.annee_scolaire', $annee)
            ->when($classeIds !== null, fn ($q) => $q->whereIn('cd.classe_id', $classeIds))
            ->groupBy('i.id', 'cd.id', 'cd.coefficient')
            ->selectRaw('i.id as inscription_id, cd.coefficient as poids, avg(nd.note) as note')
            ->get()
            ->each(fn ($r) => $ajoute((int) $r->inscription_id, (float) $r->note, max(0.5, (float) ($r->poids ?: 1))));

        $moyennes = [];
        foreach ($cumul as $inscription => [$somme, $poids]) {
            if ($poids > 0) {
                $moyennes[$inscription] = $somme / $poids;
            }
        }

        return $moyennes;
    }

    /**
     * Moyenne de chaque élève dans une matière donnée.
     *
     * @param  array<int, int>|null  $classeIds
     * @return array<int, float>  inscription_id => moyenne
     */
    public static function parDiscipline(string $annee, int $trimestre, int $disciplineId, ?array $classeIds): array
    {
        $moyennes = [];

        DB::table('notes_modules as nm')
            ->join('classe_module as cm', 'cm.id', '=', 'nm.classe_module_id')
            ->join('modules as m', 'm.id', '=', 'cm.module_id')
            ->join('inscriptions as i', 'i.id', '=', 'nm.inscription_id')
            ->where('m.discipline_id', $disciplineId)
            ->where('nm.trimestre', $trimestre)
            ->whereNotNull('nm.note_finale')
            ->where('i.annee_scolaire', $annee)
            ->when($classeIds !== null, fn ($q) => $q->whereIn('cm.classe_id', $classeIds))
            ->groupBy('i.id')
            ->selectRaw('i.id as inscription_id, avg(nm.note_finale) as note')
            ->get()
            ->each(fn ($r) => $moyennes[(int) $r->inscription_id] = (float) $r->note);

        DB::table('notes_disciplines as nd')
            ->join('classe_discipline as cd', 'cd.id', '=', 'nd.classe_discipline_id')
            ->join('inscriptions as i', 'i.id', '=', 'nd.inscription_id')
            ->where('cd.discipline_id', $disciplineId)
            ->where('nd.trimestre', $trimestre)
            ->where('i.annee_scolaire', $annee)
            ->when($classeIds !== null, fn ($q) => $q->whereIn('cd.classe_id', $classeIds))
            ->groupBy('i.id')
            ->selectRaw('i.id as inscription_id, avg(nd.note) as note')
            ->get()
            ->each(fn ($r) => $moyennes[(int) $r->inscription_id] = (float) $r->note);

        return $moyennes;
    }
}
