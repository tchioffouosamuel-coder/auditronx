<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Traits\AccessiblesClasses;
use App\Models\Inscription;
use App\Services\AnneeScolaire;
use Illuminate\Http\Request;

/**
 * GET /api/eleves/inscrits?annee= — tous les inscrits actifs d'une année, en
 * une réponse légère et non paginée, avec les classes et leurs rattachements.
 * Sert aux écrans de scolarité qui raisonnent sur l'ensemble (matricules
 * nationaux, profils spécifiques, transferts).
 */
class EleveInscritController extends Controller
{
    use AccessiblesClasses;

    public function __invoke(Request $request)
    {
        $annee = AnneeScolaire::normalise($request->string('annee')->toString()) ?? AnneeScolaire::courante();
        $classes = $this->classesPourFiltres($request->user());

        $eleves = Inscription::query()
            ->where('annee_scolaire', $annee)
            ->where('actif', true)
            ->whereIn('classe_id', $classes->pluck('id'))
            ->with('eleve:id,matricule,matricule_national,nom,prenoms,sexe,date_naissance,lieu_naissance')
            ->get(['id', 'eleve_id', 'classe_id'])
            ->map(fn (Inscription $inscription) => [
                'eleve_id' => $inscription->eleve_id,
                'inscription_id' => $inscription->id,
                'classe_id' => $inscription->classe_id,
                'nom_complet' => $inscription->eleve->nom_complet,
                'sexe' => $inscription->eleve->sexe,
                'date_naissance' => $inscription->eleve->date_naissance?->toDateString(),
                'lieu_naissance' => $inscription->eleve->lieu_naissance,
                'matricule' => $inscription->eleve->matricule,
                'matricule_national' => $inscription->eleve->matricule_national,
            ])
            ->sortBy(fn (array $eleve) => mb_strtolower($eleve['nom_complet'], 'UTF-8'))
            ->values();

        return response()->json(['annee' => $annee, 'classes' => $classes, 'eleves' => $eleves]);
    }
}
