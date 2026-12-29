<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Traits\AccessiblesClasses;
use App\Models\Bulletin;
use App\Models\Classe;
use App\Models\Eleve;
use App\Models\Inscription;
use App\Services\AnneeScolaire;
use App\Services\PerimetreEncadrement;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Élèves (§bulletins APC) : l'identité. La classe, l'année et le statut
 * passent par les inscriptions (InscriptionController).
 */
class EleveController extends Controller
{
    use AccessiblesClasses;

    public function index(Request $request)
    {
        $annee = AnneeScolaire::normalise($request->string('annee')->toString()) ?? AnneeScolaire::courante();

        // Portée disciplinaire : un surveillant général / censeur à portée
        // structurée ne voit que les élèves inscrits dans ses classes.
        $classeIds = PerimetreEncadrement::classeIds($request->user());

        $eleves = Eleve::query()
            ->with(['inscriptions' => fn ($q) => $q->where('annee_scolaire', $annee)->with('classe:id,code,nom')])
            // Un élève parti (inscription désactivée) sort des listes de l'année ;
            // on le retrouve par ses inscriptions ou par les transferts.
            ->whereDoesntHave('inscriptions', fn ($i) => $i->where('annee_scolaire', $annee)->where('actif', false))
            ->when($classeIds !== null, fn ($q) => $q->whereHas(
                'inscriptions',
                fn ($i) => $i->whereIn('classe_id', $classeIds)->where('annee_scolaire', $annee)
            ))
            ->when($request->filled('classe_id'), fn ($q) => $q->whereHas(
                'inscriptions',
                fn ($i) => $i->where('classe_id', $request->integer('classe_id'))->where('annee_scolaire', $annee)
            ))
            ->when($request->filled('q'), function ($q) use ($request) {
                $recherche = '%'.$request->string('q')->toString().'%';
                $q->where(fn ($w) => $w->where('nom', 'like', $recherche)
                    ->orWhere('prenoms', 'like', $recherche)
                    ->orWhere('matricule', 'like', $recherche));
            })
            ->orderBy('nom')
            ->orderBy('prenoms')
            ->paginate(50);

        return response()->json($eleves);
    }

    /**
     * GET /api/classes/{classe}/eleves?annee=
     *
     * La liste de classe telle que l'attendent la saisie des notes et
     * l'en-tête du bulletin.
     *
     * L'effectif est **compté sur les inscriptions actives**, et non lu dans
     * `classes.effectif` : cette dernière est une valeur saisie à la main, qui
     * se périme dès le premier départ. Un bulletin qui annonce « Effectif :
     * 28 » quand la classe en compte 26 fausse aussi le rang.
     */
    public function parClasse(Request $request, Classe $classe)
    {
        $this->assertPeutAccederClasse($request->user(), $classe->id);

        $annee = AnneeScolaire::normalise($request->string('annee')->toString()) ?? AnneeScolaire::courante();

        $inscriptions = Inscription::activesDe($classe->id, $annee)
            ->with('eleve')
            ->get()
            // Clé composée plutôt qu'un tri à plusieurs critères : `sortBy`
            // ne les enchaîne pas de façon fiable (cf. MaquetteClasse).
            ->sortBy(fn (Inscription $inscription) => mb_strtolower(
                trim(($inscription->eleve?->nom ?? '').' '.($inscription->eleve?->prenoms ?? '')),
                'UTF-8',
            ))
            ->values();

        return response()->json([
            'classe' => $classe->only(['id', 'code', 'nom', 'niveau']),
            'annee_scolaire' => $annee,
            'effectif' => $inscriptions->count(),
            'eleves' => $inscriptions->map(fn (Inscription $inscription) => [
                'inscription_id' => $inscription->id,
                'eleve_id' => $inscription->eleve_id,
                'matricule' => $inscription->eleve?->matricule,
                'matricule_national' => $inscription->eleve?->matricule_national,
                'nom_complet' => $inscription->eleve?->nom_complet,
                'sexe' => $inscription->eleve?->sexe,
                'date_naissance' => $inscription->eleve?->date_naissance?->toDateString(),
                'lieu_naissance' => $inscription->eleve?->lieu_naissance,
                'statut' => $inscription->statut,
            ])->all(),
        ]);
    }

