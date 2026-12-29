<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Eleve;
use App\Models\Inscription;
use App\Services\MatriculeNational;
use App\Services\PerimetreEncadrement;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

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

    /**
     * POST /api/matricule-national/import
     *
     * Attribue des matricules nationaux, chaque élève étant désigné par son
     * matricule interne. Sans `appliquer`, rien n'est écrit : la réponse dit ce
     * qui changerait. Une case vide n'efface jamais un matricule, et un numéro
     * déjà porté par un autre élève est refusé.
     */
    public function importer(Request $request)
    {
        $data = $request->validate([
            'lignes' => ['required', 'array', 'min:1', 'max:5000'],
            'lignes.*.matricule' => ['required', 'string', 'max:50'],
            'lignes.*.matricule_national' => ['nullable', 'string', 'max:50'],
            'appliquer' => ['sometimes', 'boolean'],
        ]);

        $lignes = collect($data['lignes'])
            ->map(fn (array $l) => [
                'matricule' => trim($l['matricule']),
                'national' => trim((string) ($l['matricule_national'] ?? '')),
            ])
            ->filter(fn (array $l) => $l['national'] !== '');

        $classeIds = PerimetreEncadrement::classeIds($request->user());
        $eleves = Eleve::whereIn('matricule', $lignes->pluck('matricule'))
            ->when($classeIds !== null, fn ($q) => $q->whereIn(
                'id',
                Inscription::whereIn('classe_id', $classeIds)->select('eleve_id')
            ))
            ->get()
            ->keyBy('matricule');
        $porteurs = Eleve::whereIn('matricule_national', $lignes->pluck('national'))->get()->groupBy('matricule_national');
        $repetes = $lignes->countBy('national');

        $changements = [];
        $refus = [];
        $inchanges = 0;

        foreach ($lignes as $ligne) {
            $eleve = $eleves->get($ligne['matricule']);
            $autre = $eleve
                ? $porteurs->get($ligne['national'])?->first(fn (Eleve $e) => $e->id !== $eleve->id)
                : null;

            if ($eleve?->matricule_national === $ligne['national']) {
                $inchanges++;

                continue;
            }

            $motif = match (true) {
                $eleve === null => 'Matricule interne inconnu',
                $repetes[$ligne['national']] > 1 => 'Matricule national présent plusieurs fois dans le fichier',
                $autre !== null => "Déjà attribué à {$autre->nom_complet}",
                default => null,
            };

            if ($motif !== null) {
                $refus[] = ['matricule' => $ligne['matricule'], 'nom_complet' => $eleve?->nom_complet, 'nouveau' => $ligne['national'], 'motif' => $motif];

                continue;
            }

            $changements[] = [
                'matricule' => $ligne['matricule'],
                'nom_complet' => $eleve->nom_complet,
                'ancien' => $eleve->matricule_national,
                'nouveau' => $ligne['national'],
            ];
        }

        $appliquer = $request->boolean('appliquer');
        if ($appliquer) {
            // Par modèle, et non en masse : le journal d'audit suit les modèles.
            DB::transaction(function () use ($changements, $eleves) {
                foreach ($changements as $c) {
                    $eleves[$c['matricule']]->update(['matricule_national' => $c['nouveau']]);
                }
            });
        }

        return response()->json([
            'applique' => $appliquer,
            'changements' => $changements,
            'refus' => $refus,
            'inchanges' => $inchanges,
        ]);
    }
}
