<?php

namespace App\Http\Controllers\Api\Central;

use App\Http\Controllers\Controller;
use App\Models\Central\Etablissement;
use App\Models\Device;
use App\Models\Enseignant;
use App\Models\Presence;
use App\Models\User;
use App\Support\Audit;
use App\Services\CloneurStructure;
use App\Services\VideurEtablissement;
use App\Tenancy\ProvisionneurEtablissement;
use App\Tenancy\TenantManager;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Throwable;

/**
 * Gestion des abonnés depuis le portail éditeur : créer, provisionner,
 * suspendre, réactiver, mesurer l'usage.
 *
 * C'est la contrepartie HTTP des commandes artisan `etablissement:*`. Les deux
 * passent par le même provisionneur : un client ouvert depuis le portail et un
 * client ouvert en ligne de commande sont strictement identiques.
 */
class EtablissementController extends Controller
{
    public function __construct(
        private readonly TenantManager $tenants,
        private readonly ProvisionneurEtablissement $provisionneur,
    ) {}

    public function index(Request $request)
    {
        $etablissements = Etablissement::query()
            ->with(['abonnementActif.plan'])
            ->when($request->query('statut'), fn ($q, $v) => $q->where('statut', $v))
            ->when($request->query('recherche'), function ($q, $v) {
                $q->where(fn ($q) => $q->where('nom', 'like', "%{$v}%")
                    ->orWhere('code', 'like', "%{$v}%")
                    ->orWhere('ville', 'like', "%{$v}%"));
            })
            ->orderBy('nom')
            ->get();

        return response()->json(['data' => $etablissements]);
    }

    /**
     * Conventions de nommage imposées par l'hébergeur, pour que le formulaire
     * d'ouverture propose une base et un compte MySQL valides au lieu de les
     * laisser vides — un champ vide retombe sur le compte central, qui n'a
     * aucun droit sur la base du client en mutualisé.
     */
    public function hebergement()
    {
        $driver = config('database.connections.tenant.driver');

        return response()->json([
            'prefixe_base' => (string) config('auditron.tenant.prefixe_base'),
            'prefixe_utilisateur' => (string) config('auditron.tenant.prefixe_utilisateur'),
            // False sur mutualisé : l'hébergeur crée les bases à la main, et
            // le formulaire doit alors réclamer des accès déjà existants.
            'cree_la_base' => (bool) config('auditron.provisioning.cree_la_base'),
            // SQLite (démo locale, tests) : une base est un fichier, il n'y a
            // ni compte ni mot de passe à saisir.
            'identifiants_requis' => $driver !== 'sqlite',
            'driver' => $driver,
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:32'],
            'nom' => ['required', 'string', 'max:255'],
            'nom_court' => ['nullable', 'string', 'max:64'],
            'ville' => ['nullable', 'string', 'max:255'],
            'pays' => ['nullable', 'string', 'max:64'],
            'fuseau' => ['nullable', 'timezone'],
            'couleur_primaire' => ['nullable', 'string', 'max:16'],
            'couleur_secondaire' => ['nullable', 'string', 'max:16'],
            'contact_nom' => ['nullable', 'string', 'max:255'],
            'contact_email' => ['nullable', 'email', 'max:255'],
            'contact_tel' => ['nullable', 'string', 'max:32'],
            'db_name' => ['nullable', 'string', 'max:64'],
            // Hébergement mutualisé : chaque base vient avec son utilisateur.
            'db_username' => ['nullable', 'string', 'max:255'],
            'db_password' => ['nullable', 'string', 'max:255'],
            'notes' => ['nullable', 'string'],
            // Provisionner tout de suite (défaut) ou créer la fiche seule, le
            // temps que l'hébergeur crée la base à la main.
            'provisionner' => ['sometimes', 'boolean'],
            // Tenter le `CREATE DATABASE` (serveur dédié) ou considérer que la
            // base a déjà été créée par l'hébergeur (mutualisé).
            'creer_la_base' => ['sometimes', 'boolean'],
            'direction_email' => ['nullable', 'email'],
            'direction_password' => ['nullable', 'string', 'min:10'],
        ]);

        $code = Etablissement::normaliseCode($data['code']);

        if ($code === '' || Etablissement::where('code', $code)->exists()) {
            return response()->json([
                'message' => 'Code d’établissement invalide ou déjà utilisé.',
                'errors' => ['code' => ['Code invalide ou déjà pris.']],
            ], 422);
        }

        $etablissement = Etablissement::create([
            ...collect($data)->except([
                'code', 'provisionner', 'creer_la_base',
                'direction_email', 'direction_password',
            ])->all(),
            'code' => $code,
            'fuseau' => $data['fuseau'] ?? 'Africa/Douala',
            'statut' => Etablissement::STATUT_EN_ATTENTE,
        ]);

        $identifiants = null;

        if ($request->boolean('provisionner', true)) {
            try {
                $this->provisionneur->provisionne(
                    $etablissement,
                    direction: array_filter([
                        'email' => $data['direction_email'] ?? null,
                        'password' => $data['direction_password'] ?? null,
                    ]),
                    creerLaBase: $request->boolean('creer_la_base', true),
                );
                $identifiants = $this->provisionneur->dernieresIdentifiants();
            } catch (Throwable $e) {
                // La fiche est conservée en `en_attente` : le provisioning est
                // rejouable depuis l'action dédiée, sans ressaisir le dossier.
                return response()->json([
                    'message' => 'Établissement créé, mais le provisioning a échoué : ' . $e->getMessage(),
                    'data' => $etablissement->fresh(),
                ], 500);
            }
        }

        return response()->json([
            'data' => $etablissement->fresh(),
            // Affichés une seule fois, à transmettre au client : le mot de
            // passe n'est stocké que haché dans sa base.
            'identifiants_direction' => $identifiants,
        ], 201);
    }

