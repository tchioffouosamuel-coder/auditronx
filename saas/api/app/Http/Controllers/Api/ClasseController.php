<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Traits\AccessiblesClasses;
use App\Models\Classe;
use App\Models\Eleve;
use App\Models\Inscription;
use App\Models\Specialite;
use App\Services\AnneeScolaire;
use App\Services\MaquetteClasse;
use Illuminate\Http\Request;

class ClasseController extends Controller
{
    use AccessiblesClasses;

    public function index(Request $request)
    {
        return response()->json(
            $this->classesAccessibles($request->user())
                ->with('specialiteApc:id,code,nom', 'examen:id,nom,code,cycle,organe')
                ->withCount(['maquette', 'inscriptions as inscrits_count' => fn ($q) => $q
                    ->where('annee_scolaire', AnneeScolaire::courante())
                    ->where('actif', true)])
                ->orderBy('nom')->paginate(50)
                ->through(fn (Classe $classe) => $classe->append('cycle'))
        );
    }

    /**
     * GET /api/classes/effectifs?annee=
     *
     * Les effectifs par classe pour une année (la courante par défaut) :
     * filles, garçons et total, comptés sur les inscriptions actives, dont les
     * redoublants. Alimente les tuiles de classes de la page Élèves et le
     * tableau des effectifs. Un élève sans sexe renseigné ne compte que dans
     * les totaux.
     */
    public function effectifs(Request $request)
    {
        $annee = AnneeScolaire::normalise($request->query('annee')) ?? AnneeScolaire::courante();

        // Comptes par classe, sexe et statut, en une requête : une boucle de N
        // requêtes sur un établissement à cinquante classes se verrait.
        $comptes = Inscription::query()
            ->where('inscriptions.annee_scolaire', $annee)
            ->where('inscriptions.actif', true)
            ->join('eleves', 'eleves.id', '=', 'inscriptions.eleve_id')
            ->selectRaw('inscriptions.classe_id, inscriptions.statut, eleves.sexe, count(*) as n')
            ->groupBy('inscriptions.classe_id', 'inscriptions.statut', 'eleves.sexe')
            ->get();

        // La spécialité (et sa section) permettent de filtrer les tuiles par
        // section / spécialité / cycle côté web. `specialiteApc` porte le
        // rattachement structuré ; `specialite` (texte) sert de repli pour les
        // classes antérieures au référentiel APC.
        $classes = $this->classesAccessibles($request->user())
            ->with('specialiteApc.section:id,nom,systeme_id', 'specialiteApc.section.systeme:id,nom')
            ->orderBy('nom')
            ->get(['id', 'code', 'nom', 'niveau', 'specialite', 'specialite_id']);

        return response()->json([
            'annee' => $annee,
            'classes' => $classes->map(function (Classe $classe) use ($comptes) {
                $parClasse = $comptes->where('classe_id', $classe->id);
                $redoublants = $parClasse->where('statut', Inscription::STATUT_REDOUBLANT);

                return [
                    'id' => $classe->id,
                    'code' => $classe->code,
                    'nom' => $classe->nom,
                    'niveau' => $classe->niveau,
                    'cycle' => $classe->cycle,
                    'specialite' => $classe->specialiteApc?->nom ?? ($classe->specialite ?: null),
                    'specialite_code' => $classe->specialiteApc?->code,
                    'section' => $classe->specialiteApc?->section?->nom,
                    'systeme' => $classe->specialiteApc?->section?->systeme?->nom,
                    'filles' => (int) $parClasse->where('sexe', Eleve::SEXE_FEMININ)->sum('n'),
                    'garcons' => (int) $parClasse->where('sexe', Eleve::SEXE_MASCULIN)->sum('n'),
                    'total' => (int) $parClasse->sum('n'),
                    'redoublants_filles' => (int) $redoublants->where('sexe', Eleve::SEXE_FEMININ)->sum('n'),
                    'redoublants_garcons' => (int) $redoublants->where('sexe', Eleve::SEXE_MASCULIN)->sum('n'),
                    'redoublants' => (int) $redoublants->sum('n'),
                ];
            })->all(),
        ]);
    }

