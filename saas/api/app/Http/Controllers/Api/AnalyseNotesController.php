<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Classe;
use App\Services\AnalyseNotes;
use App\Services\AnneeScolaire;
use App\Services\BaremeApc;
use App\Services\BaremeClassique;
use App\Services\PerimetreEncadrement;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * GET /api/stats/notes?grouper_par=enseignant,matiere&trimestre=1&…
 *
 * Croisement libre des notes (voir AnalyseNotes), limité au périmètre du compte.
 */
class AnalyseNotesController extends Controller
{
    public function __invoke(Request $request)
    {
        $trimestres = max(BaremeApc::nombreTrimestres(), BaremeClassique::nombreTrimestres());
        $v = $request->validate([
            'grouper_par' => ['required', 'string', 'max:100'],
            'mesure' => ['nullable', Rule::in(['notes', 'moyennes_generales'])],
            'annee' => ['nullable', 'string', 'max:'.AnneeScolaire::LONGUEUR_MAX],
            'trimestre' => ['nullable', 'integer', "between:1,$trimestres"],
            'sequence' => ['nullable', 'integer', 'between:1,'.BaremeClassique::nombreSequences()],
            'classe_id' => ['nullable', 'integer'],
            'enseignant_id' => ['nullable', 'integer'],
            'matiere' => ['nullable', 'string', 'max:100'],
            'eleve' => ['nullable', 'string', 'max:100'],
            'niveau' => ['nullable', 'string', 'max:50'],
            'sexe' => ['nullable', Rule::in(['F', 'M'])],
            'systeme' => ['nullable', Rule::in([Classe::SYSTEME_APC, Classe::SYSTEME_CLASSIQUE])],
            'minimum' => ['nullable', 'integer', 'min:1'],
            'tri' => ['nullable', Rule::in(AnalyseNotes::TRIS)],
            'ordre' => ['nullable', Rule::in(['asc', 'desc'])],
            'limite' => ['nullable', 'integer', 'between:1,200'],
        ]);

        $dimensions = array_values(array_unique(array_filter(array_map('trim', explode(',', $v['grouper_par'])))));
        $inconnues = array_diff($dimensions, AnalyseNotes::DIMENSIONS);
        if ($dimensions === [] || $inconnues !== [] || count($dimensions) > 4) {
            throw ValidationException::withMessages([
                'grouper_par' => 'De 1 à 4 dimensions parmi : '.implode(', ', AnalyseNotes::DIMENSIONS).'.',
            ]);
        }

        $filtres = array_intersect_key($v, array_flip([
            'trimestre', 'sequence', 'classe_id', 'enseignant_id', 'matiere', 'eleve', 'niveau', 'sexe', 'systeme',
        ]));
        if (($v['mesure'] ?? null) === 'moyennes_generales' && AnalyseNotes::incompatibles($dimensions, $filtres)) {
            throw ValidationException::withMessages([
                'mesure' => 'Une moyenne générale mêle toutes les matières : utiliser mesure=notes pour une matière ou un enseignant.',
            ]);
        }

        return response()->json(AnalyseNotes::calculer(
            AnneeScolaire::normalise($v['annee'] ?? null) ?? AnneeScolaire::courante(),
            $dimensions,
            $filtres,
            array_filter(array_intersect_key($v, array_flip(['mesure', 'tri', 'ordre', 'limite', 'minimum'])), fn ($x) => $x !== null),
            PerimetreEncadrement::classeIds($request->user()),
        ));
    }
}
