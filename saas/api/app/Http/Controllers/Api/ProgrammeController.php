<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Programme;
use Illuminate\Http\Request;

/** Programmes officiels (§6.3) — base de la fiche de progression. */
class ProgrammeController extends Controller
{
    public function index()
    {
        return response()->json(Programme::with(['classe', 'discipline', 'lecons'])->get());
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'discipline_id' => ['required', 'exists:disciplines,id'],
            'classe_id' => ['required', 'exists:classes,id'],
            'annee_scolaire' => ['required', 'string', 'max:20'],
            'nb_seances_prevues' => ['required', 'integer', 'min:1'],
        ]);

        return response()->json(Programme::create($data), 201);
    }

    public function update(Request $request, Programme $programme)
    {
        $data = $request->validate([
            'nb_seances_prevues' => ['sometimes', 'integer', 'min:1'],
            'annee_scolaire' => ['sometimes', 'string', 'max:20'],
        ]);

        $programme->update($data);

        return response()->json($programme);
    }

    public function destroy(Programme $programme)
    {
        $programme->delete();

        return response()->json(status: 204);
    }

    /** POST /api/programmes/bulk-delete — supprime plusieurs programmes. */
    public function bulkDelete(Request $request)
    {
        $data = $request->validate([
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['integer', 'exists:programmes,id'],
        ]);

        $supprimes = Programme::whereIn('id', $data['ids'])->delete();

        return response()->json(['supprimes' => $supprimes]);
    }

    /**
     * POST /api/programmes/bulk-update — pose la même valeur d'une colonne sur
     * une sélection (année scolaire, nombre de séances prévues). La classe et
     * la discipline désignent le programme : hors liste blanche.
     */
    public function bulkUpdate(Request $request)
    {
        $champs = [
            'annee_scolaire' => ['required', 'string', 'max:20'],
            'nb_seances_prevues' => ['required', 'integer', 'min:1'],
        ];

        $data = $request->validate([
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['integer', 'exists:programmes,id'],
            'champ' => ['required', 'string', \Illuminate\Validation\Rule::in(array_keys($champs))],
            'valeur' => array_merge(['present'], $champs[$request->input('champ')] ?? []),
        ]);

        $modifies = Programme::whereIn('id', $data['ids'])
            ->update([$data['champ'] => $data['valeur']]);

        return response()->json(['modifies' => $modifies]);
    }
}
