<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Traits\AccessiblesClasses;
use App\Models\Classe;
use App\Models\ClasseDiscipline;
use App\Models\Discipline;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Matières d'une classe sous l'ancien système (classique) : les disciplines
 * qu'elle suit, avec leur coefficient et l'enseignant chargé. Équivalent
 * classique de la maquette APC (voir MaquetteClasseController).
 */
class ClasseDisciplineController extends Controller
{
    use AccessiblesClasses;

    /** GET /api/classes/{classe}/matieres */
    public function show(Request $request, Classe $classe)
    {
        $this->assertPeutAccederClasse($request->user(), $classe->id);

        return response()->json($this->charge($classe));
    }

    /**
     * POST /api/classes/{classe}/matieres/initialiser
     *
     * Reprend les disciplines de la spécialité de la classe (coefficient par
     * défaut = celui de la discipline). Rejouable : n'ajoute que ce qui manque,
     * ne touche pas aux coefficients/enseignants déjà saisis.
     */
    public function initialiser(Request $request, Classe $classe)
    {
        $this->assertPeutAccederClasse($request->user(), $classe->id);

        $classe->load('specialiteApc');
        $disciplines = $classe->specialiteApc
            ? $classe->specialiteApc->disciplines()->get()
            : collect();

        if ($disciplines->isEmpty()) {
            $message = 'Aucune discipline rattachée à la spécialité de la classe.';

            return response()->json(['message' => $message, 'errors' => ['classe' => [$message]]], 422);
        }

        DB::transaction(function () use ($classe, $disciplines): void {
            $ordre = (int) ($classe->matieres()->max('ordre') ?? 0);
            foreach ($disciplines as $discipline) {
                ClasseDiscipline::firstOrCreate(
                    ['classe_id' => $classe->id, 'discipline_id' => $discipline->id],
                    ['coefficient' => 1, 'ordre' => ++$ordre],
                );
            }
        });

        return response()->json($this->charge($classe));
    }

    /**
     * PUT /api/classes/{classe}/matieres
     *
     * Remplace la liste des matières de la classe par celle envoyée : les
     * disciplines absentes de la liste sont retirées, les autres créées ou mises
     * à jour (coefficient, enseignant, ordre).
     */
    public function update(Request $request, Classe $classe)
    {
        $this->assertPeutAccederClasse($request->user(), $classe->id);

        $data = $request->validate([
            'lignes' => ['present', 'array'],
            'lignes.*.discipline_id' => ['required', 'integer', 'distinct', 'exists:disciplines,id'],
            'lignes.*.coefficient' => ['required', 'numeric', 'min:0.5', 'max:20'],
            'lignes.*.enseignant_id' => ['nullable', 'integer', 'exists:enseignants,id'],
            'lignes.*.ordre' => ['nullable', 'integer', 'min:0', 'max:999'],
        ]);

        $lignes = $data['lignes'];
        $gardees = array_column($lignes, 'discipline_id');

        DB::transaction(function () use ($classe, $lignes, $gardees): void {
            // Retirer les matières qui ne sont plus dans la liste.
            $classe->matieres()
                ->when($gardees !== [], fn ($q) => $q->whereNotIn('discipline_id', $gardees))
                ->delete();

            foreach ($lignes as $i => $ligne) {
                ClasseDiscipline::updateOrCreate(
                    ['classe_id' => $classe->id, 'discipline_id' => $ligne['discipline_id']],
                    [
                        'coefficient' => (float) $ligne['coefficient'],
                        'enseignant_id' => $ligne['enseignant_id'] ?? null,
                        'ordre' => $ligne['ordre'] ?? $i,
                    ],
                );
            }
        });

        return response()->json($this->charge($classe));
    }

    /** @return array<string, mixed> */
    private function charge(Classe $classe): array
    {
        $classe->load(['specialiteApc:id,code,nom']);

        $lignes = $classe->matieres()
            ->with(['discipline:id,code,nom', 'enseignant:id,nom'])
            ->orderBy('ordre')->orderBy('id')->get();

        return [
            'classe' => [
                'id' => $classe->id,
                'code' => $classe->code,
                'nom' => $classe->nom,
                'niveau' => $classe->niveau,
                'systeme_notation' => $classe->systeme_notation,
                'specialite' => $classe->specialiteApc,
            ],
            'lignes' => $lignes->map(fn (ClasseDiscipline $l) => [
                'discipline_id' => $l->discipline_id,
                'code' => $l->discipline?->code,
                'nom' => $l->discipline?->nom,
                'coefficient' => $l->coefficient,
                'enseignant_id' => $l->enseignant_id,
                'enseignant' => $l->enseignant?->nom,
                'ordre' => $l->ordre,
            ])->all(),
            // Catalogue complet des disciplines pour le sélecteur « ajouter une matière ».
            'disciplines' => Discipline::orderBy('nom')->get(['id', 'code', 'nom']),
            'total_coefficient' => round((float) $lignes->sum('coefficient'), 1),
        ];
    }
}
