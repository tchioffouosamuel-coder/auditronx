<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Inscription;
use App\Models\ProfilEleve;
use App\Services\PerimetreEncadrement;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Profils spécifiques des élèves : handicap, OEV, déplacés internes / réfugiés. */
class ProfilEleveController extends Controller
{
    /** GET /api/profils-eleves */
    public function index(Request $request)
    {
        $classeIds = PerimetreEncadrement::classeIds($request->user());

        return response()->json(
            ProfilEleve::query()
                ->when($classeIds !== null, fn ($q) => $q->whereIn(
                    'eleve_id',
                    Inscription::whereIn('classe_id', $classeIds)->select('eleve_id')
                ))
                ->get(['id', 'eleve_id', 'categorie', 'precision'])
        );
    }

    /** POST /api/profils-eleves — ajoute le profil, ou met à jour sa précision. */
    public function store(Request $request)
    {
        $data = $request->validate([
            'eleve_id' => ['required', 'integer', 'exists:eleves,id'],
            'categorie' => ['required', Rule::in(ProfilEleve::CATEGORIES)],
            'precision' => ['nullable', 'string', 'max:255'],
        ]);
        $this->assertPeutAccederEleve($request, $data['eleve_id']);

        return response()->json(ProfilEleve::updateOrCreate(
            ['eleve_id' => $data['eleve_id'], 'categorie' => $data['categorie']],
            ['precision' => $data['precision'] ?? null],
        )->only(['id', 'eleve_id', 'categorie', 'precision']));
    }

    /** DELETE /api/profils-eleves/{profil} */
    public function destroy(Request $request, ProfilEleve $profil)
    {
        $this->assertPeutAccederEleve($request, $profil->eleve_id);
        $profil->delete();

        return response()->json(status: 204);
    }

    private function assertPeutAccederEleve(Request $request, int $eleveId): void
    {
        $classeIds = PerimetreEncadrement::classeIds($request->user());

        abort_unless(
            $classeIds === null || Inscription::where('eleve_id', $eleveId)->whereIn('classe_id', $classeIds)->exists(),
            403,
            "Cet élève n'est pas dans votre périmètre.",
        );
    }
}
