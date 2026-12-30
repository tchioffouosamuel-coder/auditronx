<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Traits\AccessiblesDisciplines;
use App\Models\AppelEleve;
use App\Models\Discipline;
use App\Models\LeconRealisee;
use App\Models\Programme;
use App\Models\User;
use App\Services\AnneeScolaire;
use App\Services\BaremeApc;
use App\Services\BaremeClassique;
use App\Services\MoyennesEleves;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Statistiques d'une matière (discipline) : le recouvrement du programme, la
 * réussite et l'assiduité par classe, puis les notes de la matière — moyenne
 * générale, meilleurs élèves et élèves les plus faibles.
 *
 * Les notes viennent des deux systèmes : modules (APC, notes_modules) et
 * matières (classique, notes_disciplines). Une classe relève d'un seul système,
 * donc les deux sources ne se recoupent pas par élève.
 */
class DisciplineStatsController extends Controller
{
    use AccessiblesDisciplines;

    /** GET /api/disciplines/{discipline}/stats?annee=&trimestre= */
    public function show(Request $request, Discipline $discipline)
    {
        $auteur = $request->user();
        $auteur = $auteur instanceof User ? $auteur : new User();
        abort_unless($this->peutUtiliserDiscipline($auteur, $discipline), 403);

        $request->validate([
            'annee' => ['nullable', 'string'],
            'trimestre' => ['nullable', 'integer', 'between:1,'.BaremeApc::nombreTrimestres()],
        ]);

        $annee = AnneeScolaire::normalise($request->input('annee')) ?? AnneeScolaire::courante();
        $trimestre = (int) ($request->input('trimestre') ?: 1);

        return response()->json([
            'discipline' => [
                'id' => $discipline->id,
                'code' => $discipline->code,
                'nom' => $discipline->nom,
                'specialites' => $discipline->specialites()->get(['code', 'nom']),
                'departements' => $discipline->departements()->get(['code', 'nom']),
            ],
            'annee_scolaire' => $annee,
            'trimestre' => $trimestre,
            'pedagogique' => $this->pedagogique($discipline->id, $annee, $trimestre),
            'notes' => $this->notes($discipline->id, $annee, $trimestre),
            'assiduite_eleves' => $this->assiduiteEleves($discipline->id, $annee, $trimestre),
        ]);
    }