    /** Les années scolaires pour lesquelles il existe des inscriptions — filtres des écrans. */
    public function annees()
    {
        return response()->json(
            AnneeScolaire::trier(Inscription::query()->distinct()->pluck('annee_scolaire')->all())
                ?: [AnneeScolaire::courante()]
        );
    }

    public function store(Request $request)
    {
        // Matricule interne facultatif à la saisie manuelle : la liste
        // officielle le porte à l'import, mais un ajout à la main n'a pas
        // toujours ce numéro sous la main. On en fabrique un, unique, pour
        // respecter la clé obligatoire sans l'imposer à l'écran.
        if (! $request->filled('matricule')) {
            $request->merge(['matricule' => $this->genererMatricule()]);
        }

        $eleve = Eleve::create($this->valide($request));

        // Classe facultative à la création : si elle est fournie, on inscrit
        // d'emblée l'élève pour l'année en cours. Absente, on ne crée que la
        // fiche (l'identité peut arriver avant l'affectation).
        $data = $request->validate([
            'classe_id' => ['nullable', 'integer', 'exists:classes,id'],
        ]);
        if (! empty($data['classe_id'])) {
            Inscription::create([
                'eleve_id' => $eleve->id,
                'classe_id' => $data['classe_id'],
                'annee_scolaire' => AnneeScolaire::courante(),
                'statut' => Inscription::STATUT_REGULIER,
            ]);
        }

        return response()->json($eleve, 201);
    }

    public function show(Eleve $eleve)
    {
        return response()->json($eleve->load(['inscriptions.classe:id,code,nom']));
    }

    public function update(Request $request, Eleve $eleve)
    {
        $eleve->update($this->valide($request, $eleve));

        return response()->json($eleve);
    }

    public function destroy(Eleve $eleve)
    {
        // Supprimer un élève efface tout ce qui le concerne. Les inscriptions
        // (et par cascade les notes et absences) partent avec l'élève ; seuls
        // les bulletins sont en `restrictOnDelete` (une suppression accidentelle
        // ne doit pas emporter un bulletin signé). Ici la suppression est
        // volontaire : on retire d'abord les bulletins (leurs lignes suivent en
        // cascade), puis l'élève. Le tout en transaction : rien n'est supprimé
        // à moitié si une étape échoue.
        DB::transaction(function () use ($eleve) {
            $inscriptionIds = Inscription::where('eleve_id', $eleve->id)->pluck('id');

            if ($inscriptionIds->isNotEmpty()) {
                Bulletin::whereIn('inscription_id', $inscriptionIds)->delete();
            }

            $eleve->delete();
        });

        return response()->json(status: 204);
    }

    /**
     * POST /api/eleves/transferer — inscrit une sélection d'élèves dans une
     * classe pour une année (la courante par défaut). Vaut pour un seul élève
     * comme pour un lot : c'est le même geste.
     *
     * Un élève n'a qu'une inscription par année : on la déplace si elle existe,
     * on la crée sinon. Le statut (régulier/redoublant) est conservé — un
     * transfert de classe ne rend pas quelqu'un redoublant — sauf s'il est
     * explicitement fourni.
     */
    public function transferer(Request $request)
    {
        $data = $request->validate([
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['integer', 'exists:eleves,id'],
            'classe_id' => ['required', 'integer', 'exists:classes,id'],
            'annee_scolaire' => ['nullable', 'string', 'max:'.AnneeScolaire::LONGUEUR_MAX],
            'statut' => ['nullable', Rule::in(array_keys(Inscription::LIBELLES_STATUTS))],
        ]);

        $annee = AnneeScolaire::normalise($data['annee_scolaire'] ?? null) ?? AnneeScolaire::courante();

        $transferes = 0;
        foreach ($data['ids'] as $eleveId) {
            $inscription = Inscription::firstOrNew([
                'eleve_id' => $eleveId,
                'annee_scolaire' => $annee,
            ]);
            $inscription->classe_id = $data['classe_id'];
            $inscription->actif = true;
            if (isset($data['statut'])) {
                $inscription->statut = $data['statut'];
            } elseif (! $inscription->exists) {
                $inscription->statut = Inscription::STATUT_REGULIER;
            }
            $inscription->save();
            $transferes++;
        }

        return response()->json(['transferes' => $transferes, 'annee_scolaire' => $annee]);
    }

