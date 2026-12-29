<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Traits\AccessiblesClasses;
use App\Models\Classe;
use App\Models\ClasseDiscipline;
use App\Models\ClasseModule;
use App\Models\Enseignant;
use App\Models\Module;
use App\Models\NoteModule;
use App\Models\User;
use App\Services\AnneeScolaire;
use App\Services\BaremeApc;
use App\Services\MaquetteClasse;
use App\Services\PerimetreEncadrement;
use App\Services\SaisieNotes;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Attribution des modules aux enseignants, classe par classe.
 *
 * L'attribution vit sur la ligne de maquette (`classe_module.enseignant_id`)
 * et sert à deux choses : les initiales de la colonne « SIGN » du bulletin, et
 * le périmètre de saisie — un enseignant ne voit et ne note que les modules
 * qui lui sont attribués (voir PerimetreNotes).
 *
 * Un écran à part de la maquette : la maquette se fait une fois, au début de
 * l'année, par le censeur ; les attributions bougent en cours d'année (un
 * collègue muté, une suppléance), et elles se consultent aussi par
 * enseignant, ce que la maquette ne montre pas.
 */
class AttributionModuleController extends Controller
{
    use AccessiblesClasses;

    /**
     * GET /api/attributions?classe_id=
     *
     * Sans classe : l'état des attributions de chaque classe, pour repérer
     * celles où il reste des modules sans enseignant. Avec : les modules de la
     * classe et leur enseignant.
     */
    public function index(Request $request)
    {
        $request->validate(['classe_id' => ['nullable', 'integer', 'exists:classes,id']]);

        if ($request->filled('classe_id')) {
            $classe = Classe::findOrFail($request->integer('classe_id'));
            $this->assertPeutAccederClasse($request->user(), $classe->id);

            return response()->json($this->classe($classe));
        }

        // Périmètre d'accréditation : un rôle restreint ne voit l'état des
        // attributions que de ses classes. `null` = accès total (toutes).
        $classeIds = PerimetreEncadrement::classeIds($request->user());

        $comptes = ClasseModule::query()
            ->when($classeIds !== null, fn ($q) => $q->whereIn('classe_id', $classeIds))
            ->selectRaw('classe_id, count(*) as modules, count(enseignant_id) as attribues')
            ->groupBy('classe_id')
            ->get()
            ->keyBy('classe_id');

        // Les classes classiques n'ont pas de modules : leur unité d'attribution
        // est la matière (pivot classe_discipline).
        $comptesMatieres = ClasseDiscipline::query()
            ->when($classeIds !== null, fn ($q) => $q->whereIn('classe_id', $classeIds))
            ->selectRaw('classe_id, count(*) as matieres, count(enseignant_id) as attribues')
            ->groupBy('classe_id')
            ->get()
            ->keyBy('classe_id');

        $classes = Classe::with('specialiteApc:id,code,nom')
            ->when($classeIds !== null, fn ($q) => $q->whereIn('id', $classeIds))
            ->orderBy('nom')->get()
            ->map(function (Classe $classe) use ($comptes, $comptesMatieres) {
                $classique = $classe->systeme_notation === Classe::SYSTEME_CLASSIQUE;
                $total = $classique
                    ? (int) ($comptesMatieres[$classe->id]->matieres ?? 0)
                    : (int) ($comptes[$classe->id]->modules ?? 0);
                $attribues = $classique
                    ? (int) ($comptesMatieres[$classe->id]->attribues ?? 0)
                    : (int) ($comptes[$classe->id]->attribues ?? 0);

                return [
                    ...$this->resumeClasse($classe),
                    'modules' => $total,
                    'attribues' => $attribues,
                    'obstacle' => $classique || $total > 0 ? null : MaquetteClasse::obstacle($classe),
                ];
            });

        return response()->json(['classes' => $classes->values()]);
    }

