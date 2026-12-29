<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Central\NationalSchool;
use App\Models\Eleve;
use App\Models\Inscription;
use App\Services\AnneeScolaire;
use App\Services\MatriculeNational;
use App\Services\PerimetreEncadrement;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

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
            // Recherche « dans un autre établissement » : le code du registre
            // national choisi dans la liste (national_schools). Absent, on
            // cherche dans l'établissement courant (code réglé).
            'code_etablissement' => ['nullable', 'string', 'max:50'],
        ]);

        $codeAutre = trim((string) ($data['code_etablissement'] ?? ''));

        if ($codeAutre === '' && $this->registre->codeEtablissement() === '') {
            return response()->json([
                'message' => "Le code de l'établissement au registre national n'est pas renseigné (Configuration › Matricule national).",
            ], 422);
        }

        return response()->json([
            'resultats' => $this->registre->rechercher($data['nom'], $codeAutre !== '' ? $codeAutre : null),
        ]);
    }

    /**
     * GET /api/matricule-national/etablissements?recherche=
     *
     * Les établissements du registre national (base centrale), pour choisir
     * « un autre établissement » où chercher un matricule. Recherche par nom ou
     * par code ; liste plafonnée, c'est une aide au choix, pas un export.
     */
    public function etablissements(Request $request)
    {
        $recherche = trim($request->string('recherche')->toString());

        $ecoles = NationalSchool::query()
            ->when($recherche !== '', fn ($q) => $q->where(
                fn ($w) => $w->where('name', 'like', "%{$recherche}%")->orWhere('code', 'like', "%{$recherche}%"),
            ))
            ->orderBy('name')
            ->limit(50)
            ->get(['code', 'name']);

        return response()->json(['etablissements' => $ecoles]);
    }

    /**
     * GET /api/matricule-national/eleves?filtre=sans|doublons&q=
     *
     * Les élèves de l'année active (dans le périmètre de l'utilisateur) avec
     * leur matricule national. `filtre=sans` ne garde que ceux qui n'en ont
     * pas ; `filtre=doublons` ne garde que ceux qui en partagent un avec un
     * autre élève. Date et lieu de naissance sont inclus pour lever les
     * homonymies à l'œil.
     */
    public function index(Request $request)
    {
        $annee = AnneeScolaire::normalise($request->string('annee')->toString()) ?? AnneeScolaire::courante();
        $classeIds = PerimetreEncadrement::classeIds($request->user());
        $filtre = $request->string('filtre')->toString();

        $eleves = Eleve::query()
            ->with(['inscriptions' => fn ($q) => $q->where('annee_scolaire', $annee)->with('classe:id,code,nom')])
            ->whereDoesntHave('inscriptions', fn ($i) => $i->where('annee_scolaire', $annee)->where('actif', false))
            ->when($classeIds !== null, fn ($q) => $q->whereHas(
                'inscriptions',
                fn ($i) => $i->whereIn('classe_id', $classeIds)->where('annee_scolaire', $annee)
            ))
            ->when($filtre === 'sans', fn ($q) => $q->whereNull('matricule_national'))
            ->when($filtre === 'doublons', fn ($q) => $q->whereNotNull('matricule_national')->whereIn(
                'matricule_national',
                // Les matricules nationaux portés par au moins deux élèves.
                fn ($sub) => $sub->from('eleves')->select('matricule_national')
                    ->whereNotNull('matricule_national')
                    ->groupBy('matricule_national')
                    ->havingRaw('COUNT(*) > 1'),
            ))
            ->when($request->filled('q'), function ($q) use ($request) {
                $recherche = '%'.$request->string('q')->toString().'%';
                $q->where(fn ($w) => $w->where('nom', 'like', $recherche)
                    ->orWhere('prenoms', 'like', $recherche)
                    ->orWhere('matricule_national', 'like', $recherche));
            })
            ->orderBy('nom')
            ->orderBy('prenoms')
            ->paginate((int) $request->integer('per_page', 50));

        return response()->json($eleves->through(fn (Eleve $e) => [
            'id' => $e->id,
            'nom_complet' => $e->nom_complet,
            'matricule_national' => $e->matricule_national,
            'date_naissance' => $e->date_naissance?->format('Y-m-d'),
            'lieu_naissance' => $e->lieu_naissance,
            'classe' => $e->inscriptions->first()?->classe?->code,
        ]));
    }

    /**
     * PUT /api/matricule-national/eleves/{eleve}
     *
     * Fixe (depuis un résultat de recherche) ou efface (valeur vide, action de
     * suppression des doublons) le matricule national d'un élève, sans toucher
     * au reste de la fiche. Respecte le périmètre et l'unicité du matricule.
     */
    public function majEleve(Request $request, Eleve $eleve)
    {
        $classeIds = PerimetreEncadrement::classeIds($request->user());
        if ($classeIds !== null && ! Inscription::where('eleve_id', $eleve->id)->whereIn('classe_id', $classeIds)->exists()) {
            abort(403, 'Cet élève est hors de votre périmètre.');
        }

        $data = $request->validate([
            'matricule_national' => [
                'present', 'nullable', 'string', 'max:50',
                Rule::unique('eleves', 'matricule_national')->ignore($eleve->id),
            ],
        ]);

        $eleve->update(['matricule_national' => $data['matricule_national'] ?: null]);

        return response()->json(['id' => $eleve->id, 'matricule_national' => $eleve->matricule_national]);
    }

    /**
     * POST /api/matricule-national/import
     *
     * Attribue des matricules nationaux, chaque élève étant désigné par sa
     * fiche (`eleve_id`). Sans `appliquer`, rien n'est écrit : la réponse dit ce
     * qui changerait. Une case vide n'efface jamais un matricule, et un numéro
     * déjà porté par un autre élève est refusé.
     */
    public function importer(Request $request)
    {
        $data = $request->validate([
            'lignes' => ['required', 'array', 'min:1', 'max:5000'],
            'lignes.*.eleve_id' => ['required', 'integer'],
            'lignes.*.matricule_national' => ['nullable', 'string', 'max:50'],
            'appliquer' => ['sometimes', 'boolean'],
        ]);

        $lignes = collect($data['lignes'])
            ->map(fn (array $l) => [
                'eleve_id' => (int) $l['eleve_id'],
                'national' => trim((string) ($l['matricule_national'] ?? '')),
            ])
            ->filter(fn (array $l) => $l['national'] !== '');

        $classeIds = PerimetreEncadrement::classeIds($request->user());
        $eleves = Eleve::whereIn('id', $lignes->pluck('eleve_id'))
            ->when($classeIds !== null, fn ($q) => $q->whereIn(
                'id',
                Inscription::whereIn('classe_id', $classeIds)->select('eleve_id')
            ))
            ->get()
            ->keyBy('id');
        $porteurs = Eleve::whereIn('matricule_national', $lignes->pluck('national'))->get()->groupBy('matricule_national');
        $repetes = $lignes->countBy('national');

        $changements = [];
        $refus = [];
        $inchanges = 0;

        foreach ($lignes as $ligne) {
            $eleve = $eleves->get($ligne['eleve_id']);
            $autre = $eleve
                ? $porteurs->get($ligne['national'])?->first(fn (Eleve $e) => $e->id !== $eleve->id)
                : null;

            if ($eleve?->matricule_national === $ligne['national']) {
                $inchanges++;

                continue;
            }

            $motif = match (true) {
                $eleve === null => 'Élève introuvable',
                $repetes[$ligne['national']] > 1 => 'Matricule national présent plusieurs fois dans le fichier',
                $autre !== null => "Déjà attribué à {$autre->nom_complet}",
                default => null,
            };

            if ($motif !== null) {
                $refus[] = ['eleve_id' => $ligne['eleve_id'], 'nom_complet' => $eleve?->nom_complet, 'nouveau' => $ligne['national'], 'motif' => $motif];

                continue;
            }

            $changements[] = [
                'eleve_id' => $eleve->id,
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
                    $eleves[$c['eleve_id']]->update(['matricule_national' => $c['nouveau']]);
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
