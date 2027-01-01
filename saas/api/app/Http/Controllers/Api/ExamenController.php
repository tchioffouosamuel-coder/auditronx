<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Examen;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Catalogue des examens officiels de l'établissement. Lecture ouverte à tout
 * compte authentifié (sert les sélecteurs) ; écriture réservée au backoffice de
 * scolarité par les middlewares de route.
 */
class ExamenController extends Controller
{
    public function index()
    {
        return response()->json(Examen::orderBy('organe')->orderBy('nom')->get());
    }

    public function store(Request $request)
    {
        return response()->json(Examen::create($this->valide($request)), 201);
    }

    public function show(Examen $examen)
    {
        return response()->json($examen);
    }

    public function update(Request $request, Examen $examen)
    {
        $examen->update($this->valide($request, true));

        return response()->json($examen);
    }

    public function destroy(Examen $examen)
    {
        // Les classes qui le suivaient repassent à examen_id null (nullOnDelete).
        $examen->delete();

        return response()->json(status: 204);
    }

    /** @return array<string, mixed> */
    private function valide(Request $request, bool $modification = false): array
    {
        $presence = $modification ? 'sometimes' : 'required';

        return $request->validate([
            'nom' => [$presence, 'string', 'max:255'],
            'code' => ['nullable', 'string', 'max:50'],
            'cycle' => ['nullable', 'string', 'max:30'],
            'organe' => ['nullable', Rule::in(Examen::ORGANES)],
        ]);
    }
}