    public function store(Request $request)
    {
        $data = $this->valide($request);
        $classe = Classe::create($data);
        $maquette = MaquetteClasse::rattacherAutomatiquement($classe);

        return response()->json(
            $classe->load('specialiteApc:id,code,nom', 'examen:id,nom,code,cycle,organe')->loadCount('maquette')->setAttribute('maquette_initialisee', $maquette),
            201
        );
    }

    public function show(Request $request, Classe $classe)
    {
        $this->assertPeutAccederClasse($request->user(), $classe->id);

        return response()->json($classe->load('specialiteApc:id,code,nom', 'examen:id,nom,code,cycle,organe'));
    }

    public function update(Request $request, Classe $classe)
    {
        $this->assertPeutAccederClasse($request->user(), $classe->id);

        $classe->update($this->valide($request, modification: true));

        // Une spécialité ou un niveau qui arrive sur une classe sans maquette
        // lui donne ses modules ; une maquette existante n'est pas touchée.
        $maquette = $classe->wasChanged(['specialite_id', 'niveau'])
            ? MaquetteClasse::rattacherAutomatiquement($classe)
            : null;

        return response()->json(
            $classe->load('specialiteApc:id,code,nom', 'examen:id,nom,code,cycle,organe')->loadCount('maquette')->setAttribute('maquette_initialisee', $maquette)
        );
    }

    public function destroy(Request $request, Classe $classe)
    {
        $this->assertPeutAccederClasse($request->user(), $classe->id);

        $classe->delete();

        return response()->json(status: 204);
    }

    /**
     * POST /api/classes/bulk-delete — supprime plusieurs classes.
     *
     * Même geste que la suppression unitaire, répété : une classe encore liée
     * (inscriptions, emploi du temps, maquette) est refusée par la base,
     * exactement comme en suppression ligne à ligne.
     */
    public function bulkDelete(Request $request)
    {
        $data = $request->validate([
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['integer', 'exists:classes,id'],
        ]);

        // Périmètre d'accréditation : on ne supprime que des classes du
        // périmètre (voir AccessiblesClasses).
        foreach ($data['ids'] as $id) {
            $this->assertPeutAccederClasse($request->user(), (int) $id);
        }

        $supprimes = Classe::whereIn('id', $data['ids'])->delete();

        return response()->json(['supprimes' => $supprimes]);
    }

    /**
     * POST /api/classes/bulk-update — pose la même valeur d'une colonne sur une
     * sélection de classes.
     *
     * Volontairement limité à l'option (métier), seule colonne qu'un lot de
     * classes peut légitimement partager. Le niveau et la spécialité restent à
     * l'édition ligne à ligne : ce sont eux qui rattachent la maquette APC
     * (`MaquetteClasse::rattacherAutomatiquement`), et les poser en masse
     * déclencherait ce rattachement classe par classe — un effet de bord qui
     * n'a pas sa place dans un « définir une valeur commune ».
     */
    public function bulkUpdate(Request $request)
    {
        $champs = [
            'option' => ['nullable', 'string', 'max:255'],
        ];

        $data = $request->validate([
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['integer', 'exists:classes,id'],
            'champ' => ['required', 'string', \Illuminate\Validation\Rule::in(array_keys($champs))],
            'valeur' => array_merge(['present'], $champs[$request->input('champ')] ?? []),
        ]);

        // Périmètre d'accréditation : on ne modifie que des classes du périmètre.
        foreach ($data['ids'] as $id) {
            $this->assertPeutAccederClasse($request->user(), (int) $id);
        }

        $valeur = $data['valeur'] === '' ? null : $data['valeur'];
        $modifies = Classe::whereIn('id', $data['ids'])->update([$data['champ'] => $valeur]);

        return response()->json(['modifies' => $modifies]);
    }

