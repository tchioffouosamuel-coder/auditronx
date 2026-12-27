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
     * Les notes APC (modules) sont sur /100 ; les notes classiques (matières)
     * sur /20. On ramène tout sur /20 pour comparer et classer les élèves d'un
     * système à l'autre : la note APC est multipliée par ce facteur.
     */
    public const APC_VERS_20 = 20 / 100;

    /**
     * @param  array<int, int>|null  $classeIds
     * @return array<int, float>  inscription_id => moyenne sur /20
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
            // Note APC /100 ramenée sur /20.
            ->each(fn ($r) => $ajoute((int) $r->inscription_id, (float) $r->note * self::APC_VERS_20, max(0.5, (float) ($r->poids ?: 1))));

        DB::table('notes_disciplines as nd')
            ->join('classe_discipline as cd', 'cd.id', '=', 'nd.classe_discipline_id')
            ->join('inscriptions as i', 'i.id', '=', 'nd.inscription_id')
            ->where('nd.trimestre', $trimestre)
            ->where('i.annee_scolaire', $annee)
            ->when($classeIds !== null, fn ($q) => $q->whereIn('cd.classe_id', $classeIds))
            ->groupBy('i.id', 'cd.id', 'cd.coefficient')
            ->selectRaw('i.id as inscription_id, cd.coefficient as poids, avg(nd.note) as note')
            ->get()
            // Note classique déjà sur /20.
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
            // Closure par référence (pas une fonction fléchée : `fn` capture
            // `$moyennes` par valeur, les écritures seraient perdues).
            ->each(function ($r) use (&$moyennes) {
                $moyennes[(int) $r->inscription_id] = (float) $r->note * self::APC_VERS_20;
            });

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
            ->each(function ($r) use (&$moyennes) {
                $moyennes[(int) $r->inscription_id] = (float) $r->note;
            });

        return $moyennes;
    }
}
