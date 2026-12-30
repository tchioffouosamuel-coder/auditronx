<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Enseignant;
use App\Models\Fonction;
use App\Services\ReferentielPersonnel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** Référentiel des fonctions du personnel (Configuration → Fonctions). */
class FonctionController extends Controller
{
    public function index()
    {
        return response()->json(
            Fonction::withCount('enseignants')
                // Seul le titre du chef a besoin de ses occupants (carte « Chef actuel »).
                ->orderBy('niveau')->orderBy('nom')->get()
                ->each(fn (Fonction $f) => $f->est_chef
                    ? $f->setAttribute('occupants', $f->enseignants()->orderBy('nom')->pluck('nom'))
                    : null)
        );
    }

    public function store(Request $request)
    {
        return response()->json(Fonction::create($this->valide($request)), 201);
    }

    public function update(Request $request, Fonction $fonction)
    {
        $fonction->update($this->valide($request, $fonction));

        return response()->json($fonction);
    }

    public function destroy(Fonction $fonction)
    {
        abort_if($fonction->est_chef, 422, 'Ce titre est celui du chef d’établissement : désignez-en un autre avant de le supprimer.');

        $porteurs = $fonction->enseignants()->count();
        abort_if($porteurs > 0, 422, "{$porteurs} membre(s) du personnel occupent cette fonction : changez-la d’abord sur leurs fiches.");

        $fonction->delete();

        return response()->json(status: 204);
    }

    /**
     * GET /api/fonctions/{fonction}/personnel — qui porte cette fonction.
     * Liste du personnel occupant le titre (clic sur une ligne du référentiel).
     */
    public function personnel(Fonction $fonction)
    {
        return response()->json([
            'fonction' => $fonction->only(['id', 'code', 'nom', 'nom_en', 'famille', 'niveau', 'est_chef']),
            'personnel' => $fonction->enseignants()
                ->orderBy('nom')
                ->get(['id', 'nom', 'matricule', 'fonction_id', 'section_id', 'section', 'specialite_id'])
                ->load('specialite:id,code,nom'),
        ]);
    }

    /**
     * POST /api/fonctions/bulk-delete — supprime plusieurs fonctions.
     *
     * Mêmes gardes que la suppression unitaire : ni le titre du chef, ni une
     * fonction encore portée par du personnel.
     */
    public function bulkDelete(Request $request)
    {
        $data = $request->validate([
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['integer', 'exists:fonctions,id'],
        ]);

        $fonctions = Fonction::whereIn('id', $data['ids'])->withCount('enseignants')->get();

        $chef = $fonctions->firstWhere('est_chef', true);
        abort_if($chef !== null, 422, 'La sélection contient le titre du chef d’établissement : désignez-en un autre avant de le supprimer.');

        $portees = $fonctions->filter(fn (Fonction $f) => $f->enseignants_count > 0);
        abort_if(
            $portees->isNotEmpty(),
            422,
            'Certaines fonctions sont encore portées par du personnel ('
                .$portees->map(fn (Fonction $f) => "{$f->nom} : {$f->enseignants_count}")->join(', ')
                .'). Changez-les sur les fiches, ou fusionnez-les dans une autre fonction.',
        );

        $supprimes = Fonction::whereIn('id', $data['ids'])->delete();

        return response()->json(['supprimes' => $supprimes]);
    }

    /** POST /api/fonctions/bulk-update — pose la même valeur d'une colonne sur une sélection. */
    public function bulkUpdate(Request $request)
    {
        $champs = [
            'famille' => ['required', Rule::in(Fonction::FAMILLES)],
            'niveau' => ['required', 'integer', 'min:1', 'max:99'],
            'administrative' => ['required', 'boolean'],
        ];

        $data = $request->validate([
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['integer', 'exists:fonctions,id'],
            'champ' => ['required', 'string', Rule::in(array_keys($champs))],
            'valeur' => $champs[$request->input('champ')] ?? ['required'],
        ]);

        $valeur = $data['champ'] === 'administrative' ? $request->boolean('valeur') : $data['valeur'];
        $modifies = Fonction::whereIn('id', $data['ids'])->update([$data['champ'] => $valeur]);

        return response()->json(['modifies' => $modifies]);
    }

    /**
     * POST /api/fonctions/fusionner — fusionne des fonctions dans une cible.
     *
     * Tout le personnel des fonctions sources est reporté sur la fonction cible,
     * puis les sources sont supprimées. Le titre du chef d'établissement ne peut
     * pas être une source (il doit rester) : s'il est concerné, c'est la cible.
     */
    public function fusionner(Request $request)
    {
        $data = $request->validate([
            'cible_id' => ['required', 'integer', 'exists:fonctions,id'],
            'source_ids' => ['required', 'array', 'min:1'],
            'source_ids.*' => ['integer', 'exists:fonctions,id', 'different:cible_id'],
        ]);

        $cible = Fonction::findOrFail($data['cible_id']);
        $sources = Fonction::whereIn('id', $data['source_ids'])->whereKeyNot($cible->id)->get();

        $chef = $sources->firstWhere('est_chef', true);
        abort_if(
            $chef !== null,
            422,
            "« {$chef?->nom} » est le titre du chef d’établissement : choisissez-le comme fonction cible, il ne peut pas être fusionné dans une autre.",
        );

        $deplaces = DB::transaction(function () use ($sources, $cible) {
            $n = 0;
            foreach ($sources as $source) {
                $n += Enseignant::withTrashed()
                    ->where('fonction_id', $source->id)
                    ->update(['fonction_id' => $cible->id, 'fonction' => $cible->nom]);
                $source->delete();
            }

            return $n;
        });

        return response()->json([
            'cible' => $cible->nom,
            'fusionnees' => $sources->count(),
            'personnel_deplace' => $deplaces,
        ]);
    }

    /** PATCH /api/fonctions/{fonction}/chef — désigne le titre du chef d'établissement (un seul). */
    public function designerChef(Fonction $fonction)
    {
        DB::transaction(function () use ($fonction) {
            Fonction::whereKeyNot($fonction->id)->update(['est_chef' => false]);
            $fonction->update(['est_chef' => true]);
        });

        return response()->json($fonction);
    }

    /** @return array<string, mixed> */
    private function valide(Request $request, ?Fonction $fonction = null): array
    {
        $data = $request->validate([
            'nom' => ['required', 'string', 'max:255', function ($attribut, $valeur, $echec) use ($fonction) {
                $cle = ReferentielPersonnel::normaliser($valeur);
                $doublon = Fonction::when($fonction, fn ($q) => $q->whereKeyNot($fonction->id))->pluck('nom')
                    ->contains(fn ($nom) => ReferentielPersonnel::normaliser($nom) === $cle);
                if ($doublon) {
                    $echec('Cette fonction existe déjà.');
                }
            }],
            'nom_en' => ['nullable', 'string', 'max:255'],
            'famille' => ['nullable', Rule::in(Fonction::FAMILLES)],
            'niveau' => ['nullable', 'integer', 'min:1', 'max:99'],
            'administrative' => ['nullable', 'boolean'],
        ]);

        $data['famille'] ??= $fonction?->famille ?? 'Autre';
        $data['niveau'] ??= $fonction?->niveau ?? 5;
        $data['administrative'] ??= $fonction?->administrative ?? false;

        return $data;
    }
}
