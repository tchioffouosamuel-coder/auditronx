<?php

namespace App\Services\Assistant;

use App\Models\Classe;
use App\Models\ClasseDiscipline;
use App\Models\Enseignant;
use App\Services\PerimetreEncadrement;
use App\Tenancy\TenantManager;
use Illuminate\Http\Request;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\Facade;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Exécute un outil en rejouant la route correspondante **au nom de
 * l'utilisateur**, avec son propre jeton : authentification, accréditation et
 * périmètre s'appliquent exactement comme s'il avait ouvert l'écran.
 */
class ExecuteurOutils
{
    /**
     * Champs jamais transmis à un fournisseur d'IA : coordonnées, état civil
     * détaillé, secrets, et bruit technique qui coûterait des jetons.
     */
    private const CHAMPS_RETIRES = [
        'tel', 'telephone', 'email', 'adresse', 'date_naissance', 'lieu_naissance',
        'rfid_uid', 'matricule', 'password', 'remember_token',
        'created_at', 'updated_at', 'email_verified_at', 'pivot',
        'links', 'path', 'first_page_url', 'last_page_url', 'next_page_url', 'prev_page_url',
    ];

    public function __construct(
        private readonly CatalogueOutils $catalogue,
        private readonly PreparateurDocument $documents,
        private readonly TenantManager $tenants,
        private readonly Router $router,
    ) {}

    /**
     * @param  array<string, mixed>|null  $arguments
     * @return array{contenu: string, erreur: bool, document: ?array<string, string>}
     */
    public function executer(Request $origine, string $nom, ?array $arguments): array
    {
        $outil = $this->catalogue->tous()[$nom] ?? null;
        if (! $outil) {
            return $this->echec("L’outil $nom n’existe pas.");
        }

        try {
            $arguments = $this->valider($outil['schema'], $arguments);

            if ($nom === CatalogueOutils::CONSULTER) {
                return $this->consulter($origine, $arguments);
            }

            if ($nom === CatalogueOutils::DOCUMENT) {
                $document = $this->documents->preparer($origine->user(), $arguments);

                return [
                    'contenu' => "Bouton de téléchargement affiché à l’utilisateur : {$document['libelle']}.",
                    'erreur' => false,
                    'document' => $document,
                ];
            }

            if ($nom === CatalogueOutils::PROPOSER_AFFECTATION) {
                return $this->proposerAffectation($origine, $arguments);
            }
        } catch (InvalidArgumentException $e) {
            return $this->echec($e->getMessage());
        }

        $chemin = preg_replace_callback('/\{(\w+)\}/', function (array $m) use (&$arguments) {
            $valeur = (int) $arguments[$m[1]];
            unset($arguments[$m[1]]);

            return (string) $valeur;
        }, $outil['chemin']);

        return $this->lire($origine, $chemin, $arguments);
    }

    /** Prépare une affectation vérifiée; aucune donnée n'est modifiée ici. */
    private function proposerAffectation(Request $origine, array $arguments): array
    {
        $classe = Classe::find($arguments['classe_id']);
        $matiere = ClasseDiscipline::query()
            ->with(['discipline:id,nom', 'enseignant:id,nom'])
            ->where('classe_id', $arguments['classe_id'])
            ->where('discipline_id', $arguments['discipline_id'])
            ->first();
        $enseignant = Enseignant::query()->find($arguments['enseignant_id']);

        if (! $classe || ! $matiere || ! $enseignant) {
            return $this->echec('Classe, matière ou enseignant introuvable. Vérifie les identifiants avant de préparer l’affectation.');
        }
        if (! PerimetreEncadrement::peutAccederClasse($origine->user(), $classe->id)) {
            return $this->echec('Accès refusé : cette classe ne se trouve pas dans le périmètre de cet utilisateur.');
        }
        if ($classe->systeme_notation !== Classe::SYSTEME_CLASSIQUE) {
            return $this->echec('Cette action concerne uniquement les matières et coefficients des classes classiques.');
        }

        $action = [
            'type' => 'affecter_enseignant_matiere',
            'statut' => 'en_attente',
            'classe_id' => $classe->id,
            'classe' => $classe->nom ?: $classe->code,
            'classe_discipline_id' => $matiere->id,
            'discipline_id' => $matiere->discipline_id,
            'matiere' => $matiere->discipline?->nom ?? 'Matière',
            'coefficient' => $matiere->coefficient,
            'enseignant_id_avant' => $matiere->enseignant_id,
            'enseignant_avant' => $matiere->enseignant?->nom,
            'enseignant_id_apres' => $enseignant->id,
            'enseignant_apres' => $enseignant->nom,
        ];

        return [
            'contenu' => "Proposition prête pour {$action['matiere']} (coefficient {$action['coefficient']}) en {$action['classe']} : {$action['enseignant_apres']}. Aucune modification n’a été enregistrée. Demande à l’utilisateur de confirmer avec le bouton de l’interface.",
            'erreur' => false,
            'document' => null,
            'action' => $action,
        ];
    }