    /** Recouvrement / réussite / absences, par classe où la matière est enseignée. */
    private function pedagogique(int $disciplineId, string $annee, int $trimestre): array
    {
        // Classes où la matière est enseignée : pivot classique + maquette APC.
        $classes = DB::table('classe_discipline')
            ->where('discipline_id', $disciplineId)
            ->pluck('classe_id')
            ->merge(
                DB::table('classe_module')
                    ->join('modules', 'modules.id', '=', 'classe_module.module_id')
                    ->where('modules.discipline_id', $disciplineId)
                    ->pluck('classe_module.classe_id')
            )
            ->unique()
            ->values();

        if ($classes->isEmpty()) {
            return [];
        }

        $infos = DB::table('classes')->whereIn('id', $classes)->get(['id', 'code', 'nom'])->keyBy('id');

        // Recouvrement : leçons planifiées au trimestre, et réalisées (distinctes).
        $programmes = Programme::query()
            ->where('annee_scolaire', $annee)
            ->where('discipline_id', $disciplineId)
            ->whereIn('classe_id', $classes)
            ->with(['lecons' => fn ($q) => $q->select('id', 'programme_id', 'trimestre')])
            ->get(['id', 'classe_id']);

        $planifiees = [];
        $leconClasse = [];
        foreach ($programmes as $programme) {
            foreach ($programme->lecons as $lecon) {
                if ((int) $lecon->trimestre !== $trimestre) {
                    continue;
                }
                $planifiees[$programme->classe_id] = ($planifiees[$programme->classe_id] ?? 0) + 1;
                $leconClasse[$lecon->id] = $programme->classe_id;
            }
        }

        $realisees = [];
        if ($leconClasse !== []) {
            foreach (LeconRealisee::whereIn('progression_lecon_id', array_keys($leconClasse))->distinct()->pluck('progression_lecon_id') as $leconId) {
                $c = $leconClasse[$leconId];
                $realisees[$c] = ($realisees[$c] ?? 0) + 1;
            }
        }

        // Réussite par classe, dans les deux systèmes. Une classe relève d'un
        // seul système (APC ou classique), donc les deux sources ne se
        // chevauchent jamais sur un même classe_id : on les fusionne.
        $reussite = DB::table('notes_modules')
            ->join('classe_module', 'classe_module.id', '=', 'notes_modules.classe_module_id')
            ->join('modules', 'modules.id', '=', 'classe_module.module_id')
            ->where('modules.discipline_id', $disciplineId)
            ->where('notes_modules.trimestre', $trimestre)
            ->whereNotNull('notes_modules.note_finale')
            ->whereIn('classe_module.classe_id', $classes)
            ->selectRaw(
                'classe_module.classe_id as classe_id, count(*) as total, '
                .'sum(case when notes_modules.note_finale >= ? then 1 else 0 end) as reussis',
                [BaremeApc::seuilReussite()],
            )
            ->groupBy('classe_module.classe_id')
            ->get()
            ->keyBy('classe_id');

        $reussiteClassique = DB::table('notes_disciplines as nd')
            ->join('classe_discipline as cd', 'cd.id', '=', 'nd.classe_discipline_id')
            ->where('cd.discipline_id', $disciplineId)
            ->where('nd.trimestre', $trimestre)
            ->whereNotNull('nd.note')
            ->whereIn('cd.classe_id', $classes)
            ->selectRaw(
                'cd.classe_id as classe_id, count(*) as total, '
                .'sum(case when nd.note >= ? then 1 else 0 end) as reussis',
                [BaremeClassique::seuilReussite()],
            )
            ->groupBy('cd.classe_id')
            ->get()
            ->keyBy('classe_id');

        $reussite = $reussite->union($reussiteClassique);

        $absence = AppelEleve::STATUTS_ABSENCE;
        $placeholders = implode(',', array_fill(0, count($absence), '?'));
        $assiduite = DB::table('appels_eleves')
            ->join('emploi_du_temps', 'emploi_du_temps.id', '=', 'appels_eleves.emploi_du_temps_id')
            ->where('appels_eleves.annee_scolaire', $annee)
            ->where('appels_eleves.trimestre', $trimestre)
            ->where('emploi_du_temps.discipline_id', $disciplineId)
            ->whereIn('emploi_du_temps.classe_id', $classes)
            ->selectRaw(
                "emploi_du_temps.classe_id as classe_id, count(*) as pointages, "
                ."sum(case when appels_eleves.statut in ($placeholders) then 1 else 0 end) as absences",
                $absence,
            )
            ->groupBy('emploi_du_temps.classe_id')
            ->get()
            ->keyBy('classe_id');

        return $classes->map(function ($classeId) use ($infos, $planifiees, $realisees, $reussite, $assiduite) {
            $plan = $planifiees[$classeId] ?? 0;
            $real = $realisees[$classeId] ?? 0;
            $r = $reussite->get($classeId);
            $notes = (int) ($r->total ?? 0);
            $reussis = (int) ($r->reussis ?? 0);
            $a = $assiduite->get($classeId);
            $pointages = (int) ($a->pointages ?? 0);
            $absences = (int) ($a->absences ?? 0);

            return [
                'classe_id' => $classeId,
                'classe' => $infos[$classeId]->nom ?? $infos[$classeId]->code ?? '—',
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
                    'pointages' => $pointages,
                    'absences' => $absences,
                    'taux' => $pointages > 0 ? (int) round(100 * ($pointages - $absences) / $pointages) : null,
                ],
            ];
        })->sortBy('classe')->values()->all();
    }

    /**
     * Assiduité par élève dans la matière (stricte) : les plus assidus et les
     * moins assidus, par taux de présence aux séances pointées.
     */
    private function assiduiteEleves(int $disciplineId, string $annee, int $trimestre): array
    {
        $absence = AppelEleve::STATUTS_ABSENCE;
        $placeholders = implode(',', array_fill(0, count($absence), '?'));

        $eleves = DB::table('appels_eleves as a')
            ->join('emploi_du_temps as edt', 'edt.id', '=', 'a.emploi_du_temps_id')
            ->join('inscriptions as i', 'i.id', '=', 'a.inscription_id')
            ->join('eleves as e', 'e.id', '=', 'i.eleve_id')
            ->join('classes as c', 'c.id', '=', 'i.classe_id')
            ->where('edt.discipline_id', $disciplineId)
            ->where('a.annee_scolaire', $annee)
            ->where('a.trimestre', $trimestre)
            ->groupBy('i.id', 'e.nom', 'e.prenoms', 'c.nom', 'c.code')
            ->selectRaw(
                "i.id as inscription_id, e.nom as nom, e.prenoms as prenoms, c.nom as classe_nom, c.code as classe_code, "
                ."count(*) as pointages, sum(case when a.statut in ($placeholders) then 1 else 0 end) as absences",
                $absence,
            )
            ->get()
            ->map(function ($r) {
                $pointages = (int) $r->pointages;
                $absences = (int) $r->absences;

                return [
                    'inscription_id' => $r->inscription_id,
                    'eleve' => trim($r->nom.' '.(string) $r->prenoms),
                    'classe' => $r->classe_nom ?: $r->classe_code,
                    'pointages' => $pointages,
                    'absences' => $absences,
                    'taux' => $pointages > 0 ? (int) round(100 * ($pointages - $absences) / $pointages) : 0,
                ];
            });

        if ($eleves->isEmpty()) {
            return ['assidus' => [], 'moins_assidus' => []];
        }

        // Plus assidus : taux fort puis plus de séances suivies ; les moins
        // assidus sont l'ordre inverse (taux faible, le plus d'absences).
        $tries = $eleves->sortByDesc(fn ($e) => [$e['taux'], $e['pointages']])->values();

        return [
            'assidus' => $tries->take(10)->values()->all(),
            'moins_assidus' => $tries->reverse()->take(10)->values()->all(),
        ];
    }

    /**
     * Notes de la matière : moyenne par élève (sur le trimestre), puis
     * statistiques et classement (meilleurs / plus faibles).
     */
    private function notes(int $disciplineId, string $annee, int $trimestre): array
    {
        // APC : moyenne des notes finales des modules de la matière, par élève.
        $apc = DB::table('notes_modules as nm')
            ->join('classe_module as cm', 'cm.id', '=', 'nm.classe_module_id')
            ->join('modules as m', 'm.id', '=', 'cm.module_id')
            ->join('inscriptions as i', 'i.id', '=', 'nm.inscription_id')
            ->join('eleves as e', 'e.id', '=', 'i.eleve_id')
            ->join('classes as c', 'c.id', '=', 'i.classe_id')
            ->where('m.discipline_id', $disciplineId)
            ->where('nm.trimestre', $trimestre)
            ->whereNotNull('nm.note_finale')
            ->where('i.annee_scolaire', $annee)
            ->groupBy('i.id', 'e.nom', 'e.prenoms', 'c.nom', 'c.code')
            ->selectRaw('i.id as inscription_id, e.nom as nom, e.prenoms as prenoms, c.nom as classe_nom, c.code as classe_code, avg(nm.note_finale) as moyenne')
            ->get()
            // Note APC /100 → /20 ; seuil (ex. 70) ramené de même.
            ->map(fn ($r) => $this->ligneEleve($r, BaremeApc::seuilReussite() * MoyennesEleves::APC_VERS_20, MoyennesEleves::APC_VERS_20));

        // Classique : moyenne des notes /20 des matières, par élève.
        $classique = DB::table('notes_disciplines as nd')
            ->join('classe_discipline as cd', 'cd.id', '=', 'nd.classe_discipline_id')
            ->join('inscriptions as i', 'i.id', '=', 'nd.inscription_id')
            ->join('eleves as e', 'e.id', '=', 'i.eleve_id')
            ->join('classes as c', 'c.id', '=', 'i.classe_id')
            ->where('cd.discipline_id', $disciplineId)
            ->where('nd.trimestre', $trimestre)
            ->where('i.annee_scolaire', $annee)
            ->groupBy('i.id', 'e.nom', 'e.prenoms', 'c.nom', 'c.code')
            ->selectRaw('i.id as inscription_id, e.nom as nom, e.prenoms as prenoms, c.nom as classe_nom, c.code as classe_code, avg(nd.note) as moyenne')
            ->get()
            ->map(fn ($r) => $this->ligneEleve($r, BaremeClassique::seuilReussite(), 1.0));

        $eleves = $apc->concat($classique)->values();

        if ($eleves->isEmpty()) {
            return [
                'nb_eleves' => 0,
                'moyenne' => null,
                'max' => null,
                'min' => null,
                'taux_reussite' => null,
                'meilleurs' => [],
                'faibles' => [],
            ];
        }

        $moyennes = $eleves->pluck('moyenne');
        $reussis = $eleves->where('reussi', true)->count();
        $tries = $eleves->sortByDesc('moyenne')->values();

        return [
            'nb_eleves' => $eleves->count(),
            'moyenne' => round($moyennes->avg(), 2),
            'max' => round($moyennes->max(), 2),
            'min' => round($moyennes->min(), 2),
            'taux_reussite' => (int) round($reussis * 100 / $eleves->count()),
            'meilleurs' => $tries->take(10)->values()->all(),
            'faibles' => $tries->reverse()->take(10)->values()->all(),
        ];
    }

    /** Une ligne élève normalisée (nom complet, classe, moyenne arrondie, réussite). */
    private function ligneEleve(object $r, float $seuil, float $facteur = 1.0): array
    {
        $moyenne = (float) $r->moyenne * $facteur;

        return [
            'inscription_id' => $r->inscription_id,
            'eleve' => trim($r->nom.' '.(string) $r->prenoms),
            'classe' => $r->classe_nom ?: $r->classe_code,
            'moyenne' => round($moyenne, 2),
            'reussi' => $moyenne >= $seuil,
        ];
    }
}
