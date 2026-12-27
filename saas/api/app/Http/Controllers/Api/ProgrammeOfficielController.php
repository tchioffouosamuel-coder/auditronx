<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ProgrammeOfficiel;
use Illuminate\Http\Request;

/**
 * Référentiel « programme officiel » (lecture) : catalogue partagé des leçons
 * officielles par (discipline, spécialité|transversal, niveau, année). C'est la
 * source des titres ; les classes n'en font qu'une projection matérialisée.
 */
class ProgrammeOfficielController extends Controller
{
    /** GET /api/programmes-officiels — liste des référentiels avec leurs leçons. */
    public function index(Request $request)
    {
        $filters = $request->validate([
            'discipline_id' => ['nullable', 'exists:disciplines,id'],
            'specialite_id' => ['nullable', 'exists:specialites,id'],
            'niveau' => ['nullable', 'string'],
            'annee_scolaire' => ['nullable', 'string'],
        ]);

        $referentiels = ProgrammeOfficiel::with(['discipline', 'specialite', 'lecons' => fn ($q) => $q->orderBy('ordre')])
            ->when($filters['discipline_id'] ?? null, fn ($q, $v) => $q->where('discipline_id', $v))
            ->when($filters['specialite_id'] ?? null, fn ($q, $v) => $q->where('specialite_id', $v))
            ->when($filters['niveau'] ?? null, fn ($q, $v) => $q->where('niveau', $v))
            ->when($filters['annee_scolaire'] ?? null, fn ($q, $v) => $q->where('annee_scolaire', $v))
            ->orderBy('niveau')
            ->get();

        return response()->json($referentiels->map(fn (ProgrammeOfficiel $p) => [
            'id' => $p->id,
            'discipline' => $p->discipline?->nom,
            'specialite' => $p->specialite?->nom,
            'transversale' => $p->specialite_id === null,
            'niveau' => $p->niveau,
            'annee_scolaire' => $p->annee_scolaire,
            'nb_lecons' => $p->lecons->count(),
            'lecons' => $p->lecons->map(fn ($l) => [
                'ordre' => $l->ordre,
                'trimestre' => $l->trimestre,
                'chapitre' => $l->unite_apprentissage,
                'titre' => $l->unite_enseignement,
                'duree' => $l->duree,
                'theorique' => $l->theorique,
                'pratique' => $l->pratique,
                'digitalisee' => $l->digitalisee,
            ])->values(),
        ])->values());
    }
}
