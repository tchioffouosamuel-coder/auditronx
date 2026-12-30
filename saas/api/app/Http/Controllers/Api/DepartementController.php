<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Departement;
use App\Models\Specialite;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Départements : groupes de matières transversales rattachés à une Section.
 * Calqué sur SpecialiteController, mais un département n'a ni classe ni
 * référentiel — il ne regroupe que des matières (pivot departement_discipline).
 */
class DepartementController extends Controller
{
    public function index(Request $request)
    {
        $departements = Departement::withCount('disciplines')
            ->when($request->boolean('actives'), fn ($q) => $q->where('actif', true))
            // « aucune » : les départements sans section, sinon introuvables dans Structure.
            ->when($request->filled('section_id'), fn ($q) => $request->query('section_id') === 'aucune'
                ? $q->whereNull('section_id')
                : $q->where('section_id', $request->query('section_id')))
            ->orderBy('ordre')
            ->orderBy('code')
            ->paginate(50);

        return response()->json($departements);
    }

    public function store(Request $request)
    {
        return response()->json(Departement::create($this->valide($request)), 201);
    }

    public function show(Departement $departement)
    {
        return response()->json($departement->load('disciplines:id,code,nom'));
    }

    public function update(Request $request, Departement $departement)
    {
        $departement->update($this->valide($request, $departement));

        return response()->json($departement);
    }

    /** Supprimer un département détache ses matières (le pivot cascade), sans les détruire. */
    public function destroy(Departement $departement)
    {
        $departement->delete();

        return response()->json(status: 204);
    }

    public function bulkDelete(Request $request)
    {
        $data = $request->validate([
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['integer', 'exists:departements,id'],
        ]);

        $supprimes = Departement::whereIn('id', $data['ids'])->delete();

        return response()->json(['supprimes' => $supprimes]);
    }

    public function bulkUpdate(Request $request)
    {
        $champs = [
            'actif' => ['required', 'boolean'],
            'section_id' => ['nullable', 'integer', 'exists:sections,id'],
        ];

        $data = $request->validate([
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['integer', 'exists:departements,id'],
            'champ' => ['required', 'string', Rule::in(array_keys($champs))],
            'valeur' => array_merge(['present'], $champs[$request->input('champ')] ?? []),
        ]);

        $valeur = $data['champ'] === 'actif'
            ? $request->boolean('valeur')
            : ($data['valeur'] === '' ? null : $data['valeur']);

        $modifies = Departement::whereIn('id', $data['ids'])->update([$data['champ'] => $valeur]);

        return response()->json(['modifies' => $modifies]);
    }

    /**
     * POST /api/departements/{departement}/transformer-en-specialite
     *
     * Convertit l'entité entière : crée une spécialité de mêmes code/nom/section,
     * lui transfère les matières du département, puis supprime le département.
     * Un département n'a ni classe ni référentiel : la conversion est sans perte.
     */
    public function transformerEnSpecialite(Departement $departement)
    {
        $specialite = DB::transaction(function () use ($departement) {
            $specialite = Specialite::create([
                'code' => $departement->code,
                'nom' => $departement->nom,
                'section_id' => $departement->section_id,
                'actif' => $departement->actif,
                'ordre' => $departement->ordre,
            ]);

            $specialite->disciplines()->sync($departement->disciplines()->pluck('disciplines.id'));
            $departement->delete();

            return $specialite;
        });

        return response()->json($specialite->load('section:id,code,nom'), 201);
    }

    /** @return array<string, mixed> */
    private function valide(Request $request, ?Departement $departement = null): array
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:50', 'unique:departements,code'.($departement ? ','.$departement->id : '')],
            'nom' => ['required', 'string', 'max:255'],
            'section_id' => ['nullable', 'integer', 'exists:sections,id'],
            'actif' => ['nullable', 'boolean'],
            'ordre' => ['nullable', 'integer', 'min:0', 'max:999'],
        ]);

        $data['ordre'] = $data['ordre'] ?? $departement?->ordre ?? 0;
        $data['actif'] = $data['actif'] ?? true;

        return $data;
    }
}