    /**
     * GET /api/attributions/enseignants
     *
     * Les mêmes attributions, lues par enseignant : la charge de chacun, et
     * de quoi répondre à « qui enseigne quoi, où ».
     */
    public function enseignants(Request $request)
    {
        // Périmètre d'accréditation : un rôle restreint ne voit les charges que
        // sur ses classes. `null` = accès total (toutes).
        $classeIds = PerimetreEncadrement::classeIds($request->user());

        $lignes = ClasseModule::with(['module:id,code,intitule', 'classe:id,code,nom'])
            ->whereNotNull('enseignant_id')
            ->when($classeIds !== null, fn ($q) => $q->whereIn('classe_id', $classeIds))
            ->get()
            ->groupBy('enseignant_id');

        // Les matières des classes classiques, lues par enseignant comme les modules.
        $matieres = ClasseDiscipline::with(['discipline:id,code,nom', 'classe:id,code,nom'])
            ->whereNotNull('enseignant_id')
            ->when($classeIds !== null, fn ($q) => $q->whereIn('classe_id', $classeIds))
            ->get()
            ->groupBy('enseignant_id');

        // Rôle restreint : on ne liste que les enseignants ayant au moins une
        // charge dans le périmètre — un enseignant sans module ni matière sur
        // ses classes n'a rien à y montrer, et son nom n'a pas à y figurer.
        // (L'affectation, elle, pioche dans /personnel.)
        $idsEnPerimetre = $lignes->keys()->merge($matieres->keys())->unique();

        $enseignants = Enseignant::when($classeIds !== null, fn ($q) => $q->whereIn('id', $idsEnPerimetre))
            ->orderBy('nom')->get(['id', 'nom', 'matricule', 'fonction'])
            ->map(fn (Enseignant $enseignant) => [
                'id' => $enseignant->id,
                'nom' => $enseignant->nom,
                'matricule' => $enseignant->matricule,
                'fonction' => $enseignant->fonction,
                'modules' => ($lignes[$enseignant->id] ?? collect())
                    ->map(fn (ClasseModule $ligne) => [
                        'classe_module_id' => (string) $ligne->id,
                        'classe_id' => $ligne->classe_id,
                        'classe_code' => $ligne->classe?->code,
                        'classe_nom' => $ligne->classe?->nom,
                        'code' => $ligne->module?->code,
                        'intitule' => $ligne->module?->intitule,
                        'credit' => $ligne->credit,
                        'volume_horaire' => $ligne->volume_horaire,
                    ])
                    ->concat(($matieres[$enseignant->id] ?? collect())
                        ->map(fn (ClasseDiscipline $ligne) => [
                            'classe_module_id' => 'mat-'.$ligne->id,
                            'classe_id' => $ligne->classe_id,
                            'classe_code' => $ligne->classe?->code,
                            'classe_nom' => $ligne->classe?->nom,
                            'code' => $ligne->discipline?->code,
                            'intitule' => $ligne->discipline?->nom,
                            'credit' => null,
                            'volume_horaire' => null,
                        ]))
                    ->sortBy(fn (array $m) => ($m['classe_code'] ?? '').'|'.($m['code'] ?? ''))
                    ->values(),
            ]);

        return response()->json([
            'enseignants' => $enseignants->values(),
            // Compteur limité au périmètre : un rôle restreint ne compte que
            // les modules/matières non attribués de ses propres classes.
            'non_attribues' => ClasseModule::whereNull('enseignant_id')
                ->when($classeIds !== null, fn ($q) => $q->whereIn('classe_id', $classeIds))->count()
                + ClasseDiscipline::whereNull('enseignant_id')
                    ->when($classeIds !== null, fn ($q) => $q->whereIn('classe_id', $classeIds))->count(),
        ]);
    }

    /**
     * PUT /api/attributions
     *
     * `{attributions: [{classe_module_id, enseignant_id|null}]}`. Ne touche
     * que l'enseignant : crédits, heures et programmation restent ceux de la
     * maquette, alors que la route de la maquette réécrit toute la ligne.
     */
    public function update(Request $request)
    {
        $data = $request->validate([
            'attributions' => ['required', 'array', 'min:1'],
            'attributions.*.classe_module_id' => ['required', 'integer', 'distinct', 'exists:classe_module,id'],
            'attributions.*.enseignant_id' => ['nullable', 'integer', 'exists:enseignants,id'],
        ]);

        // Périmètre d'accréditation : on ne réattribue que des modules de
        // classes du périmètre. Vérifié avant toute écriture.
        $classesTouchees = ClasseModule::whereIn('id', array_column($data['attributions'], 'classe_module_id'))
            ->distinct()->pluck('classe_id');
        foreach ($classesTouchees as $classeId) {
            $this->assertPeutAccederClasse($request->user(), (int) $classeId);
        }

        $modifiees = DB::transaction(function () use ($data): int {
            $modifiees = 0;

            foreach ($data['attributions'] as $attribution) {
                $ligne = ClasseModule::findOrFail($attribution['classe_module_id']);
                $ligne->enseignant_id = $attribution['enseignant_id'] ?? null;

                if ($ligne->isDirty('enseignant_id')) {
                    $ligne->save();
                    $modifiees++;
                }
            }

            return $modifiees;
        });

        $classes = ClasseModule::whereIn('id', array_column($data['attributions'], 'classe_module_id'))
            ->distinct()->pluck('classe_id');

        return response()->json([
            'modifiees' => $modifiees,
            // Le cas courant — l'écran d'une classe — reçoit sa classe à jour.
            ...($classes->count() === 1 ? $this->classe(Classe::findOrFail($classes->first())) : []),
        ]);
    }

