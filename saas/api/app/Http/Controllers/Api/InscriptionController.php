<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Bulletin;
use App\Models\BulletinClassique;
use App\Models\Inscription;
use App\Services\AnneeScolaire;
use App\Support\PerimetreEleves;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Inscriptions : qui est dans quelle classe, pour quelle année, avec quel
 * statut.
 *
 * Séparées des élèves parce qu'elles changent chaque année alors que
 * l'identité ne change pas, et parce que ce sont elles — et non les élèves —
 * que les notes et les bulletins désignent.
 */
class InscriptionController extends Controller
{
    public function index(Request $request)
    {
        $classeIds = PerimetreEleves::classeIds($request->user());

        $inscriptions = Inscription::with(['eleve', 'classe:id,code,nom'])
            ->when($classeIds !== null, fn ($q) => $q->whereIn('classe_id', $classeIds))
            ->when($request->filled('classe_id'), fn ($q) => $q->where('classe_id', $request->integer('classe_id')))
            ->when($request->filled('annee'), fn ($q) => $q->where(
                'annee_scolaire',
                AnneeScolaire::normalise($request->string('annee')->toString())
            ))
            ->when($request->filled('statut'), fn ($q) => $q->where('statut', $request->string('statut')->toString()))
            ->when($request->boolean('actives'), fn ($q) => $q->where('actif', true))
            ->orderBy('annee_scolaire', 'desc')
            ->paginate(50);

        return response()->json($inscriptions);
    }

    public function store(Request $request)
    {
        $data = $this->valide($request);

        return response()->json(
            Inscription::create($data)->load(['eleve', 'classe:id,code,nom']),
            201
        );
    }

    public function show(Request $request, Inscription $inscription)
    {
        $classeIds = PerimetreEleves::classeIds($request->user());
        abort_unless(
            $classeIds === null || in_array((int) $inscription->classe_id, $classeIds, true),
            403,
            "Cette inscription n'est pas dans votre périmètre.",
        );

        return response()->json($inscription->load(['eleve', 'classe:id,code,nom']));
    }

    public function update(Request $request, Inscription $inscription)
    {
        $inscription->update($this->valide($request, $inscription));

        return response()->json($inscription->load(['eleve', 'classe:id,code,nom']));
    }

    public function destroy(Inscription $inscription)
    {
        $this->refuserSiBulletins([$inscription->id]);
        $inscription->delete();

        return response()->json(status: 204);
    }

    /**
     * Un bulletin retient son inscription (`restrictOnDelete`) : le dire
     * plutôt que laisser la base répondre par une erreur 500.
     *
     * @param  int[]  $ids
     */
    private function refuserSiBulletins(array $ids): void
    {
        $retenues = Bulletin::whereIn('inscription_id', $ids)->pluck('inscription_id')
            ->merge(BulletinClassique::whereIn('inscription_id', $ids)->pluck('inscription_id'))
            ->unique()->count();

        abort_if($retenues > 0, 422, "{$retenues} inscription(s) ont déjà un bulletin et ne peuvent pas être supprimées.");
    }

    /** POST /api/inscriptions/bulk-delete — supprime plusieurs inscriptions. */
    public function bulkDelete(Request $request)
    {
        $data = $request->validate([
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['integer', 'exists:inscriptions,id'],
        ]);

        $this->refuserSiBulletins($data['ids']);
        $supprimes = Inscription::whereIn('id', $data['ids'])->delete();

        return response()->json(['supprimes' => $supprimes]);
    }

    /**
     * POST /api/inscriptions/bulk-update — déplace une sélection vers une même
     * classe, ou pose le même statut. L'élève et l'année ne bougent pas : ils
     * forment la clé (une inscription par élève et par année), et les changer
     * en lot risquerait des doublons — on le laisse à l'édition ligne à ligne.
     */
    public function bulkUpdate(Request $request)
    {
        $champs = [
            'classe_id' => ['required', 'integer', 'exists:classes,id'],
            'statut' => ['required', Rule::in(array_keys(Inscription::LIBELLES_STATUTS))],
        ];

        $data = $request->validate([
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['integer', 'exists:inscriptions,id'],
            'champ' => ['required', 'string', Rule::in(array_keys($champs))],
            'valeur' => array_merge(['present'], $champs[$request->input('champ')] ?? []),
        ]);

        $modifies = Inscription::whereIn('id', $data['ids'])
            ->update([$data['champ'] => $data['valeur']]);

        return response()->json(['modifies' => $modifies]);
    }

    /** @return array<string, mixed> */
    private function valide(Request $request, ?Inscription $inscription = null): array
    {
        $data = $request->validate([
            'eleve_id' => ['required', 'integer', 'exists:eleves,id'],
            'classe_id' => ['required', 'integer', 'exists:classes,id'],
            'annee_scolaire' => ['nullable', 'string', 'max:'.AnneeScolaire::LONGUEUR_MAX],
            'statut' => ['nullable', Rule::in(array_keys(Inscription::LIBELLES_STATUTS))],
            'actif' => ['nullable', 'boolean'],
        ]);

        $data['annee_scolaire'] = AnneeScolaire::normalise($data['annee_scolaire'] ?? null)
            ?? AnneeScolaire::courante();
        $data['statut'] = $data['statut'] ?? Inscription::STATUT_REGULIER;
        $data['actif'] = $data['actif'] ?? true;

        /*
         * Un élève n'a qu'une inscription par année : changer de classe en
         * cours d'année modifie l'inscription, il n'y en a pas deux. La règle
         * `unique` est posée ici plutôt que dans la validation déclarative
         * parce qu'elle porte sur un couple dont l'un des membres vient
         * d'être normalisé.
         */
        $doublon = Inscription::where('eleve_id', $data['eleve_id'])
            ->where('annee_scolaire', $data['annee_scolaire'])
            ->when($inscription !== null, fn ($q) => $q->whereKeyNot($inscription->id))
            ->exists();

        if ($doublon) {
            throw ValidationException::withMessages([
                'eleve_id' => "Cet élève a déjà une inscription pour l'année {$data['annee_scolaire']}.",
            ]);
        }

        return $data;
    }
}
