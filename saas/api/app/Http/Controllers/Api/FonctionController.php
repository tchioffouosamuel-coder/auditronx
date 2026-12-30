<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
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
