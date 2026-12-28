<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Specialite;
use Illuminate\Http\Request;

/**
 * Spécialités de formation (§bulletins APC). Une spécialité naît le plus
 * souvent de l'import du référentiel — l'onglet du classeur porte son code —
 * et reçoit ici son libellé long.
 */
class SpecialiteController extends Controller
{
    public function index(Request $request)
    {
        $specialites = Specialite::withCount('modules')
            ->when($request->boolean('actives'), fn ($q) => $q->where('actif', true))
            // « aucune » : les spécialités sans section, sinon introuvables dans Structure.
            ->when($request->filled('section_id'), fn ($q) => $request->query('section_id') === 'aucune'
                ? $q->whereNull('section_id')
                : $q->where('section_id', $request->query('section_id')))
            ->orderBy('ordre')
            ->orderBy('code')
            ->paginate(50);

        return response()->json($specialites);
    }

    public function store(Request $request)
    {
        return response()->json(Specialite::create($this->valide($request)), 201);
    }

    public function show(Specialite $specialite)
    {
        return response()->json(
            $specialite->setAttribute('niveaux', $specialite->niveaux())
        );
    }

    public function update(Request $request, Specialite $specialite)
    {
        $specialite->update($this->valide($request, $specialite));

        return response()->json($specialite);
    }

    /**
     * Supprimer une spécialité emporte son référentiel (`cascadeOnDelete` sur
     * `modules`) : c'est voulu, un module n'a pas d'existence hors de sa
     * spécialité. Désactiver (`actif = false`) est le geste à préférer quand
     * la formation s'arrête mais que ses bulletins doivent rester lisibles.
     */
    public function destroy(Specialite $specialite)
    {
        $specialite->delete();

        return response()->json(status: 204);
    }

    /**
     * POST /api/specialites/bulk-delete — supprime plusieurs spécialités.
     *
     * Comme la suppression unitaire, chaque spécialité emporte son référentiel
     * (`cascadeOnDelete` sur `modules`) : à réserver aux formations fabriquées
     * par erreur. Pour une formation qui s'arrête, c'est `actif = false` —
     * d'où la présence d'`actif` dans `bulk-update`.
     */
    public function bulkDelete(Request $request)
    {
        $data = $request->validate([
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['integer', 'exists:specialites,id'],
        ]);

        $supprimes = Specialite::whereIn('id', $data['ids'])->delete();

        return response()->json(['supprimes' => $supprimes]);
    }

    /**
     * POST /api/specialites/bulk-update — pose la même valeur d'une colonne sur
     * une sélection (cycle, activation). Le code et le nom identifient la
     * spécialité : hors liste blanche.
     */
    public function bulkUpdate(Request $request)
    {
        $champs = [
            'cycle' => ['nullable', 'string', 'max:50'],
            'actif' => ['required', 'boolean'],
            'section_id' => ['nullable', 'integer', 'exists:sections,id'],
        ];

        $data = $request->validate([
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['integer', 'exists:specialites,id'],
            'champ' => ['required', 'string', \Illuminate\Validation\Rule::in(array_keys($champs))],
            'valeur' => array_merge(['present'], $champs[$request->input('champ')] ?? []),
        ]);

        // `actif` est un booléen : une case vide vaut « non », pas NULL (la
        // colonne n'est pas nullable). Les autres colonnes acceptent le vide.
        $valeur = $data['champ'] === 'actif'
            ? $request->boolean('valeur')
            : ($data['valeur'] === '' ? null : $data['valeur']);

        $modifies = Specialite::whereIn('id', $data['ids'])->update([$data['champ'] => $valeur]);

        return response()->json(['modifies' => $modifies]);
    }

    /** @return array<string, mixed> */
    private function valide(Request $request, ?Specialite $specialite = null): array
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:50', 'unique:specialites,code'.($specialite ? ','.$specialite->id : '')],
            'nom' => ['required', 'string', 'max:255'],
            'section_id' => ['nullable', 'integer', 'exists:sections,id'],
            'cycle' => ['nullable', 'string', 'max:50'],
            'actif' => ['nullable', 'boolean'],
            'ordre' => ['nullable', 'integer', 'min:0', 'max:999'],
        ]);

        // Plus demandé au formulaire : une modification garde l'ordre existant.
        $data['ordre'] = $data['ordre'] ?? $specialite?->ordre ?? 0;
        $data['actif'] = $data['actif'] ?? true;

        return $data;
    }
}