    /** POST /api/eleves/bulk-delete — supprime plusieurs fiches élèves. */
    public function bulkDelete(Request $request)
    {
        $data = $request->validate([
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['integer', 'exists:eleves,id'],
        ]);

        $supprimes = Eleve::whereIn('id', $data['ids'])->delete();

        return response()->json(['supprimes' => $supprimes]);
    }

    /**
     * POST /api/eleves/bulk-update — pose la même valeur d'une colonne sur
     * plusieurs fiches. Volontairement limité aux champs qui peuvent
     * légitimement être partagés : ni le matricule, ni le nom, ni le matricule
     * national — l'identité d'un élève ne se saisit pas en lot.
     */
    public function bulkUpdate(Request $request)
    {
        $champs = [
            'sexe' => ['required', Rule::in(Eleve::SEXES)],
            'lieu_naissance' => ['nullable', 'string', 'max:255'],
            'telephone' => ['nullable', 'string', 'max:30'],
        ];

        $data = $request->validate([
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['integer', 'exists:eleves,id'],
            'champ' => ['required', 'string', Rule::in(array_keys($champs))],
            'valeur' => array_merge(['present'], $champs[$request->input('champ')] ?? []),
        ]);

        $valeur = $data['valeur'] === '' ? null : $data['valeur'];
        $modifies = Eleve::whereIn('id', $data['ids'])->update([$data['champ'] => $valeur]);

        return response()->json(['modifies' => $modifies]);
    }

    /**
     * Un matricule interne unique pour un élève créé à la main. Préfixe lisible
     * et suffixe aléatoire plutôt qu'un compteur, qui supposerait un verrou
     * pour rester unique sous écritures concurrentes.
     */
    private function genererMatricule(): string
    {
        do {
            $matricule = 'EL-'.strtoupper(\Illuminate\Support\Str::random(8));
        } while (Eleve::where('matricule', $matricule)->exists());

        return $matricule;
    }

    /** @return array<string, mixed> */
    private function valide(Request $request, ?Eleve $eleve = null): array
    {
        // La date arrive parfois au format camerounais (16/08/2010) — saisie à
        // la main ou recopiée du registre national. La règle `date` l'écarte ;
        // on la normalise en ISO avant validation plutôt que d'imposer un
        // format à l'utilisateur.
        $request->merge(['date_naissance' => self::dateIso($request->input('date_naissance'))]);

        return $request->validate([
            'matricule' => ['required', 'string', 'max:50', Rule::unique('eleves', 'matricule')->ignore($eleve?->id)],
            'matricule_national' => ['nullable', 'string', 'max:50'],
            'nom' => ['required', 'string', 'max:255'],
            'prenoms' => ['nullable', 'string', 'max:255'],
            'sexe' => ['nullable', Rule::in(Eleve::SEXES)],
            'date_naissance' => ['nullable', 'date'],
            'lieu_naissance' => ['nullable', 'string', 'max:255'],
            'telephone' => ['nullable', 'string', 'max:30'],
        ]);
    }

    /**
     * Normalise une date vers `Y-m-d`. Accepte l'ISO tel quel et les formats
     * jour-premier séparés par `/`, `-` ou `.` (16/08/2010, 16-08-2010). Rend
     * la valeur inchangée si elle n'en relève pas — la règle `date` tranchera.
     */
    private static function dateIso(mixed $valeur): mixed
    {
        if (! is_string($valeur) || trim($valeur) === '') {
            return $valeur;
        }

        $valeur = trim($valeur);

        if (preg_match('#^(\d{1,2})[/.\-](\d{1,2})[/.\-](\d{4})$#', $valeur, $m)) {
            $date = \DateTimeImmutable::createFromFormat('!d-m-Y', "{$m[1]}-{$m[2]}-{$m[3]}");
            $erreurs = \DateTimeImmutable::getLastErrors();

            if ($date !== false && (! $erreurs || ($erreurs['warning_count'] === 0 && $erreurs['error_count'] === 0))) {
                return $date->format('Y-m-d');
            }
        }

        return $valeur;
    }
}
