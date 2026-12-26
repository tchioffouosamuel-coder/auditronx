<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AppelEleve;
use App\Models\Classe;
use App\Models\ClasseDiscipline;
use App\Models\Discipline;
use App\Models\LeconRealisee;
use App\Models\Programme;
use App\Services\AnneeScolaire;
use App\Services\BaremeApc;
use App\Services\PerimetreEncadrement;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Statistiques pédagogiques au grain **classe × matière**, pour l'animateur
 * pédagogique de spécialité (et la Direction). Trois indicateurs, scopés au
 * périmètre de l'utilisateur (classes de ses spécialités ; toutes pour l'accès
 * total) :
 *
 * - **Recouvrement** : leçons déclarées faites / leçons planifiées (progression).
 * - **Réussite** : notes ≥ seuil de réussite / notes saisies (APC).
 * - **Assiduité** : absences d'élèves pointées en séance (appel).
 *
 * Chaque ligne porte aussi la structure de sa classe (section, cycle,
 * spécialité) : le front regroupe côté client par la dimension choisie. Toutes
 * les classes du périmètre et toutes leurs matières figurent, même sans donnée
 * (lignes à zéro) — rien n'est masqué.
 */
class PedagogieStatsController extends Controller
{
    /** GET /api/stats/pedagogie?annee=&trimestre= */
    public function index(Request $request)
    {
        $request->validate([
            'annee' => ['nullable', 'string'],
            'trimestre' => ['nullable', 'integer', 'between:1,'.BaremeApc::nombreTrimestres()],
        ]);

        $annee = AnneeScolaire::normalise($request->input('annee')) ?? AnneeScolaire::courante();
        $trimestre = (int) ($request->input('trimestre') ?: 1);

        // null = aucune restriction (accès total / périmètre non structuré).
        $classeIds = PerimetreEncadrement::classeIds($request->user());

        $planifiees = $this->recouvrementPlanifie($annee, $trimestre, $classeIds, $leconCle);
        $realisees = $this->recouvrementRealise($leconCle);
        $reussite = $this->reussite($trimestre, $classeIds);
        $assiduite = $this->assiduite($annee, $trimestre, $classeIds);

        // Toutes les classes du périmètre, avec leur structure.
        $classes = Classe::with('specialiteApc.section')
            ->when($classeIds !== null, fn ($q) => $q->whereIn('id', $classeIds))
            ->orderBy('nom')
            ->get();

        // Paires (classe, matière) à faire figurer : les matières rattachées à
        // la classe (classique = classe_discipline ; APC = disciplines de la
        // maquette), plus toute matière portant déjà une donnée.
        $paires = $this->pairesClasseMatiere($classes->pluck('id')->all());
        // Clés "classe:discipline" portant une donnée : celles de $planifiees
        // sont les clés du tableau, celles de réussite/assiduité sont les
        // valeurs renvoyées par ->keys().
        $clesAvecDonnees = array_merge(
            array_keys($planifiees),
            $reussite->keys()->all(),
            $assiduite->keys()->all(),
        );
        foreach ($clesAvecDonnees as $cle) {
            if (! str_contains((string) $cle, ':')) {
                continue;
            }
            [$classeId, $disciplineId] = array_map('intval', explode(':', (string) $cle));
            $paires[$classeId][$disciplineId] = true;
        }

        $disciplineIds = collect($paires)->flatMap(fn ($set) => array_keys($set))->unique()->values();
        $disciplines = Discipline::whereIn('id', $disciplineIds)->get(['id', 'code', 'nom'])->keyBy('id');

        $lignes = [];
        foreach ($classes as $classe) {
            $set = $paires[$classe->id] ?? [];
            if ($set === []) {
                continue;
            }

            $specialite = $classe->specialiteApc;
            $section = $specialite?->section?->nom ?: 'Sans section';
            $cycle = $specialite?->cycle ? 'Cycle '.$specialite->cycle : 'Sans cycle';
            $libelleSpecialite = $specialite
                ? trim(($specialite->code ? $specialite->code.' — ' : '').$specialite->nom)
                : ($classe->specialite ?: 'Sans spécialité');

            $matieres = $disciplines->only(array_keys($set))->sortBy('nom');
            foreach ($matieres as $discipline) {
                $cle = $classe->id.':'.$discipline->id;
                $plan = $planifiees[$cle] ?? 0;
                $real = $realisees[$cle] ?? 0;
                $r = $reussite->get($cle);
                $notes = (int) ($r->total ?? 0);
                $reussis = (int) ($r->reussis ?? 0);

                $lignes[] = [
                    'classe_id' => $classe->id,
                    'classe' => $classe->nom ?: $classe->code,
                    'niveau' => $classe->niveau,
                    'section' => $section,
                    'cycle' => $cycle,
                    'specialite' => $libelleSpecialite,
                    'discipline_id' => $discipline->id,
                    'code' => $discipline->code,
                    'nom' => $discipline->nom,
                    'recouvrement' => [
                        'realisees' => $real,
                        'planifiees' => $plan,
                        'taux' => $plan > 0 ? (int) round($real * 100 / $plan) : null,
                    ],
                    'reussite' => [
                        'notes' => $notes,
                        'reussis' => $reussis,
                        'taux' => $notes > 0 ? (int) round($reussis * 100 / $notes) : null,
                    ],
                    'assiduite' => $this->tauxAssiduite($assiduite->get($cle)),
                ];
            }
        }

        return response()->json([
            'annee_scolaire' => $annee,
            'trimestre' => $trimestre,
            'lignes' => $lignes,
            // Vue agrégée par matière (vue d'ensemble, compat mobile) : seules
            // les matières portant une donnée, cumulées sur tout le périmètre.
            'disciplines' => $this->agregeParMatiere($lignes),
        ]);
    }

