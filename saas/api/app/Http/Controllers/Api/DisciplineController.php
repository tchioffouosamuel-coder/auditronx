<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Traits\AccessiblesDisciplines;
use App\Models\Discipline;
use App\Models\User;
use App\Services\FusionDisciplines;
use Illuminate\Http\Request;

class DisciplineController extends Controller
{
    use AccessiblesDisciplines;

    public function index(Request $request)
    {
        $disciplines = $this->disciplinesAccessibles($this->auteur($request))
            ->with([
                'specialites:id,code,nom',
                'departements:id,code,nom',
                'classesEnseignees' => fn ($q) => $q
                    ->with(['classe:id,code,nom', 'enseignant:id,nom'])
                    ->orderBy('ordre'),
            ])
            ->orderBy('nom')
            ->get();

        // Chaque matière porte la liste des classes où elle est enseignée, avec
        // leur coefficient et l'enseignant chargé (colonne « Enseignée dans »).
        $disciplines->each(function (Discipline $discipline) {
            $discipline->setAttribute('classes', $discipline->classesEnseignees->map(fn ($cd) => [
                'classe_id' => $cd->classe_id,
                'classe_code' => $cd->classe?->code,
                'classe_nom' => $cd->classe?->nom,
                'coefficient' => $cd->coefficient,
                'enseignant' => $cd->enseignant?->nom,
            ])->values());
            $discipline->unsetRelation('classesEnseignees');
        });

        return response()->json($disciplines);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'nom' => ['required', 'string', 'max:255'],
            'code' => ['required', 'string', 'max:50', 'unique:disciplines,code'],
            'departement' => ['nullable', 'string', 'max:255'],
        ]);

        $this->assertPeutModifierDiscipline($this->auteurModification($request), $data['departement'] ?? null);

        $discipline = Discipline::create($data);
        $this->synchroniserSpecialites($request, $discipline);
        $this->synchroniserDepartements($request, $discipline);

        return response()->json($discipline->load('specialites:id,code,nom', 'departements:id,code,nom'), 201);
    }

    public function show(Request $request, Discipline $discipline)
    {
        abort_unless($this->peutUtiliserDiscipline($this->auteur($request), $discipline), 403);

        return response()->json($discipline->load('specialites:id,code,nom', 'departements:id,code,nom'));
    }

    /** Synchronise les spécialités qui enseignent cette matière (pivot). */
    private function synchroniserSpecialites(Request $request, Discipline $discipline): void
    {
        $request->validate([
            'specialites' => ['sometimes', 'array'],
            'specialites.*' => ['integer', 'exists:specialites,id'],
        ]);

        if ($request->has('specialites')) {
            $discipline->specialites()->sync($request->input('specialites', []));
        }
    }

    /** Synchronise les départements (groupes transversaux) de cette matière (pivot). */
    private function synchroniserDepartements(Request $request, Discipline $discipline): void
    {
        $request->validate([
            'departements' => ['sometimes', 'array'],
            'departements.*' => ['integer', 'exists:departements,id'],
        ]);

        if ($request->has('departements')) {
            $discipline->departements()->sync($request->input('departements', []));
        }
    }

    public function update(Request $request, Discipline $discipline)
    {
        $auteur = $this->auteurModification($request);

        // Les deux départements sont contrôlés : celui d'où part la discipline
        // et celui où elle atterrit. Ne vérifier que le second laisserait un
        // censeur s'approprier la matière d'une autre section ; ne vérifier
        // que le premier le laisserait s'en défaire chez le voisin.
        $this->assertPeutModifierDiscipline($auteur, $discipline->departement);

        $data = $request->validate([
            'nom' => ['sometimes', 'string', 'max:255'],
            'code' => ['sometimes', 'string', 'max:50', 'unique:disciplines,code,' . $discipline->id],
            'departement' => ['nullable', 'string', 'max:255'],
        ]);

        if (array_key_exists('departement', $data)) {
            $this->assertPeutModifierDiscipline($auteur, $data['departement']);
        }

        $discipline->update($data);
        $this->synchroniserSpecialites($request, $discipline);
        $this->synchroniserDepartements($request, $discipline);

        return response()->json($discipline->load('specialites:id,code,nom', 'departements:id,code,nom'));
    }

    public function destroy(Request $request, Discipline $discipline)
    {
        $this->assertPeutModifierDiscipline($this->auteurModification($request), $discipline->departement);

        $discipline->delete();

        return response()->json(status: 204);
    }

    /**
     * POST /api/disciplines/bulk-delete — supprime plusieurs matières.
     *
     * Chaque matière visée doit relever d'un département que l'auteur a le
     * droit de gérer : la même garde que la suppression unitaire, appliquée à
     * chaque ligne avant d'écrire quoi que ce soit.
     */
    public function bulkDelete(Request $request)
    {
        $auteur = $this->auteurModification($request);

        $data = $request->validate([
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['integer', 'exists:disciplines,id'],
        ]);

        $disciplines = Discipline::whereIn('id', $data['ids'])->get();
        foreach ($disciplines as $discipline) {
            $this->assertPeutModifierDiscipline($auteur, $discipline->departement);
        }

        $supprimes = Discipline::whereIn('id', $disciplines->pluck('id'))->delete();

        return response()->json(['supprimes' => $supprimes]);
    }

    /**
     * POST /api/disciplines/bulk-update — pose la même valeur d'une colonne sur
     * une sélection (département). Le nom et le code identifient la
     * matière : hors liste blanche.
     *
     * Le département est contrôlé des deux côtés, comme à l'édition unitaire :
     * l'auteur doit pouvoir gérer chaque matière de départ, et le département
     * d'arrivée doit lui aussi relever de son périmètre — sinon un censeur
     * s'approprierait en masse les matières d'une autre section.
     */
    public function bulkUpdate(Request $request)
    {
        $auteur = $this->auteurModification($request);

        $champs = [
            'departement' => ['nullable', 'string', 'max:255'],
        ];

        $data = $request->validate([
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['integer', 'exists:disciplines,id'],
            'champ' => ['required', 'string', \Illuminate\Validation\Rule::in(array_keys($champs))],
            'valeur' => array_merge(['present'], $champs[$request->input('champ')] ?? []),
        ]);

        $valeur = $data['valeur'] === '' ? null : $data['valeur'];

        $disciplines = Discipline::whereIn('id', $data['ids'])->get();
        foreach ($disciplines as $discipline) {
            $this->assertPeutModifierDiscipline($auteur, $discipline->departement);
        }

        if ($data['champ'] === 'departement') {
            $this->assertPeutModifierDiscipline($auteur, $valeur);
        }

        $modifies = Discipline::whereIn('id', $disciplines->pluck('id'))
            ->update([$data['champ'] => $valeur]);

        return response()->json(['modifies' => $modifies]);
    }

    /** GET /api/disciplines/fusion?conservee_id=&absorbee_id= — aperçu, sans rien écrire. */
    public function analyserFusion(Request $request)
    {
        return response()->json(FusionDisciplines::analyser(...$this->disciplinesAFusionner($request)));
    }

    /** POST /api/disciplines/fusion — la matière absorbée disparaît au profit de l'autre. */
    public function fusionner(Request $request)
    {
        [$conservee, $absorbee] = $this->disciplinesAFusionner($request);
        FusionDisciplines::fusionner($conservee, $absorbee);

        return response()->json($conservee->load('specialites:id,code,nom'));
    }

    /** @return array{0: Discipline, 1: Discipline} la matière conservée, puis l'absorbée */
    private function disciplinesAFusionner(Request $request): array
    {
        $auteur = $this->auteurModification($request);
        $data = $request->validate([
            'conservee_id' => ['required', 'integer', 'exists:disciplines,id'],
            'absorbee_id' => ['required', 'integer', 'different:conservee_id', 'exists:disciplines,id'],
        ]);

        $disciplines = [Discipline::findOrFail($data['conservee_id']), Discipline::findOrFail($data['absorbee_id'])];
        foreach ($disciplines as $discipline) {
            $this->assertPeutModifierDiscipline($auteur, $discipline->departement);
        }

        return $disciplines;
    }

    /**
     * L'app mobile enseignant consulte aussi les disciplines (cahier de texte,
     * progression) avec un token `Enseignant`, qui ne porte pas
     * d'accréditation : on la traite comme un accès en lecture non restreint,
     * les écritures étant de toute façon réservées au backoffice.
     */
    private function auteur(Request $request): User
    {
        $auteur = $request->user();

        return $auteur instanceof User ? $auteur : new User();
    }

    /**
     * Auteur d'une écriture. Réservée aux comptes backoffice : un token
     * `Enseignant` de l'app mobile ne porte aucune accréditation, donc aucun
     * périmètre, et passerait tous les contrôles de département.
     */
    private function auteurModification(Request $request): User
    {
        $auteur = $request->user();

        abort_unless($auteur instanceof User, 403, 'Réservé aux administrateurs.');

        return $auteur;
    }
}