    public function show(Etablissement $etablissement)
    {
        return response()->json([
            'data' => $etablissement->load(['abonnementActif.plan', 'abonnements.plan', 'bornes']),
            'usage' => $this->usage($etablissement),
        ]);
    }

    public function update(Request $request, Etablissement $etablissement)
    {
        $data = $request->validate([
            'nom' => ['sometimes', 'string', 'max:255'],
            'nom_court' => ['nullable', 'string', 'max:64'],
            'ville' => ['nullable', 'string', 'max:255'],
            'pays' => ['nullable', 'string', 'max:64'],
            'fuseau' => ['nullable', 'timezone'],
            'logo_path' => ['nullable', 'string', 'max:255'],
            'couleur_primaire' => ['nullable', 'string', 'max:16'],
            'couleur_secondaire' => ['nullable', 'string', 'max:16'],
            'contact_nom' => ['nullable', 'string', 'max:255'],
            'contact_email' => ['nullable', 'email', 'max:255'],
            'contact_tel' => ['nullable', 'string', 'max:32'],
            'notes' => ['nullable', 'string'],
            // Modifiables : un hébergeur peut imposer une rotation du mot de
            // passe MySQL d'un client sans que rien d'autre ne change.
            'db_username' => ['nullable', 'string', 'max:255'],
            'db_password' => ['nullable', 'string', 'max:255'],
        ]);

        // `code` et `db_name` sont absents à dessein : les changer imposerait
        // de renommer la base et de déplacer les fichiers du client, et
        // invaliderait l'en-tête mémorisé par toutes ses apps installées.
        $etablissement->update($data);

        return response()->json(['data' => $etablissement->fresh()]);
    }

    /** Réglages d'accès à l'assistant pour un établissement (équipe Auditron). */
    public function assistant(Etablissement $etablissement)
    {
        abort_unless($etablissement->estProvisionne(), 422, 'Établissement non provisionné.');

        $comptes = $this->tenants->execute($etablissement, fn () => User::query()
            ->with('accreditation:id,label')
            ->orderBy('name')
            ->get(['id', 'name', 'email', 'accreditation_id'])
            ->map(fn (User $user) => [
                'id' => $user->id,
                'nom' => $user->name,
                'email' => $user->email,
                'accreditation' => $user->accreditation?->label,
            ])->values());
        $idsComptes = $comptes->pluck('id')->map(fn ($id) => (int) $id)->all();
        $comptesAutorises = array_values(array_intersect(
            array_map('intval', $etablissement->assistant_user_ids ?? []),
            $idsComptes,
        ));

        return response()->json([
            'actif' => (bool) $etablissement->assistant_actif,
            'comptes_autorises' => $comptesAutorises,
            'limites' => $etablissement->limitesAssistant(),
            'comptes' => $comptes,
        ]);
    }

