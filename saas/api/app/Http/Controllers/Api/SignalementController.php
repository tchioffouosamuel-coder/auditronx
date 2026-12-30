<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Traits\AccessibleEnseignants;
use App\Models\Signalement;
use App\Models\User;
use Illuminate\Http\Request;

/** Signalements & justificatifs (§4.2). */
class SignalementController extends Controller
{
    use AccessibleEnseignants;

    public function index(Request $request)
    {
        $query = Signalement::with('enseignant')
            ->when($request->query('enseignant_id'), fn ($q, $v) => $q->where('enseignant_id', $v));

        // Périmètre d'accréditation : un compte backoffice ne voit que les
        // signalements des enseignants de son périmètre.
        if ($request->user() instanceof User) {
            $query->whereIn('enseignant_id', $this->enseignantsAccessibles($request->user())->select('id'));
        }

        return response()->json($query->orderByDesc('date')->paginate(30));
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'enseignant_id' => ['required', 'exists:enseignants,id'],
            'date' => ['required', 'date'],
            'motif' => ['required', 'string', 'max:255'],
            'duree_jours' => ['nullable', 'integer', 'min:1'],
        ]);

        $this->assertPerimetre($request, [$data['enseignant_id']]);

        return response()->json(Signalement::create($data), 201);
    }

    /**
     * Les enseignants visés sont-ils tous dans le périmètre de l'auteur ? Un
     * compte backoffice ne signale ni ne corrige que les enseignants qu'il
     * encadre ; sans ce contrôle, l'id d'enseignant d'une requête permettait
     * d'atteindre n'importe quelle fiche hors périmètre.
     *
     * @param  array<int, int|string>  $enseignantIds
     */
    private function assertPerimetre(Request $request, array $enseignantIds): void
    {
        $user = $request->user();

        if (! $user instanceof User) {
            return;
        }

        $ids = array_values(array_unique(array_map('intval', $enseignantIds)));
        $accessibles = $this->enseignantsAccessibles($user)->whereIn('id', $ids)->pluck('id')->all();

        abort_unless(
            count($accessibles) === count($ids),
            403,
            'Un ou plusieurs enseignants sont hors de votre périmètre.',
        );
    }

    /** Création multiple/globale (§4.2) : mêmes motif/date/durée pour plusieurs enseignants. */
    public function storeBulk(Request $request)
    {
        $data = $request->validate([
            'enseignant_ids' => ['required', 'array', 'min:1'],
            'enseignant_ids.*' => ['exists:enseignants,id'],
            'date' => ['required', 'date'],
            'motif' => ['required', 'string', 'max:255'],
            'duree_jours' => ['nullable', 'integer', 'min:1'],
        ]);

        $this->assertPerimetre($request, $data['enseignant_ids']);

        $signalements = collect($data['enseignant_ids'])->map(fn ($id) => Signalement::create([
            'enseignant_id' => $id,
            'date' => $data['date'],
            'motif' => $data['motif'],
            'duree_jours' => $data['duree_jours'] ?? 1,
        ]));

        return response()->json($signalements, 201);
    }

    public function show(Request $request, Signalement $signalement)
    {
        $this->assertPerimetre($request, [$signalement->enseignant_id]);

        return response()->json($signalement->load('enseignant'));
    }

    public function update(Request $request, Signalement $signalement)
    {
        $this->assertPerimetre($request, [$signalement->enseignant_id]);

        $data = $request->validate([
            'date' => ['sometimes', 'date'],
            'motif' => ['sometimes', 'string', 'max:255'],
            'duree_jours' => ['nullable', 'integer', 'min:1'],
        ]);

        $signalement->update($data);

        return response()->json($signalement);
    }

    public function destroy(Request $request, Signalement $signalement)
    {
        $this->assertPerimetre($request, [$signalement->enseignant_id]);

        $signalement->delete();

        return response()->json(status: 204);
    }

    /** POST /api/signalements/bulk-delete — supprime plusieurs signalements. */
    public function bulkDelete(Request $request)
    {
        $data = $request->validate([
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['integer', 'exists:signalements,id'],
        ]);

        $this->assertPerimetre($request, Signalement::whereIn('id', $data['ids'])->pluck('enseignant_id')->all());

        $supprimes = Signalement::whereIn('id', $data['ids'])->delete();

        return response()->json(['supprimes' => $supprimes]);
    }

    /**
     * POST /api/signalements/bulk-update — pose la même valeur d'une colonne
     * sur une sélection (motif, durée). L'enseignant et la date restent propres
     * à chaque signalement : hors liste blanche.
     */
    public function bulkUpdate(Request $request)
    {
        $champs = [
            'motif' => ['required', 'string', 'max:255'],
            'duree_jours' => ['required', 'integer', 'min:1'],
        ];

        $data = $request->validate([
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['integer', 'exists:signalements,id'],
            'champ' => ['required', 'string', \Illuminate\Validation\Rule::in(array_keys($champs))],
            'valeur' => array_merge(['present'], $champs[$request->input('champ')] ?? []),
        ]);

        $this->assertPerimetre($request, Signalement::whereIn('id', $data['ids'])->pluck('enseignant_id')->all());

        $modifies = Signalement::whereIn('id', $data['ids'])
            ->update([$data['champ'] => $data['valeur']]);

        return response()->json(['modifies' => $modifies]);
    }
}
