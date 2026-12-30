<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Traits\AccessibleEnseignants;
use App\Models\Accreditation;
use App\Models\Enseignant;
use App\Models\Section;
use App\Models\User;
use App\Services\AssiduiteCalculator;
use App\Services\ReferentielPersonnel;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Gestion du personnel (§4.2 — équivalent JSON de PersonnelController). */
class EnseignantController extends Controller
{
    use AccessibleEnseignants;

    public function index(Request $request)
    {
        $query = $this->enseignantsAccessibles($request->user())
            ->when($request->query('section'), fn($q, $v) => ReferentielPersonnel::filtrerSection($q, $v))
            ->when($request->query('q'), fn($q, $v) => $q->where(function ($q) use ($v) {
                $q->where('nom', 'like', "%{$v}%")->orWhere('matricule', 'like', "%{$v}%");
            }));

        // `per_page` est honoré (plafonné) : plusieurs écrans — sélecteur
        // d'enseignant du cahier de texte, des emplois du temps et des
        // signalements — demandent déjà `?per_page=500` pour afficher tout le
        // personnel d'un coup. Ignorer le paramètre tronquait ces listes aux
        // 25 premiers noms sans la moindre erreur visible.
        $perPage = min(max((int) $request->query('per_page', 25), 1), 500);

        return response()->json($query->with('specialite:id,code,nom')->orderBy('nom')->paginate($perPage));
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'nom' => ['required', 'string', 'max:255'],
            'matricule' => ['required', 'string', 'max:50'],
            'email' => ['nullable', 'email', 'unique:enseignants,email'],
            'fonction' => ['nullable', 'string', 'max:255'],
            'fonction_id' => ['nullable', 'integer', 'exists:fonctions,id'],
            'section' => ['nullable', 'string', 'max:255', $this->sectionConnue()],
            'section_id' => ['nullable', 'integer', 'exists:sections,id'],
            'specialite_id' => ['nullable', 'integer', 'exists:specialites,id'],
            'grade' => ['nullable', 'string', 'max:255'],
            'tel' => ['nullable', 'string', 'max:50', 'unique:enseignants,tel'],
            ...Enseignant::REGLES_SERVICE,
            // Identifiants de connexion à l'app mobile (§4.1 revu).
            'password' => ['nullable', 'string', 'min:6'],
            'est_admin' => ['sometimes', 'boolean'],
        ]);

        $data = $this->avecMotDePasse($data);

        $this->refuserSectionInterdite($request->user(), $data['section'] ?? null, $data['section_id'] ?? null);

        $enseignant = DB::transaction(function () use ($data) {
            $enseignant = Enseignant::create($data);
            $this->synchroniserCompteAdmin($enseignant);

            return $enseignant;
        });

        return response()->json($enseignant, 201);
    }

    public function show(Request $request, Enseignant $enseignant)
    {
        abort_unless($this->peutAccederA($request->user(), $enseignant), 403);

        return response()->json($enseignant->load('emploiDuTemps.classe', 'emploiDuTemps.discipline'));
    }

    public function assiduite(Request $request, Enseignant $enseignant, AssiduiteCalculator $assiduite)
    {
        abort_unless($this->peutAccederA($request->user(), $enseignant), 403);
        $debut = Carbon::now()->startOfMonth();
        $fin = Carbon::now()->endOfMonth();
        return response()->json($assiduite->bilan($enseignant, $debut, $fin));
    }

    public function update(Request $request, Enseignant $enseignant)
    {
        abort_unless($this->peutAccederA($request->user(), $enseignant), 403);

        $data = $request->validate([
            'nom' => ['sometimes', 'string', 'max:255'],
            'matricule' => ['sometimes', 'string', 'max:50'],
            'email' => ['nullable', 'email', 'unique:enseignants,email,' . $enseignant->id],
            'fonction' => ['nullable', 'string', 'max:255'],
            'fonction_id' => ['nullable', 'integer', 'exists:fonctions,id'],
            // Un ancien texte non classé, renvoyé tel quel, ne bloque pas la fiche.
            'section' => ['nullable', 'string', 'max:255', $this->sectionConnue($enseignant->section)],
            'section_id' => ['nullable', 'integer', 'exists:sections,id'],
            'specialite_id' => ['nullable', 'integer', 'exists:specialites,id'],
            'grade' => ['nullable', 'string', 'max:255'],
            'tel' => ['nullable', 'string', 'max:50', 'unique:enseignants,tel,' . $enseignant->id],
            ...Enseignant::REGLES_SERVICE,
            'password' => ['nullable', 'string', 'min:6'],
            'est_admin' => ['sometimes', 'boolean'],
        ]);

        if (empty($data['password'])) {
            unset($data['password']);
        }

        $this->refuserSectionInterdite($request->user(), $data['section'] ?? null, $data['section_id'] ?? null);

        DB::transaction(function () use ($enseignant, $data) {
            $enseignant->update($data);
            $this->synchroniserCompteAdmin($enseignant);
        });

        return response()->json($enseignant);
    }

    /**
     * Complète les données d'une création avec le mot de passe par défaut.
     *
     * Un champ laissé vide signifie « ne pas changer » en modification, mais
     * à la création il produisait une fiche sans mot de passe, donc incapable
     * d'activer l'app mobile.
     *
     * Exception délibérée pour les comptes administrateurs : leur mot de passe
     * est recopié sur un compte backoffice par `synchroniserCompteAdmin`, et un
     * accès d'administration dont le mot de passe est public n'est pas
     * acceptable. Pour ceux-là, la saisie reste obligatoire et la validation
     * existante refuse la création.
     */
    private function avecMotDePasse(array $data): array
    {
        if (filled($data['password'] ?? null)) {
            return $data;
        }

        unset($data['password']);

        if (filter_var($data['est_admin'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
            return $data;
        }

        $data['password'] = Enseignant::MOT_DE_PASSE_PAR_DEFAUT;

        return $data;
    }

    /**
     * Interdit de créer ou de déplacer une fiche dans une section que
     * l'accréditation de l'auteur n'a pas le droit de voir.
     *
     * Sans ce garde-fou, un rôle exclu de l'administration (surveillant
     * général) pouvait y verser une fiche, puis la perdre de vue
     * définitivement — ou s'en servir pour la soustraire à son propre
     * périmètre.
     */
    private function refuserSectionInterdite(User $auteur, ?string $section, ?int $sectionId = null): void
    {
        $noms = [$section, ReferentielPersonnel::section($section)?->nom, $sectionId ? Section::find($sectionId)?->nom : null];
        $accreditation = $auteur->accreditation;

        abort_if(
            $accreditation?->exclutAdministration()
                && collect($noms)->contains(fn (?string $nom) => Accreditation::estSectionAdministrative($nom)),
            403,
            'Votre accréditation ne permet pas de gérer le personnel administratif.',
        );
    }

    /** Un texte de section doit désigner une section de l'établissement (ou rester celui de la fiche). */
    private function sectionConnue(?string $actuelle = null): \Closure
    {
        return function (string $attribut, mixed $valeur, \Closure $echec) use ($actuelle) {
            if (filled($valeur) && $valeur !== $actuelle && ! ReferentielPersonnel::section((string) $valeur)) {
                $echec("La section « {$valeur} » n’existe pas : choisissez une section de l’établissement.");
            }
        };
    }

    /**
     * Un enseignant `est_admin` reçoit un compte administrateur (table users,
     * lié par `enseignant_id`, §admin-mobile) pour se connecter au backoffice
     * et à l'espace admin mobile — seuls ces comptes voient les OTP. Même
     * email et même mot de passe que ses identifiants app mobile : le hash
     * est recopié tel quel (le cast `hashed` ne re-hashe pas une valeur déjà
     * hashée). Décocher `est_admin` ne supprime pas le compte existant.
     */
    private function synchroniserCompteAdmin(Enseignant $enseignant): void
    {
        if (! $enseignant->est_admin) {
            return;
        }

        $user = User::where('enseignant_id', $enseignant->id)->first();

        $erreurs = [];
        if (! $enseignant->email) {
            $erreurs['email'] = ["L'email est obligatoire pour un compte administrateur."];
        } elseif (User::where('email', $enseignant->email)->when($user, fn($q) => $q->whereKeyNot($user->id))->exists()) {
            $erreurs['email'] = ['Un compte administrateur utilise déjà cet email.'];
        }
        if (! $enseignant->password) {
            $erreurs['password'] = ['Le mot de passe est obligatoire pour un compte administrateur.'];
        }
        if ($erreurs) {
            throw ValidationException::withMessages($erreurs);
        }

        $attributs = [
            'name' => $enseignant->nom,
            'email' => $enseignant->email,
            'password' => $enseignant->password,
        ];

        $user
            ? $user->update($attributs)
            : User::create([...$attributs, 'enseignant_id' => $enseignant->id]);
    }

    public function destroy(Request $request, Enseignant $enseignant)
    {
        abort_unless($this->peutAccederA($request->user(), $enseignant), 403);

        $enseignant->delete();

        return response()->json(status: 204);
    }

    /**
     * POST /api/personnel/bulk-delete — supprime plusieurs fiches de personnel.
     *
     * Le même geste que la suppression unitaire, répété : la gestion du
     * personnel n'est ouverte qu'aux comptes d'administration (jamais à un
     * token enseignant de l'app mobile), et chaque fiche visée doit tomber dans
     * le périmètre de l'auteur — un censeur ne supprime pas en lot ce qu'il ne
     * pourrait pas supprimer une à une.
     */
    public function bulkDelete(Request $request)
    {
        $auteur = $this->auteurBackoffice($request);

        $data = $request->validate([
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['integer', 'exists:enseignants,id'],
        ]);

        // Un seul chargement, puis contrôle du périmètre en mémoire : pas de
        // requête par ligne.
        $enseignants = Enseignant::whereIn('id', $data['ids'])->get();
        foreach ($enseignants as $enseignant) {
            abort_unless($this->peutAccederA($auteur, $enseignant), 403);
        }

        $supprimes = Enseignant::whereIn('id', $enseignants->pluck('id'))->delete();

        return response()->json(['supprimes' => $supprimes]);
    }

    /**
     * POST /api/personnel/bulk-update — pose la même valeur d'une colonne sur
     * plusieurs fiches. Limité aux attributs qu'une sélection peut légitimement
     * partager : ni le nom, ni le matricule, ni l'email (l'identité et les
     * identifiants de connexion ne se saisissent pas en lot), ni `est_admin`
     * (qui déclencherait une synchronisation de compte par fiche).
     *
     * Même garde que l'unitaire : auteur d'administration, chaque fiche dans le
     * périmètre, et déplacer une sélection vers une section administrative reste
     * interdit à qui ne gère pas l'administration.
     */
    public function bulkUpdate(Request $request)
    {
        $auteur = $this->auteurBackoffice($request);

        $champs = [
            'fonction' => ['nullable', 'string', 'max:255'],
            'fonction_id' => ['nullable', 'integer', 'exists:fonctions,id'],
            'section' => ['nullable', 'string', 'max:255', $this->sectionConnue()],
            'section_id' => ['nullable', 'integer', 'exists:sections,id'],
            'specialite_id' => ['nullable', 'integer', 'exists:specialites,id'],
            'grade' => ['nullable', 'string', 'max:255'],
            ...Enseignant::REGLES_SERVICE,
        ];

        $data = $request->validate([
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['integer', 'exists:enseignants,id'],
            'champ' => ['required', 'string', \Illuminate\Validation\Rule::in(array_keys($champs))],
            'valeur' => array_merge(['present'], $champs[$request->input('champ')] ?? []),
        ]);

        $enseignants = Enseignant::whereIn('id', $data['ids'])->get();
        foreach ($enseignants as $enseignant) {
            abort_unless($this->peutAccederA($auteur, $enseignant), 403);
        }

        $valeur = $data['valeur'] === '' ? null : $data['valeur'];

        if ($data['champ'] === 'section') {
            $this->refuserSectionInterdite($auteur, $valeur);
        } elseif ($data['champ'] === 'section_id') {
            $this->refuserSectionInterdite($auteur, null, $valeur === null ? null : (int) $valeur);
        }

        // La mise à jour en masse contourne les événements du modèle : une
        // fiche témoin calcule le lien et sa copie texte.
        $temoin = (new Enseignant)->forceFill([$data['champ'] => $valeur]);
        ReferentielPersonnel::synchroniser($temoin);
        $valeurs = [$data['champ'] => $valeur];
        foreach (['section', 'fonction'] as $lien) {
            if (in_array($data['champ'], [$lien, "{$lien}_id"], true)) {
                $valeurs = [$lien => $temoin->{$lien}, "{$lien}_id" => $temoin->{"{$lien}_id"}];
            }
        }

        $modifies = Enseignant::whereIn('id', $enseignants->pluck('id'))->update($valeurs);

        return response()->json(['modifies' => $modifies]);
    }

    /**
     * L'auteur d'une action groupée sur le personnel : un compte
     * d'administration (User). Les routes de gestion du personnel ne portent
     * pas le middleware `backoffice` — elles laissent un enseignant lire sa
     * propre fiche — mais supprimer ou modifier en lot est un geste
     * d'administration, qu'un token enseignant ne doit pas pouvoir déclencher.
     */
    private function auteurBackoffice(Request $request): User
    {
        $auteur = $request->user();

        abort_unless($auteur instanceof User, 403, 'Réservé aux administrateurs.');

        return $auteur;
    }

    /** POST /api/personnel/import — import en masse (JSON), §4.2. */
    public function import(Request $request)
    {
        $data = $request->validate([
            'enseignants' => ['required', 'array', 'min:1'],
            'enseignants.*.nom' => ['required', 'string', 'max:255'],
            'enseignants.*.matricule' => ['required', 'string', 'max:50'],
            'enseignants.*.email' => ['nullable', 'email'],
            'enseignants.*.fonction' => ['nullable', 'string', 'max:255'],
            'enseignants.*.section' => ['nullable', 'string', 'max:255', $this->sectionConnue()],
            'enseignants.*.grade' => ['nullable', 'string', 'max:255'],
            'enseignants.*.tel' => ['nullable', 'string', 'max:50'],
            'enseignants.*.heures_dues' => Enseignant::REGLES_SERVICE['heures_dues'],
            'enseignants.*.abattement' => Enseignant::REGLES_SERVICE['abattement'],
            'enseignants.*.date_prise_service' => Enseignant::REGLES_SERVICE['date_prise_service'],
        ]);

        $crees = [];

        foreach ($data['enseignants'] as $ligne) {
            $this->refuserSectionInterdite($request->user(), $ligne['section'] ?? null);
            $crees[] = Enseignant::create($this->avecMotDePasse($ligne));
        }

        return response()->json(['crees' => count($crees), 'erreurs' => []], 201);
    }
}