    /**
     * Règles communes à la création et à la modification.
     *
     * La colonne texte `specialite` est tenue en miroir du code de la
     * spécialité rattachée : elle reste lue par des écrans et des exports
     * antérieurs au référentiel APC, et les laisser diverger produirait deux
     * spécialités différentes pour une même classe selon l'endroit où on la
     * regarde. Une classe sans rattachement garde le texte saisi à la main.
     *
     * @return array<string, mixed>
     */
    /**
     * POST /api/classes/assigner-examen — affecte le même examen (ou aucun) à
     * plusieurs classes d'un coup. `examen_id` null retire l'examen et le
     * drapeau « classe d'examen ».
     */
    public function assignerExamen(Request $request)
    {
        $data = $request->validate([
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['integer', 'exists:classes,id'],
            'examen_id' => ['nullable', 'integer', 'exists:examens,id'],
        ]);

        $modifies = Classe::whereIn('id', $data['ids'])->update([
            'examen_id' => $data['examen_id'] ?? null,
            'est_classe_examen' => ! empty($data['examen_id']),
        ]);

        return response()->json(['modifies' => $modifies]);
    }

    private function valide(Request $request, bool $modification = false): array
    {
        $presence = $modification ? 'sometimes' : 'required';
        $classeId = $request->route('classe')?->id;

        // Un <select> Oui/Non envoie '', '0' ou '1' : on normalise en booléen
        // avant la règle `boolean` (qui rejetterait '').
        if ($request->has('est_classe_examen')) {
            $request->merge(['est_classe_examen' => $request->boolean('est_classe_examen')]);
        }

        $data = $request->validate([
            'nom' => [$presence, 'string', 'max:255'],
            'code' => [$presence, 'string', 'max:50', 'unique:classes,code'.($classeId ? ','.$classeId : '')],
            'niveau' => ['nullable', 'string', 'max:50'],
            'option' => ['nullable', 'string', 'max:255'],
            'specialite' => ['nullable', 'string', 'max:255'],
            'specialite_id' => ['nullable', 'integer', 'exists:specialites,id'],
            'effectif' => ['nullable', 'integer', 'min:0'],
            'systeme_notation' => ['nullable', \Illuminate\Validation\Rule::in(Classe::SYSTEMES)],
            // Classe d'examen : porte un code imprimé sur les photos d'examen.
            'est_classe_examen' => ['sometimes', 'boolean'],
            'examen_id' => ['nullable', 'integer', 'exists:examens,id'],
        ]);

        if (array_key_exists('specialite_id', $data) && $data['specialite_id'] !== null) {
            $data['specialite'] = Specialite::whereKey($data['specialite_id'])->value('code') ?? ($data['specialite'] ?? null);
        }

        return $data;
    }

    /**
     * GET /api/classes/systemes-notation — le système de notation de chaque
     * classe (apc / classique), pour l'écran de configuration.
     */
    public function systemesNotation(Request $request)
    {
        $classes = $this->classesAccessibles($request->user())
            ->orderBy('niveau')->orderBy('nom')
            ->get(['id', 'nom', 'code', 'niveau', 'systeme_notation']);

        return response()->json($classes);
    }

    /**
     * PUT /api/classes/systemes-notation — pose le système de chaque classe en
     * lot. `{ classes: [ { id, systeme_notation } ] }`.
     */
    public function definirSystemesNotation(Request $request)
    {
        $data = $request->validate([
            'classes' => ['required', 'array', 'min:1'],
            'classes.*.id' => ['required', 'integer', 'exists:classes,id'],
            'classes.*.systeme_notation' => ['required', \Illuminate\Validation\Rule::in(Classe::SYSTEMES)],
        ]);

        foreach ($data['classes'] as $ligne) {
            $this->assertPeutAccederClasse($request->user(), (int) $ligne['id']);
            Classe::whereKey($ligne['id'])->update(['systeme_notation' => $ligne['systeme_notation']]);
        }

        return response()->json(['modifies' => count($data['classes'])]);
    }
}