    /**
     * Cumule les lignes (classe × matière) en une ligne par matière, pour la
     * vue d'ensemble. On ne garde que les matières portant au moins une donnée.
     *
     * @param  array<int, array<string, mixed>>  $lignes
     * @return array<int, array<string, mixed>>
     */
    private function agregeParMatiere(array $lignes): array
    {
        $parMatiere = [];
        foreach ($lignes as $ligne) {
            $id = $ligne['discipline_id'];
            $cumul = $parMatiere[$id] ?? [
                'discipline_id' => $id,
                'code' => $ligne['code'],
                'nom' => $ligne['nom'],
                'planifiees' => 0,
                'realisees' => 0,
                'notes' => 0,
                'reussis' => 0,
                'pointages' => 0,
                'absences' => 0,
            ];
            $cumul['planifiees'] += $ligne['recouvrement']['planifiees'];
            $cumul['realisees'] += $ligne['recouvrement']['realisees'];
            $cumul['notes'] += $ligne['reussite']['notes'];
            $cumul['reussis'] += $ligne['reussite']['reussis'];
            $cumul['pointages'] += $ligne['assiduite']['pointages'];
            $cumul['absences'] += $ligne['assiduite']['absences'];
            $parMatiere[$id] = $cumul;
        }

        return collect($parMatiere)
            ->filter(fn ($m) => $m['planifiees'] > 0 || $m['notes'] > 0 || $m['pointages'] > 0)
            ->map(fn ($m) => [
                'discipline_id' => $m['discipline_id'],
                'code' => $m['code'],
                'nom' => $m['nom'],
                'recouvrement' => [
                    'realisees' => $m['realisees'],
                    'planifiees' => $m['planifiees'],
                    'taux' => $m['planifiees'] > 0 ? (int) round($m['realisees'] * 100 / $m['planifiees']) : null,
                ],
                'reussite' => [
                    'notes' => $m['notes'],
                    'reussis' => $m['reussis'],
                    'taux' => $m['notes'] > 0 ? (int) round($m['reussis'] * 100 / $m['notes']) : null,
                ],
                'assiduite' => [
                    'pointages' => $m['pointages'],
                    'absences' => $m['absences'],
                    'taux' => $m['pointages'] > 0 ? (int) round(100 * ($m['pointages'] - $m['absences']) / $m['pointages']) : null,
                ],
            ])
            ->sortBy('nom')
            ->values()
            ->all();
    }

    /**
     * Matières rattachées à chaque classe : classe_discipline (classique) et
     * disciplines des modules de la maquette (APC).
     *
     * @param  array<int, int>  $classeIds
     * @return array<int, array<int, bool>>  classe_id => [discipline_id => true]
     */
    private function pairesClasseMatiere(array $classeIds): array
    {
        if ($classeIds === []) {
            return [];
        }

        $paires = [];

        ClasseDiscipline::whereIn('classe_id', $classeIds)
            ->get(['classe_id', 'discipline_id'])
            ->each(function ($ligne) use (&$paires) {
                if ($ligne->discipline_id) {
                    $paires[$ligne->classe_id][$ligne->discipline_id] = true;
                }
            });

        DB::table('classe_module')
            ->join('modules', 'modules.id', '=', 'classe_module.module_id')
            ->whereIn('classe_module.classe_id', $classeIds)
            ->whereNotNull('modules.discipline_id')
            ->distinct()
            ->get(['classe_module.classe_id as classe_id', 'modules.discipline_id as discipline_id'])
            ->each(function ($ligne) use (&$paires) {
                $paires[$ligne->classe_id][$ligne->discipline_id] = true;
            });

        return $paires;
    }

