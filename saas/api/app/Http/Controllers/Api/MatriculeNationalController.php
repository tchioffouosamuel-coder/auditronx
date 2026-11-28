<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\MatriculeNational;
use Illuminate\Http\Request;

/**
 * Aide à la saisie du matricule national d'un élève (§bulletins APC) : le
 * code de l'établissement au registre national, et la recherche d'un élève
 * dans ce registre par son nom.
 *
 * Le contrôleur ne décide jamais du matricule : il propose des candidats,
 * l'utilisateur en choisit un, et c'est la mise à jour de l'élève
 * (EleveController) qui l'enregistre. Deux homonymes dans la même classe
 * existent, et aucune heuristique ne vaut l'œil d'un censeur.
 */
class MatriculeNationalController extends Controller
{
    public function __construct(private readonly MatriculeNational $registre) {}

    /** GET /api/matricule-national/parametres */
    public function parametres()
    {
        return response()->json(['code_etablissement' => $this->registre->codeEtablissement()]);
    }

    /**
     * PUT /api/matricule-national/parametres
     *
     * Le code peut être vidé : un établissement qui ne figure pas au registre
     * désactive ainsi la recherche plutôt que de la laisser répondre à côté.
     */
    public function definirParametres(Request $request)
    {
        $data = $request->validate([
            'code_etablissement' => ['present', 'nullable', 'string', 'max:50'],
        ]);

        return response()->json([
            'code_etablissement' => $this->registre->definirCodeEtablissement((string) $data['code_etablissement']),
        ]);
    }

    /**
     * GET /api/matricule-national/recherche?nom=
     *
     * Le code manquant est une erreur de configuration, pas une recherche
     * sans résultat : le dire explicitement évite de chercher du côté du nom
     * saisi pendant que c'est l'écran Configuration qu'il faut ouvrir.
     */
    public function rechercher(Request $request)
    {
        $data = $request->validate([
            'nom' => ['required', 'string', 'min:2', 'max:255'],
        ]);

        if ($this->registre->codeEtablissement() === '') {
            return response()->json([
                'message' => "Le code de l'établissement au registre national n'est pas renseigné (Configuration › Matricule national).",
            ], 422);
        }

        return response()->json(['resultats' => $this->registre->rechercher($data['nom'])]);
    }
}
