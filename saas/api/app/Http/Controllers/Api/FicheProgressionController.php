<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\CoursValidation;
use App\Models\LeconRealisee;
use App\Models\Programme;
use App\Models\ProgressionLecon;
use App\Services\AnneeScolaire;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Fiche de progression (§4.2) : taux d'avancement du programme par classe/discipline,
 * calculé à la volée à partir de cours_validation (§6.3 — pas de table dédiée).
 */
class FicheProgressionController extends Controller
{
    /** GET /api/fiche-progression?classe_id=&discipline_id=&annee_scolaire= */
    public function index(Request $request)
    {
        $filters = $request->validate([
            'classe_id' => ['nullable', 'exists:classes,id'],
            'discipline_id' => ['nullable', 'exists:disciplines,id'],
            'annee_scolaire' => ['nullable', 'string'],
        ]);

        $programmes = Programme::with(['classe', 'discipline'])
            ->when($filters['classe_id'] ?? null, fn($q, $v) => $q->where('classe_id', $v))
            ->when($filters['discipline_id'] ?? null, fn($q, $v) => $q->where('discipline_id', $v))
            ->when($filters['annee_scolaire'] ?? null, fn($q, $v) => $q->where('annee_scolaire', $v))
            // Périmètre d'accréditation : un rôle restreint (censeur/animateur) ne
            // suit que les classes de son périmètre. `classeIds` à null = accès
            // total (ou ancien périmètre texte, sans portée par classe).
            ->when(
                ($user = $request->user()) instanceof \App\Models\User
                    && ($classeIds = \App\Services\PerimetreEncadrement::classeIds($user)) !== null,
                fn ($q) => $q->whereIn('classe_id', $classeIds),
            )
            ->get();

        $fiche = $programmes->map(function (Programme $programme) {
            $seancesRealisees = LeconRealisee::whereHas('lecon', fn($q) => $q->where('programme_id', $programme->id))
                ->distinct('progression_lecon_id')
                ->count('progression_lecon_id');

            if ($seancesRealisees === 0) {
                $seancesRealisees = CoursValidation::where('status', 'fait')
                    ->whereHas('emploiDuTemps', function ($q) use ($programme) {
                        $q->where('classe_id', $programme->classe_id)
                            ->where('discipline_id', $programme->discipline_id);
                    })
                    ->count();
            }

            $taux = $programme->nb_seances_prevues > 0
                ? round($seancesRealisees / $programme->nb_seances_prevues * 100, 1)
                : 0.0;

            return [
                'classe_id' => $programme->classe_id,
                'discipline_id' => $programme->discipline_id,
                'classe' => $programme->classe->nom,
                'discipline' => $programme->discipline->nom,
                'annee_scolaire' => $programme->annee_scolaire,
                'nb_seances_prevues' => $programme->nb_seances_prevues,
                'nb_seances_realisees' => $seancesRealisees,
                'taux_avancement' => $taux,
                'en_retard' => $taux < 50.0,
            ];
        });

        return response()->json($fiche->values());
    }

    /**
     * GET /api/fiche-progression/lecons?classe_id=&discipline_id=&annee_scolaire=
     *
     * Détail des leçons d'une classe/matière avec leur statut et leur DATE :
     * la date de la ligne « achevée » fait foi comme date de fin de la leçon
     * (sinon la dernière date où elle a été faite). Inclut les leçons/activités
     * saisies à la main (hors fiche de progression).
     */
    public function lecons(Request $request)
    {
        $data = $request->validate([
            'classe_id' => ['required', 'exists:classes,id'],
            'discipline_id' => ['required', 'exists:disciplines,id'],
            'annee_scolaire' => ['nullable', 'string'],
        ]);
        $annee = AnneeScolaire::normalise($data['annee_scolaire'] ?? null) ?? AnneeScolaire::courante();

        // Le détail d'une classe est aussi tenu au périmètre : l'id de classe
        // vient du client et pourrait viser une classe hors accréditation.
        if (($user = $request->user()) instanceof \App\Models\User) {
            abort_unless(
                \App\Services\PerimetreEncadrement::peutAccederClasse($user, (int) $data['classe_id']),
                403,
                "Cette classe n'est pas dans votre périmètre.",
            );
        }

        $programmeIds = Programme::where('classe_id', $data['classe_id'])
            ->where('discipline_id', $data['discipline_id'])
            ->where('annee_scolaire', $annee)
            ->pluck('id');

        $lecons = ProgressionLecon::whereIn('programme_id', $programmeIds)
            ->orderBy('trimestre')
            ->orderBy('ordre')
            ->get();

        $realisees = LeconRealisee::whereIn('progression_lecon_id', $lecons->pluck('id'))
            ->get()
            ->groupBy('progression_lecon_id');

        $detail = $lecons->map(function (ProgressionLecon $l) use ($realisees) {
            $rs = $realisees->get($l->id, collect());
            $achevee = $rs->firstWhere('achevee', true);
            // La date qui fait foi : celle de l'achèvement, sinon la plus récente.
            $reference = $achevee ?? $rs->sortByDesc('date')->first();

            return [
                'ordre' => $l->ordre,
                'titre' => $l->unite_enseignement,
                'chapitre' => $l->unite_apprentissage,
                'trimestre' => $l->trimestre,
                'pratique' => (bool) $l->pratique,
                'faite' => $rs->isNotEmpty(),
                'achevee' => $achevee !== null,
                'date' => $reference?->date?->toDateString(),
            ];
        });

        // Leçons/activités saisies à la main sur les créneaux de cette classe/matière.
        $manuelles = DB::table('lecons_realisees as lr')
            ->join('emploi_du_temps as e', 'e.id', '=', 'lr.emploi_du_temps_id')
            ->whereNull('lr.progression_lecon_id')
            ->where('e.classe_id', $data['classe_id'])
            ->where('e.discipline_id', $data['discipline_id'])
            ->orderBy('lr.date')
            ->get(['lr.titre', 'lr.achevee', 'lr.date'])
            ->map(fn ($m) => [
                'titre' => $m->titre,
                'achevee' => (bool) $m->achevee,
                'date' => $m->date,
            ]);

        return response()->json([
            'annee_scolaire' => $annee,
            'lecons' => $detail->values(),
            'manuelles' => $manuelles->values(),
        ]);
    }
}