    /** Enregistre l'accès au niveau de l'établissement et de chaque compte. */
    public function configureAssistant(Request $request, Etablissement $etablissement)
    {
        abort_unless($etablissement->estProvisionne(), 422, 'Établissement non provisionné.');

        $data = $request->validate([
            'actif' => ['required', 'boolean'],
            'comptes_autorises' => ['present', 'array', 'max:1000'],
            'comptes_autorises.*' => ['integer', 'distinct'],
            'limites' => ['required', 'array'],
            'limites.caracteres_fichier' => ['required', 'integer', 'between:1000,200000'],
            'limites.xlsx_lignes' => ['required', 'integer', 'between:1,10000'],
            'limites.xlsx_colonnes' => ['required', 'integer', 'between:1,100'],
            'limites.xlsx_feuilles' => ['required', 'integer', 'between:1,30'],
            'limites.fichiers_max' => ['required', 'integer', 'between:1,10'],
            'limites.fichier_max_kb' => ['required', 'integer', 'between:128,20480'],
        ]);

        $idsReels = $this->tenants->execute($etablissement, fn () => User::query()
            ->whereIn('id', $data['comptes_autorises'])
            ->pluck('id')->map(fn ($id) => (int) $id)->all());
        if (count($idsReels) !== count($data['comptes_autorises'])) {
            return response()->json(['message' => 'Un ou plusieurs comptes ne correspondent pas à cet établissement.'], 422);
        }

        $avant = [
            'actif' => (bool) $etablissement->assistant_actif,
            'comptes_autorises' => array_map('intval', $etablissement->assistant_user_ids ?? []),
            'limites' => $etablissement->limitesAssistant(),
        ];
        $limites = $data['limites'];
        $etablissement->forceFill([
            'assistant_actif' => $data['actif'],
            'assistant_user_ids' => $idsReels,
            'assistant_fichier_caracteres' => $limites['caracteres_fichier'],
            'assistant_xlsx_lignes' => $limites['xlsx_lignes'],
            'assistant_xlsx_colonnes' => $limites['xlsx_colonnes'],
            'assistant_xlsx_feuilles' => $limites['xlsx_feuilles'],
            'assistant_fichiers_max' => $limites['fichiers_max'],
            'assistant_fichier_max_kb' => $limites['fichier_max_kb'],
        ])->save();

        Audit::enregistrerPlateforme('assistant.acces_configure', $etablissement, [
            'assistant' => ['avant' => $avant, 'apres' => [
                'actif' => $data['actif'], 'comptes_autorises' => $idsReels, 'limites' => $limites,
            ]],
        ]);

        return $this->assistant($etablissement);
    }

    /** Rejoue le provisioning d'un établissement resté en attente. */
    public function provision(Request $request, Etablissement $etablissement)
    {
        $data = $request->validate([
            'creer_la_base' => ['sometimes', 'boolean'],
            'amorcer' => ['sometimes', 'boolean'],
            'direction_email' => ['nullable', 'email'],
            'direction_password' => ['nullable', 'string', 'min:10'],
        ]);

        $this->provisionneur->provisionne(
            $etablissement,
            direction: array_filter([
                'email' => $data['direction_email'] ?? null,
                'password' => $data['direction_password'] ?? null,
            ]),
            creerLaBase: $request->boolean('creer_la_base', true),
            amorcer: $request->boolean('amorcer', true),
        );

        return response()->json([
            'data' => $etablissement->fresh(),
            'identifiants_direction' => $this->provisionneur->dernieresIdentifiants(),
        ]);
    }

    /** Suspension (non-paiement), réactivation, archivage. */
    public function statut(Request $request, Etablissement $etablissement)
    {
        $data = $request->validate([
            'statut' => ['required', Rule::in(Etablissement::STATUTS)],
            'motif' => ['nullable', 'string', 'max:500'],
        ]);

        $etablissement->forceFill([
            'statut' => $data['statut'],
            'suspendu_le' => $data['statut'] === Etablissement::STATUT_SUSPENDU ? now() : null,
            'notes' => $data['motif']
                ? trim($etablissement->notes . "\n" . now()->toDateString() . ' — ' . $data['motif'])
                : $etablissement->notes,
        ])->save();

        return response()->json(['data' => $etablissement->fresh()]);
    }

    /** Met à niveau le schéma de ce seul établissement (après déploiement). */
    public function migre(Etablissement $etablissement)
    {
        $this->provisionneur->migre($etablissement);

        return response()->json(['message' => 'Migrations jouées.']);
    }