    /**
     * Leçons planifiées par (classe, discipline) au trimestre, et la carte
     * progression_lecon_id → "classe:discipline" (pour les réalisées).
     *
     * @param  array<int, int>|null  $classeIds
     * @param  array<int, string>  $leconCle
     * @return array<string, int>
     */
    private function recouvrementPlanifie(string $annee, int $trimestre, ?array $classeIds, ?array &$leconCle): array
    {
        $programmes = Programme::query()
            ->where('annee_scolaire', $annee)
            ->when($classeIds !== null, fn ($q) => $q->whereIn('classe_id', $classeIds))
            ->with(['lecons' => fn ($q) => $q->select('id', 'programme_id', 'trimestre')])
            ->get(['id', 'classe_id', 'discipline_id']);

        $planifiees = [];
        $leconCle = [];

        foreach ($programmes as $programme) {
            $cle = $programme->classe_id.':'.$programme->discipline_id;
            foreach ($programme->lecons as $lecon) {
                if ((int) $lecon->trimestre !== $trimestre) {
                    continue;
                }
                $planifiees[$cle] = ($planifiees[$cle] ?? 0) + 1;
                $leconCle[$lecon->id] = $cle;
            }
        }

        return $planifiees;
    }

    /**
     * Leçons réalisées (distinctes) par (classe, discipline).
     *
     * @param  array<int, string>  $leconCle  progression_lecon_id → "classe:discipline"
     * @return array<string, int>
     */
    private function recouvrementRealise(array $leconCle): array
    {
        if ($leconCle === []) {
            return [];
        }

        $realises = LeconRealisee::whereIn('progression_lecon_id', array_keys($leconCle))
            ->distinct()
            ->pluck('progression_lecon_id');

        $compte = [];
        foreach ($realises as $leconId) {
            $cle = $leconCle[$leconId];
            $compte[$cle] = ($compte[$cle] ?? 0) + 1;
        }

        return $compte;
    }

    /** @param array<int, int>|null $classeIds */
    private function reussite(int $trimestre, ?array $classeIds)
    {
        $seuil = BaremeApc::seuilReussite();

        return DB::table('notes_modules')
            ->join('classe_module', 'classe_module.id', '=', 'notes_modules.classe_module_id')
            ->join('modules', 'modules.id', '=', 'classe_module.module_id')
            ->where('notes_modules.trimestre', $trimestre)
            ->whereNotNull('notes_modules.note_finale')
            ->whereNotNull('modules.discipline_id')
            ->when($classeIds !== null, fn ($q) => $q->whereIn('classe_module.classe_id', $classeIds))
            ->selectRaw(
                "concat(classe_module.classe_id, ':', modules.discipline_id) as cle, count(*) as total, "
                .'sum(case when notes_modules.note_finale >= ? then 1 else 0 end) as reussis',
                [$seuil],
            )
            ->groupBy('classe_module.classe_id', 'modules.discipline_id')
            ->get()
            ->keyBy('cle');
    }

    /**
     * Assiduité par (classe, discipline) : le nombre de pointages et, parmi eux,
     * les absences (assiduité stricte : tout statut d'absence compte). Le taux se
     * calcule ensuite — voir tauxAssiduite().
     *
     * @param array<int, int>|null $classeIds
     */
    private function assiduite(string $annee, int $trimestre, ?array $classeIds)
    {
        $absence = AppelEleve::STATUTS_ABSENCE;
        $placeholders = implode(',', array_fill(0, count($absence), '?'));

        return DB::table('appels_eleves')
            ->join('emploi_du_temps', 'emploi_du_temps.id', '=', 'appels_eleves.emploi_du_temps_id')
            ->where('appels_eleves.annee_scolaire', $annee)
            ->where('appels_eleves.trimestre', $trimestre)
            ->whereNotNull('emploi_du_temps.discipline_id')
            ->when($classeIds !== null, fn ($q) => $q->whereIn('emploi_du_temps.classe_id', $classeIds))
            ->selectRaw(
                "concat(emploi_du_temps.classe_id, ':', emploi_du_temps.discipline_id) as cle, count(*) as pointages, "
                ."sum(case when appels_eleves.statut in ($placeholders) then 1 else 0 end) as absences",
                $absence,
            )
            ->groupBy('emploi_du_temps.classe_id', 'emploi_du_temps.discipline_id')
            ->get()
            ->keyBy('cle');
    }

    /**
     * Taux d'assiduité (strict) = présences / pointages. Non défini (null) tant
     * qu'aucune séance n'a été pointée.
     */
    private function tauxAssiduite(?object $a): array
    {
        $pointages = (int) ($a->pointages ?? 0);
        $absences = (int) ($a->absences ?? 0);

        return [
            'pointages' => $pointages,
            'absences' => $absences,
            'taux' => $pointages > 0 ? (int) round(100 * ($pointages - $absences) / $pointages) : null,
        ];
    }
}
