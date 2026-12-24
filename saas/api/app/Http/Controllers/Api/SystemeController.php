<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Systeme;
use Illuminate\Http\Request;

/**
 * Systèmes d'enseignement (EGF, ETF, EGA, ETA) : catalogue commun figé à
 * quatre entrées, posé par StructureCatalogueSeeder. On n'en crée ni n'en
 * supprime depuis l'API — on les lit, on ajuste leurs métadonnées, et surtout
 * chaque établissement active ceux qu'il utilise.
 */
class SystemeController extends Controller
{
    public function index()
    {
        $systemes = Systeme::withCount('sections')
            ->orderBy('ordre')
            ->orderBy('code')
            ->get();

        return response()->json($systemes);
    }

    public function show(Systeme $systeme)
    {
        return response()->json($systeme->loadCount('sections'));
    }

    public function update(Request $request, Systeme $systeme)
    {
        $data = $request->validate([
            'nom' => ['sometimes', 'required', 'string', 'max:255'],
            'abbreviation' => ['sometimes', 'required', 'string', 'max:10'],
            'nb_cycles' => ['nullable', 'integer', 'min:0', 'max:99'],
            'nb_niveaux' => ['nullable', 'integer', 'min:0', 'max:99'],
            'ordre' => ['nullable', 'integer', 'min:0', 'max:999'],
        ]);

        $systeme->update($data);

        return response()->json($systeme);
    }

    /** PATCH /api/systemes/{systeme}/activer — ouvre la gestion de ses éléments. */
    public function activer(Systeme $systeme)
    {
        $systeme->update(['actif' => true]);

        return response()->json($systeme);
    }

    /**
     * PATCH /api/systemes/{systeme}/desactiver — le système reste listé mais ses
     * sections/spécialités ne sont plus gérables tant qu'il n'est pas réactivé.
     */
    public function desactiver(Systeme $systeme)
    {
        $systeme->update(['actif' => false]);

        return response()->json($systeme);
    }
}