    /**
     * Clone la structuration d'un établissement source vers celui-ci (cible).
     * Fusion non destructive, réservée au super-admin (route platform:admin).
     * $etablissement = la cible ; `source` = le code de l'établissement modèle.
     */
    public function cloner(Request $request, Etablissement $etablissement)
    {
        $data = $request->validate([
            'source' => ['required', 'string'],
            'perimetre' => ['sometimes', 'array'],
            'perimetre.structure' => ['sometimes', 'boolean'],
            'perimetre.classes' => ['sometimes', 'boolean'],
            'perimetre.acces' => ['sometimes', 'boolean'],
            'perimetre.config' => ['sometimes', 'boolean'],
        ]);

        $source = $this->tenants->resoudre($data['source']);

        if (! $source) {
            return response()->json(['message' => 'Établissement source inconnu.'], 404);
        }
        if ($source->code === $etablissement->code) {
            return response()->json(['message' => 'La source et la cible sont le même établissement.'], 422);
        }
        if (! $source->estProvisionne() || ! $etablissement->estProvisionne()) {
            return response()->json(['message' => 'La source et la cible doivent être provisionnées.'], 422);
        }

        // Par défaut, tout le périmètre est copié.
        $perimetre = $data['perimetre'] ?? ['structure' => true, 'classes' => true, 'acces' => true, 'config' => true];

        $rapport = app(CloneurStructure::class)->cloner($source, $etablissement, $perimetre);

        return response()->json([
            'message' => 'Structuration clonée depuis '.$source->code.'.',
            'rapport' => $rapport,
        ]);
    }

    /**
     * « Vide » la base : efface les données opérationnelles, conserve la
     * structuration et les comptes. Destructrice mais réversible seulement par
     * restauration de sauvegarde — d'où la re-saisie du code, comme la suppression.
     */
    public function vider(Request $request, Etablissement $etablissement)
    {
        $data = $request->validate([
            'confirmation' => ['required', 'string'],
            'options' => ['sometimes', 'array'],
            'options.emplois' => ['sometimes', 'boolean'],
            'options.appareils' => ['sometimes', 'boolean'],
            'options.audit' => ['sometimes', 'boolean'],
            'options.personnel' => ['sometimes', 'boolean'],
        ]);

        if (Etablissement::normaliseCode($data['confirmation']) !== $etablissement->code) {
            return response()->json([
                'message' => 'Confirmation incorrecte : retapez le code de l’établissement.',
            ], 422);
        }
        if (! $etablissement->estProvisionne()) {
            return response()->json(['message' => 'Établissement non provisionné.'], 422);
        }

        $rapport = app(VideurEtablissement::class)->vider($etablissement, $data['options'] ?? []);

        return response()->json([
            'message' => 'Base vidée : structure et comptes conservés.',
            'rapport' => $rapport,
        ]);
    }

    public function destroy(Request $request, Etablissement $etablissement)
    {
        // Même garde-fou qu'en ligne de commande : retaper le code. Une
        // suppression efface la base et les fichiers d'un client entier.
        $request->validate(['confirmation' => ['required', 'string']]);

        if (Etablissement::normaliseCode($request->input('confirmation')) !== $etablissement->code) {
            return response()->json([
                'message' => 'Confirmation incorrecte : retapez le code de l’établissement.',
            ], 422);
        }

        $this->provisionneur->supprime($etablissement);
        $etablissement->delete();

        return response()->json([
            'message' => 'Établissement supprimé.',
            // Sur hébergement mutualisé, la base vide reste à retirer à la main.
            'note' => $this->provisionneur->dernierMessage(),
        ]);
    }

    /**
     * Mesure d'usage, lue dans la base du client — sert au suivi des quotas et
     * au support (« la borne de LCM a-t-elle pointé aujourd'hui ? »).
     *
     * @return array<string, int|string|null>
     */
    private function usage(Etablissement $etablissement): array
    {
        if (! $etablissement->estProvisionne()) {
            return [];
        }

        return $this->tenants->execute($etablissement, fn () => [
            'personnel' => Enseignant::count(),
            'devices_actifs' => Device::whereNull('revoked_at')->count(),
            'presences_30j' => Presence::where('date', '>=', now()->subDays(30)->toDateString())->count(),
            'derniere_presence' => Presence::max('date'),
        ]);
    }
}
