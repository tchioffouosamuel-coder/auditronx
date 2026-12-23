<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Accreditation;
use Illuminate\Http\Request;

/**
 * Contrôle d'accès par rôle (§4.2) : gestion des accréditations.
 *
 * La portée se décrit désormais par **accès total**, par **spécialités** (rôle
 * pédagogique : animateur / censeur) et/ou par **classes** (rôle disciplinaire :
 * surveillant général). L'ancien `groupe` texte reste accepté le temps de la
 * transition (voir PerimetreEncadrement, mode dual).
 */
class AccreditationController extends Controller
{
    public function index()
    {
        return response()->json(
            Accreditation::with(['specialites:id,code,nom', 'classes:id,code,nom'])->orderBy('label')->get()
        );
    }

    public function store(Request $request)
    {
        $data = $this->valide($request);
        $accreditation = Accreditation::create($data);
        $this->synchroniserPortee($request, $accreditation);

        return response()->json($accreditation->load(['specialites:id,code,nom', 'classes:id,code,nom']), 201);
    }

    public function show(Accreditation $accreditation)
    {
        return response()->json($accreditation->load(['specialites:id,code,nom', 'classes:id,code,nom']));
    }

    public function update(Request $request, Accreditation $accreditation)
    {
        abort_if($accreditation->systeme, 403, 'Accréditation système : non modifiable.');

        $accreditation->update($this->valide($request, modification: true));
        $this->synchroniserPortee($request, $accreditation);

        return response()->json($accreditation->load(['specialites:id,code,nom', 'classes:id,code,nom']));
    }

    public function destroy(Accreditation $accreditation)
    {
        abort_if($accreditation->systeme, 403, 'Accréditation système : non supprimable.');

        $accreditation->delete();

        return response()->json(status: 204);
    }

    /** @return array<string, mixed> */
    private function valide(Request $request, bool $modification = false): array
    {
        $presence = $modification ? 'sometimes' : 'required';

        return $request->validate([
            'label' => [$presence, 'string', 'max:255'],
            'acces_total' => ['sometimes', 'boolean'],
            // `groupe`/`niveau` : hérités, conservés le temps de la transition.
            'groupe' => ['nullable', 'string', 'max:255'],
            'niveau' => ['nullable', 'integer', 'between:1,4'],
            'exclut_administration' => ['sometimes', 'boolean'],
            'acces_technique' => ['sometimes', 'boolean'],
        ]);
    }

    /** Synchronise les pivots spécialités / classes quand ils sont fournis. */
    private function synchroniserPortee(Request $request, Accreditation $accreditation): void
    {
        $request->validate([
            'specialites' => ['sometimes', 'array'],
            'specialites.*' => ['integer', 'exists:specialites,id'],
            'classes' => ['sometimes', 'array'],
            'classes.*' => ['integer', 'exists:classes,id'],
        ]);

        if ($request->has('specialites')) {
            $accreditation->specialites()->sync($request->input('specialites', []));
        }

        if ($request->has('classes')) {
            $accreditation->classes()->sync($request->input('classes', []));
        }
    }
}
