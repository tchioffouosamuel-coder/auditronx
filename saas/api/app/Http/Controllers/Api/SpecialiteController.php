<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Departement;
use App\Models\Specialite;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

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

    /**
     * POST /api/specialites/{specialite}/transformer-en-departement
     *
     * Convertit l'entité entière en département (groupe de matières
     * transversales) : crée le département de mêmes code/nom/section, lui
     * transfère les matières de la spécialité, puis supprime la spécialité.
     *
     * Refusé si la spécialité porte des classes ou un référentiel (modules) :
     * un département n'en a pas, la conversion serait destructrice. Détachez
     * d'abord les classes et videz le référentiel.
     */
    public function transformerEnDepartement(Specialite $specialite)
    {
        $classes = $specialite->classes()->count();
        $modules = $specialite->modules()->count();

        if ($classes > 0 || $modules > 0) {
            $blocages = [];
            if ($classes > 0) {
                $blocages[] = "{$classes} classe(s)";
            }
            if ($modules > 0) {
                $blocages[] = "{$modules} module(s) de référentiel";
            }

            throw ValidationException::withMessages([
                'specialite' => 'Impossible : un département n\'a ni classe ni référentiel. Cette spécialité porte '
                    .implode(' et ', $blocages).'. Détachez-les avant de convertir.',
            ]);
        }

        $departement = DB::transaction(function () use ($specialite) {
            $departement = Departement::create([
                'code' => $specialite->code,
                'nom' => $specialite->nom,
                'section_id' => $specialite->section_id,
                'actif' => $specialite->actif,
                'ordre' => $specialite->ordre,
            ]);

            $departement->disciplines()->sync($specialite->disciplines()->pluck('disciplines.id'));
            $specialite->delete();

            return $departement;
        });

        return response()->json($departement->load('section:id,code,nom'), 201);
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