    /**
     * @param  array<string, mixed>  $arguments
     * @return array{contenu: string, erreur: bool, document: null}
     */
    private function consulter(Request $origine, array $arguments): array
    {
        [$chemin, $acceptes] = CatalogueOutils::RESSOURCES[$arguments['ressource']];
        $filtre = $arguments['filtre'] ?? null;
        $id = $arguments['id'] ?? null;
        unset($arguments['ressource'], $arguments['filtre'], $arguments['id']);

        if (str_contains($chemin, '{id}') && $id === null) {
            throw new InvalidArgumentException('Cette ressource demande un id.');
        }
        if ($refuses = array_diff(array_keys($arguments), $acceptes)) {
            // Un filtre ignoré en silence ferait passer la liste entière pour filtrée.
            throw new InvalidArgumentException('Paramètre sans effet sur cette ressource : '.implode(', ', $refuses).'. Utiliser filtre.');
        }
        if (isset($arguments['mois']) && ! preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $arguments['mois'])) {
            throw new InvalidArgumentException('mois doit être au format AAAA-MM.');
        }

        return $this->lire($origine, str_replace('{id}', (string) $id, $chemin), $arguments, $filtre);
    }

    /**
     * @param  array<string, mixed>  $parametres
     * @return array{contenu: string, erreur: bool, document: null}
     */
    private function lire(Request $origine, string $chemin, array $parametres, ?string $filtre = null): array
    {
        $requete = Request::create('/api'.$chemin, 'GET', $parametres);
        $requete->headers->set('Accept', 'application/json');
        $requete->headers->set('Authorization', (string) $origine->headers->get('Authorization'));
        $requete->headers->set(config('auditron.tenant.entete'), $this->tenants->exigeCourant()->code);

        // Les contrôleurs reçoivent la requête du conteneur : on la remplace le
        // temps de l'appel, puis on rend la sienne à la demande en cours.
        try {
            $this->installer($requete);
            $reponse = $this->router->dispatch($requete);
        } finally {
            $this->installer($origine);
        }

        $donnees = json_decode((string) $reponse->getContent(), true);

        if ($reponse->getStatusCode() === 403) {
            return $this->echec('Accès refusé : ce compte n’a pas le droit de consulter cette information.');
        }
        if ($reponse->getStatusCode() === 422) {
            return $this->echec('Paramètres refusés : '.Str::limit((string) ($donnees['message'] ?? ''), 300));
        }
        if ($reponse->getStatusCode() === 404) {
            return $this->echec('Aucun enregistrement ne correspond à cet identifiant.');
        }
        if (! $reponse->isSuccessful() || ! is_array($donnees)) {
            return $this->echec('La lecture a échoué.');
        }

        $donnees = $this->epurer($donnees);
        if ($filtre !== null) {
            $donnees = $this->filtrer($donnees, $filtre);
        }

        return ['contenu' => $this->encoder($donnees), 'erreur' => false, 'document' => null];
    }

    private function installer(Request $requete): void
    {
        app()->instance('request', $requete);
        Facade::clearResolvedInstance('request');
    }

    /**
     * Le schéma guide le modèle mais ne l'oblige pas : on revérifie tout.
     *
     * @param  array<string, mixed>  $schema
     * @param  array<string, mixed>|null  $arguments
     * @return array<string, mixed>
     */
    private function valider(array $schema, ?array $arguments): array
    {
        if ($arguments === null) {
            throw new InvalidArgumentException('Les arguments ne sont pas un objet JSON valide.');
        }

        $proprietes = (array) $schema['properties'];
        $propres = [];

        foreach ($arguments as $champ => $valeur) {
            if ($valeur === null || $valeur === '') {
                continue;
            }
            $regle = $proprietes[$champ] ?? throw new InvalidArgumentException("Paramètre inconnu : $champ.");

            if ($regle['type'] === 'integer') {
                $entier = filter_var($valeur, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
                if ($entier === false) {
                    throw new InvalidArgumentException("$champ doit être un entier positif.");
                }
                $valeur = $champ === 'top' ? min($entier, 200) : $entier;
            } elseif (! is_scalar($valeur)) {
                throw new InvalidArgumentException("$champ doit être un texte.");
            } else {
                $valeur = Str::limit((string) $valeur, 100, '');
                if (isset($regle['enum']) && ! in_array($valeur, $regle['enum'], true)) {
                    throw new InvalidArgumentException("$champ doit valoir : ".implode(', ', $regle['enum']).'.');
                }
                if (in_array($champ, ['date', 'debut', 'fin'], true) && ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $valeur)) {
                    throw new InvalidArgumentException("$champ doit être au format AAAA-MM-JJ.");
                }
            }
            $propres[$champ] = $valeur;
        }

        foreach ($schema['required'] as $champ) {
            if (! isset($propres[$champ])) {
                throw new InvalidArgumentException("Paramètre requis manquant : $champ.");
            }
        }

        return $propres;
    }

    /**
     * Garde, dans la liste principale (ou chaque liste de premier niveau), les
     * lignes qui contiennent tous les mots cherchés.
     *
     * @param  array<mixed>  $donnees
     * @return array<mixed>
     */
    private function filtrer(array $donnees, string $filtre): array
    {
        $normaliser = fn (string $t) => Str::lower(Str::ascii($t));
        $mots = preg_split('/\s+/', trim($normaliser($filtre)));
        $garder = fn (array $liste) => array_values(array_filter(
            $liste,
            fn ($ligne) => Str::containsAll($normaliser((string) json_encode($ligne, JSON_UNESCAPED_UNICODE)), $mots),
        ));

        if (array_is_list($donnees)) {
            return $garder($donnees);
        }

        return array_map(
            fn ($v) => is_array($v) && array_is_list($v) && is_array($v[0] ?? null) ? $garder($v) : $v,
            $donnees,
        );
    }

    /**
     * @param  array<mixed>  $donnees
     * @return array<mixed>
     */
    private function epurer(array $donnees): array
    {
        $propre = [];
        foreach ($donnees as $cle => $valeur) {
            // L'image ne part jamais ; savoir si elle existe est utile.
            if ($cle === 'photo_url') {
                $propre['a_une_photo'] = $valeur !== null;

                continue;
            }
            if (is_string($cle) && (in_array($cle, self::CHAMPS_RETIRES, true) || str_contains($cle, 'photo') || str_contains($cle, 'token'))) {
                continue;
            }
            $propre[$cle] = is_array($valeur) ? $this->epurer($valeur) : $valeur;
        }

        return $propre;
    }

    /**
     * JSON borné. Trop long, on raccourcit la plus longue liste — jamais le
     * texte : un JSON coupé au milieu ferait lire de fausses valeurs — et on le
     * dit au modèle.
     *
     * @param  array<mixed>  $donnees
     */
    private function encoder(array $donnees): string
    {
        $max = config('assistant.limites.caracteres_resultat');
        $tronque = false;

        while (true) {
            $charge = $tronque
                ? ['avertissement' => 'Résultat incomplet : certaines listes ont été raccourcies. Ne pas en déduire de totaux ; affiner la demande.', 'donnees' => $donnees]
                : $donnees;
            $json = json_encode($charge, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

            if (mb_strlen($json) <= $max) {
                return $json;
            }

            $liste = &$this->plusLongueListe($donnees);
            if (count($liste) < 2) {
                return json_encode(['avertissement' => 'Résultat trop volumineux : affiner la demande.'], JSON_UNESCAPED_UNICODE);
            }
            $liste = array_slice($liste, 0, intdiv(count($liste), 2));
            unset($liste);
            $tronque = true;
        }
    }

    /**
     * @param  array<mixed>  $donnees
     * @return array<mixed>
     */
    private function &plusLongueListe(array &$donnees): array
    {
        $vide = [];
        $choisie = &$vide;
        if (array_is_list($donnees)) {
            $choisie = &$donnees;
        }
        foreach ($donnees as &$valeur) {
            if (is_array($valeur)) {
                $candidate = &$this->plusLongueListe($valeur);
                if (count($candidate) > count($choisie)) {
                    $choisie = &$candidate;
                }
                unset($candidate);
            }
        }

        return $choisie;
    }

    /** @return array{contenu: string, erreur: bool, document: null} */
    private function echec(string $message): array
    {
        return ['contenu' => $message, 'erreur' => true, 'document' => null];
    }
}
