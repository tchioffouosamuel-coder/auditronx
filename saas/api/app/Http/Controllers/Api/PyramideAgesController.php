<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Traits\AccessiblesClasses;
use App\Models\Eleve;
use App\Models\Inscription;
use App\Services\AnneeScolaire;
use Illuminate\Http\Request;

/**
 * GET /api/eleves/pyramide-ages?annee= — élèves inscrits par âge et par sexe.
 *
 * L'âge est l'écart entre l'année de la rentrée et l'année de naissance : la
 * règle de l'ancien logiciel, qui ne dépend ni du jour de la consultation ni
 * du mois de naissance.
 */
class PyramideAgesController extends Controller
{
    use AccessiblesClasses;

    /** Hors de ces bornes, la date de naissance est une erreur de saisie. */
    private const AGE_MIN = 5;

    private const AGE_MAX = 50;

    public function __invoke(Request $request)
    {
        $annee = AnneeScolaire::normalise($request->string('annee')->toString()) ?? AnneeScolaire::courante();
        $rentree = (int) $annee;

        $classes = $this->classesAccessibles($request->user())
            ->with('specialiteApc.section:id,nom,systeme_id', 'specialiteApc.section.systeme:id,nom')
            ->orderBy('nom')
            ->get(['id', 'code', 'nom', 'niveau', 'specialite', 'specialite_id'])
            ->keyBy('id');

        $comptes = [];
        $aVerifier = [];

        $inscriptions = Inscription::query()
            ->where('annee_scolaire', $annee)
            ->where('actif', true)
            ->whereIn('classe_id', $classes->keys())
            ->with('eleve:id,nom,prenoms,sexe,date_naissance')
            ->get(['id', 'eleve_id', 'classe_id']);

        foreach ($inscriptions as $inscription) {
            $eleve = $inscription->eleve;
            $age = $eleve->date_naissance ? $rentree - $eleve->date_naissance->year : null;

            $motif = match (true) {
                $age === null => 'Date de naissance manquante',
                $age < self::AGE_MIN || $age > self::AGE_MAX => 'Date de naissance incohérente',
                ! in_array($eleve->sexe, Eleve::SEXES, true) => 'Sexe non renseigné',
                default => null,
            };

            if ($motif !== null) {
                $aVerifier[] = [
                    'eleve_id' => $eleve->id,
                    'nom_complet' => $eleve->nom_complet,
                    'classe_id' => $inscription->classe_id,
                    'date_naissance' => $eleve->date_naissance?->toDateString(),
                    'motif' => $motif,
                ];

                continue;
            }

            $cle = "{$inscription->classe_id}|{$age}";
            $comptes[$cle] ??= ['classe_id' => $inscription->classe_id, 'age' => $age, 'garcons' => 0, 'filles' => 0];
            $comptes[$cle][$eleve->sexe === Eleve::SEXE_MASCULIN ? 'garcons' : 'filles']++;
        }

        return response()->json([
            'annee' => $annee,
            'classes' => $classes->map(fn ($classe) => [
                'id' => $classe->id,
                'nom' => $classe->nom ?: $classe->code,
                'niveau' => $classe->niveau,
                'cycle' => $classe->cycle,
                'specialite' => $classe->specialiteApc?->nom ?? ($classe->specialite ?: null),
                'systeme' => $classe->specialiteApc?->section?->systeme?->nom,
            ])->values(),
            'comptes' => array_values($comptes),
            'a_verifier' => $aVerifier,
        ]);
    }
}
