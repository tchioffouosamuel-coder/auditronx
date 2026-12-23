<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AppelEleve;
use App\Models\Discipline;
use App\Models\LeconRealisee;
use App\Models\Programme;
use App\Services\AnneeScolaire;
use App\Services\BaremeApc;
use App\Services\PerimetreEncadrement;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Statistiques pédagogiques par matière, pour l'animateur pédagogique de
 * spécialité (et la Direction). Trois indicateurs, scopés au périmètre de
 * l'utilisateur (classes de ses spécialités ; toutes pour l'accès total) :
 *
 * - **Recouvrement** : leçons déclarées faites / leçons planifiées (progression).
 * - **Réussite** : notes ≥ seuil de réussite / notes saisies (APC).
 * - **Assiduité** : absences d'élèves pointées en séance (appel).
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

        $planifiees = $this->recouvrementPlanifie($annee, $trimestre, $classeIds, $leconDiscipline);
        $realisees = $this->recouvrementRealise($leconDiscipline);
        $reussite = $this->reussite($trimestre, $classeIds);
        $assiduite = $this->assiduite($annee, $trimestre, $classeIds);

        $ids = collect(array_keys($planifiees))
            ->merge($reussite->keys())
            ->merge($assiduite->keys())
            ->filter()
            ->unique()
            ->values();

        $disciplines = Discipline::whereIn('id', $ids)->get(['id', 'code', 'nom'])->keyBy('id');

        $lignes = $ids->map(function ($id) use ($disciplines, $planifiees, $realisees, $reussite, $assiduite) {
            $plan = $planifiees[$id] ?? 0;
            $real = $realisees[$id] ?? 0;
            $r = $reussite->get($id);
            $notes = (int) ($r->total ?? 0);
            $reussis = (int) ($r->reussis ?? 0);

            return [
                'discipline_id' => $id,
                'code' => $disciplines->get($id)?->code,
                'nom' => $disciplines->get($id)?->nom,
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
                'assiduite' => [
                    'absences' => (int) ($assiduite->get($id)->absences ?? 0),
                ],
            ];
        })->sortBy('nom')->values();

        return response()->json([
            'annee_scolaire' => $annee,
            'trimestre' => $trimestre,
            'disciplines' => $lignes,
        ]);
    }

    /**
     * Leçons planifiées par discipline (au trimestre), et la carte
     * progression_lecon_id → discipline_id (pour le calcul des réalisées).
     *
     * @param  array<int, int>|null  $classeIds
     * @param  array<int, int>  $leconDiscipline
     * @return array<int, int>
     */
    private function recouvrementPlanifie(string $annee, int $trimestre, ?array $classeIds, ?array &$leconDiscipline): array
    {
        $programmes = Programme::query()
            ->where('annee_scolaire', $annee)
            ->when($classeIds !== null, fn ($q) => $q->whereIn('classe_id', $classeIds))
            ->with(['lecons' => fn ($q) => $q->select('id', 'programme_id', 'trimestre')])
            ->get(['id', 'discipline_id']);

        $planifiees = [];
        $leconDiscipline = [];

        foreach ($programmes as $programme) {
            foreach ($programme->lecons as $lecon) {
                if ((int) $lecon->trimestre !== $trimestre) {
                    continue;
                }
                $planifiees[$programme->discipline_id] = ($planifiees[$programme->discipline_id] ?? 0) + 1;
                $leconDiscipline[$lecon->id] = $programme->discipline_id;
            }
        }

        return $planifiees;
    }

    /**
     * Leçons réalisées (distinctes) par discipline.
     *
     * @param  array<int, int>  $leconDiscipline  progression_lecon_id → discipline_id
     * @return array<int, int>
     */
    private function recouvrementRealise(array $leconDiscipline): array
    {
        if ($leconDiscipline === []) {
            return [];
        }

        $realises = LeconRealisee::whereIn('progression_lecon_id', array_keys($leconDiscipline))
            ->distinct()
            ->pluck('progression_lecon_id');

        $compte = [];
        foreach ($realises as $leconId) {
            $discipline = $leconDiscipline[$leconId];
            $compte[$discipline] = ($compte[$discipline] ?? 0) + 1;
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
                'modules.discipline_id as discipline_id, count(*) as total, '
                .'sum(case when notes_modules.note_finale >= ? then 1 else 0 end) as reussis',
                [$seuil],
            )
            ->groupBy('modules.discipline_id')
            ->get()
            ->keyBy('discipline_id');
    }

    /** @param array<int, int>|null $classeIds */
    private function assiduite(string $annee, int $trimestre, ?array $classeIds)
    {
        return DB::table('appels_eleves')
            ->join('emploi_du_temps', 'emploi_du_temps.id', '=', 'appels_eleves.emploi_du_temps_id')
            ->where('appels_eleves.annee_scolaire', $annee)
            ->where('appels_eleves.trimestre', $trimestre)
            ->whereIn('appels_eleves.statut', AppelEleve::STATUTS_ABSENCE)
            ->whereNotNull('emploi_du_temps.discipline_id')
            ->when($classeIds !== null, fn ($q) => $q->whereIn('emploi_du_temps.classe_id', $classeIds))
            ->selectRaw('emploi_du_temps.discipline_id as discipline_id, count(*) as absences')
            ->groupBy('emploi_du_temps.discipline_id')
            ->get()
            ->keyBy('discipline_id');
    }
}
