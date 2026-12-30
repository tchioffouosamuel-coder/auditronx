<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Accreditation;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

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
            Accreditation::with(['specialites:id,code,nom', 'classes:id,code,nom', 'departements:id,code,nom'])->orderBy('label')->get()
        );
    }

    public function store(Request $request)
    {
        $data = $this->valide($request);
        $accreditation = Accreditation::create($data);
        $this->synchroniserPortee($request, $accreditation);

        return response()->json($accreditation->load(['specialites:id,code,nom', 'classes:id,code,nom', 'departements:id,code,nom']), 201);
    }

    public function show(Accreditation $accreditation)
    {
        return response()->json($accreditation->load(['specialites:id,code,nom', 'classes:id,code,nom', 'departements:id,code,nom']));
    }

    public function update(Request $request, Accreditation $accreditation)
    {
        abort_if($accreditation->systeme, 403, 'Accréditation système : non modifiable.');

        $accreditation->update($this->valide($request, modification: true));
        $this->synchroniserPortee($request, $accreditation);

        return response()->json($accreditation->load(['specialites:id,code,nom', 'classes:id,code,nom', 'departements:id,code,nom']));
    }

    public function destroy(Accreditation $accreditation)
    {
        abort_if($accreditation->systeme, 403, 'Accréditation système : non supprimable.');
        $this->refuserSiUtilisees(collect([$accreditation]));

        $accreditation->delete();

        return response()->json(status: 204);
    }

    /** POST /api/accreditations/bulk-delete — tout ou rien. */
    public function bulkDelete(Request $request)
    {
        $data = $request->validate([
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['integer', 'exists:accreditations,id'],
        ]);

        $accreditations = $this->selection($data['ids']);
        $this->refuserSiUtilisees($accreditations);

        $supprimes = Accreditation::whereIn('id', $accreditations->pluck('id'))->delete();

        return response()->json(['supprimes' => $supprimes]);
    }

    /**
     * POST /api/accreditations/bulk-update — pose la même valeur sur plusieurs
     * accréditations. Pour `specialites` et `classes`, la liste envoyée
     * remplace celle de chaque accréditation (liste vide : tout retirer).
     */
    public function bulkUpdate(Request $request)
    {
        $booleens = ['acces_total', 'exclut_administration', 'acces_technique', 'gere_scolarite'];
        $listes = ['specialites', 'classes', 'departements'];
        $champ = $request->input('champ');

        $regles = [
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['integer', 'exists:accreditations,id'],
            'champ' => ['required', 'string', Rule::in([...$booleens, ...$listes])],
        ];
        if (in_array($champ, $listes, true)) {
            $regles['valeur'] = ['present', 'nullable', 'array'];
            $regles['valeur.*'] = ['integer', "exists:{$champ},id"];
        } else {
            $regles['valeur'] = ['required', 'boolean'];
        }
        $data = $request->validate($regles, ['valeur.required' => 'Choisissez Oui ou Non.']);

        $accreditations = $this->selection($data['ids']);

        DB::transaction(function () use ($accreditations, $data, $champ, $listes, $request) {
            foreach ($accreditations as $accreditation) {
                in_array($champ, $listes, true)
                    ? $accreditation->{$champ}()->sync($data['valeur'] ?? [])
                    : $accreditation->update([$champ => $data['valeur']]);
            }

            // Une case cochée de trop ne doit pas fermer cet écran à la
            // personne qui l'utilise : elle ne pourrait plus revenir en arrière.
            $sienne = $request->user()->accreditation()->first();
            abort_if(
                $sienne && ! $sienne->administreLesAcces(),
                422,
                "Cette modification vous retirerait la gestion des accès : décochez votre propre accréditation (« {$sienne?->label} »).",
            );
        });

        return response()->json(['modifies' => $accreditations->count()]);
    }

    /** @return Collection<int, Accreditation> */
    private function selection(array $ids): Collection
    {
        $accreditations = Accreditation::whereIn('id', $ids)->orderBy('label')->get();
        abort_if($accreditations->contains('systeme', true), 403, 'Accréditation système : non modifiable.');

        return $accreditations;
    }

    /**
     * Un compte dont l'accréditation disparaît se retrouve sans accréditation,
     * ce qui vaut accès total : on refuse tant que des comptes l'utilisent.
     */
    private function refuserSiUtilisees(Collection $accreditations): void
    {
        $utilisees = $accreditations->filter(fn (Accreditation $a) => $a->users()->exists());

        abort_if(
            $utilisees->isNotEmpty(),
            422,
            'Suppression refusée : des comptes utilisent encore '.$utilisees->pluck('label')->map(fn ($l) => "« {$l} »")->implode(', ')
                .'. Donnez-leur d’abord une autre accréditation.',
        );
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
            // Scolarité : décoché pour un rôle purement pédagogique (section
            // « Générale »), qui ne crée ni classe ni élève.
            'gere_scolarite' => ['sometimes', 'boolean'],
        ]);
    }

    /** Synchronise les pivots spécialités / classes / départements quand ils sont fournis. */
    private function synchroniserPortee(Request $request, Accreditation $accreditation): void
    {
        $request->validate([
            'specialites' => ['sometimes', 'array'],
            'specialites.*' => ['integer', 'exists:specialites,id'],
            'classes' => ['sometimes', 'array'],
            'classes.*' => ['integer', 'exists:classes,id'],
            'departements' => ['sometimes', 'array'],
            'departements.*' => ['integer', 'exists:departements,id'],
        ]);

        if ($request->has('specialites')) {
            $accreditation->specialites()->sync($request->input('specialites', []));
        }

        if ($request->has('classes')) {
            $accreditation->classes()->sync($request->input('classes', []));
        }

        if ($request->has('departements')) {
            $accreditation->departements()->sync($request->input('departements', []));
        }
    }
}