    /**
     * GET /api/mes-modules?trimestre=&annee=
     *
     * L'espace de l'enseignant : ses modules, classe par classe. Avec un
     * trimestre, chaque module porte son avancement — combien d'élèves ont
     * leur note trimestrielle complète.
     */
    public function mesModules(Request $request)
    {
        $request->validate([
            'trimestre' => ['nullable', 'integer', 'between:1,'.BaremeApc::nombreTrimestres()],
            'annee' => ['nullable', 'string', 'max:'.AnneeScolaire::LONGUEUR_MAX],
        ]);

        $principal = $request->user();
        $enseignantId = match (true) {
            $principal instanceof Enseignant => $principal->id,
            $principal instanceof User => $principal->enseignant_id,
            default => null,
        };

        abort_if($enseignantId === null, 403, 'Aucune fiche enseignant liée à ce compte.');

        $annee = AnneeScolaire::normalise($request->string('annee')->toString()) ?? AnneeScolaire::courante();
        $trimestre = $request->filled('trimestre') ? $request->integer('trimestre') : null;

        $lignes = ClasseModule::with(['module', 'classe.specialiteApc:id,code,nom'])
            ->where('enseignant_id', $enseignantId)
            ->get();

        $completes = $trimestre === null ? collect() : NoteModule::query()
            ->whereIn('classe_module_id', $lignes->pluck('id'))
            ->where('trimestre', $trimestre)
            ->whereNotNull('note_finale')
            ->selectRaw('classe_module_id, count(*) as total')
            ->groupBy('classe_module_id')
            ->pluck('total', 'classe_module_id');

        $classes = $lignes->groupBy('classe_id')
            ->map(function ($lignesClasse) use ($annee, $trimestre, $completes) {
                $classe = $lignesClasse->first()->classe;
                $effectif = SaisieNotes::inscriptions($classe, $annee)->count();

                return [
                    'classe' => $this->resumeClasse($classe),
                    'effectif' => $effectif,
                    'modules' => $lignesClasse
                        ->sortBy(fn (ClasseModule $ligne) => sprintf('%02d-%04d-%s', Module::rangBloc($ligne->module?->bloc), $ligne->ordre, $ligne->module?->code ?? ''))
                        ->map(fn (ClasseModule $ligne) => [
                            'classe_module_id' => $ligne->id,
                            'code' => $ligne->module?->code,
                            'intitule' => $ligne->module?->intitule,
                            'bloc_libelle' => Module::libelleBloc($ligne->module?->bloc),
                            'credit' => $ligne->credit,
                            'trimestres' => $ligne->trimestresProgrammes(),
                            'programme' => $trimestre === null ? null : $ligne->estProgrammeAu($trimestre),
                            'saisies' => $trimestre === null ? null : (int) ($completes[$ligne->id] ?? 0),
                            'attendus' => $effectif,
                        ])->values(),
                ];
            })
            ->sortBy(fn (array $groupe) => $groupe['classe']['nom'])
            ->values();

        return response()->json([
            'annee_scolaire' => $annee,
            'trimestre' => $trimestre,
            'nombre_trimestres' => BaremeApc::nombreTrimestres(),
            'classes' => $classes,
        ]);
    }

    /** @return array<string, mixed> */
    private function classe(Classe $classe): array
    {
        $classe->loadMissing('specialiteApc:id,code,nom');

        return [
            'classe' => $this->resumeClasse($classe),
            'obstacle' => MaquetteClasse::obstacle($classe),
            'nombre_trimestres' => BaremeApc::nombreTrimestres(),
            'lignes' => MaquetteClasse::lignes($classe)->map(fn (ClasseModule $ligne) => [
                'classe_module_id' => $ligne->id,
                'module_id' => $ligne->module_id,
                'code' => $ligne->module?->code,
                'intitule' => $ligne->module?->intitule,
                'bloc' => $ligne->module?->bloc,
                'bloc_libelle' => Module::libelleBloc($ligne->module?->bloc),
                'credit' => $ligne->credit,
                'volume_horaire' => $ligne->volume_horaire,
                'trimestres' => $ligne->trimestresProgrammes(),
                'enseignant_id' => $ligne->enseignant_id,
                'enseignant' => $ligne->enseignant?->nom,
            ])->values()->all(),
        ];
    }

    /** @return array<string, mixed> */
    private function resumeClasse(?Classe $classe): array
    {
        if ($classe === null) {
            throw ValidationException::withMessages(['classe' => 'Classe introuvable.']);
        }

        return [
            'id' => $classe->id,
            'code' => $classe->code,
            'nom' => $classe->nom,
            'niveau' => $classe->niveau,
            'systeme_notation' => $classe->systeme_notation,
            'specialite' => $classe->specialiteApc?->only(['id', 'code', 'nom']),
        ];
    }
}
