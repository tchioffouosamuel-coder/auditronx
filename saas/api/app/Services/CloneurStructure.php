<?php

namespace App\Services;

use App\Models\Accreditation;
use App\Models\Central\Etablissement;
use App\Models\Classe;
use App\Models\ClasseDiscipline;
use App\Models\ClasseModule;
use App\Models\Departement;
use App\Models\Discipline;
use App\Models\Ferie;
use App\Models\Fonction;
use App\Models\Module;
use App\Models\Parametre;
use App\Models\PeriodeCours;
use App\Models\Section;
use App\Models\Specialite;
use App\Models\Systeme;
use App\Models\User;
use App\Tenancy\TenantManager;
use Illuminate\Support\Facades\DB;

/**
 * Clone la structuration d'un établissement source vers un établissement cible,
 * depuis le portail éditeur.
 *
 * Même patron inter-tenant que [CopieModules] : on matérialise la source en
 * tableaux PHP AVANT toute bascule de base, puis on écrit dans la cible via
 * TenantManager::execute + une transaction. La fusion est non destructive —
 * chaque entité est rapprochée par sa clé naturelle (code, label, cle…), les
 * FK sont re-mappées (ancien id → nouvel id), et rien n'est jamais supprimé
 * chez la cible.
 *
 * Hors périmètre (jamais copié) : élèves, inscriptions, notes, présences,
 * enseignants (donc tous les `enseignant_id` restent null), emplois du temps,
 * programmes, en-tête/logo.
 */
class CloneurStructure
{
    public function __construct(private readonly TenantManager $tenants) {}

    /** @var array<string, array<int|string, int>> maps ancien id → nouvel id, par entité */
    private array $map = [];

    /**
     * @param  array{structure?:bool, classes?:bool, acces?:bool, config?:bool}  $perimetre
     * @return array<string, array{crees:int, mis_a_jour:int}>
     */
    public function cloner(Etablissement $source, Etablissement $cible, array $perimetre): array
    {
        // 1) Lecture de la source, matérialisée en tableaux avant toute bascule.
        $snap = $this->tenants->execute($source, fn () => $this->lireSnapshot());

        // 2) Écriture dans la cible, en une transaction.
        return $this->tenants->execute(
            $cible,
            fn () => DB::connection('tenant')->transaction(fn () => $this->ecrire($snap, $perimetre)),
        );
    }

    /** @return array<string, mixed> */
    private function lireSnapshot(): array
    {
        return [
            'systemes' => Systeme::all()->map->only(['id', 'code', 'abbreviation', 'nom', 'nb_cycles', 'nb_niveaux', 'actif', 'ordre'])->all(),
            'sections' => Section::all()->map->only(['id', 'systeme_id', 'code', 'nom', 'actif', 'ordre'])->all(),
            'specialites' => Specialite::all()->map->only(['id', 'section_id', 'code', 'nom', 'cycle', 'actif', 'ordre'])->all(),
            'departements' => Departement::all()->map->only(['id', 'section_id', 'code', 'nom', 'actif', 'ordre'])->all(),
            'disciplines' => Discipline::all()->map->only(['id', 'nom', 'code', 'departement'])->all(),
            'fonctions' => Fonction::all()->map->only(['id', 'code', 'nom', 'nom_en', 'famille', 'niveau', 'administrative', 'est_chef'])->all(),
            'discipline_specialite' => DB::table('discipline_specialite')->get(['discipline_id', 'specialite_id'])->map(fn ($r) => (array) $r)->all(),
            'departement_discipline' => DB::table('departement_discipline')->get(['departement_id', 'discipline_id'])->map(fn ($r) => (array) $r)->all(),
            'modules' => Module::all()->map->only(['id', 'specialite_id', 'niveau', 'code', 'intitule', 'bloc', 'volume_horaire', 'credit', 'ordre', 'discipline_id'])->all(),
            'classes' => Classe::all()->map->only(['id', 'nom', 'code', 'niveau', 'option', 'specialite', 'specialite_id', 'effectif', 'systeme_notation'])->all(),
            'classe_module' => ClasseModule::all()->map->only(['classe_id', 'module_id', 'credit', 'volume_horaire', 'trimestres', 'ordre'])->all(),
            'classe_discipline' => ClasseDiscipline::all()->map->only(['classe_id', 'discipline_id', 'coefficient', 'ordre'])->all(),
            'accreditations' => Accreditation::all()->map->only(['id', 'label', 'groupe', 'acces_total', 'niveau', 'exclut_administration', 'acces_technique', 'systeme', 'gere_scolarite'])->all(),
            'accreditation_specialite' => DB::table('accreditation_specialite')->get(['accreditation_id', 'specialite_id'])->map(fn ($r) => (array) $r)->all(),
            'accreditation_classe' => DB::table('accreditation_classe')->get(['accreditation_id', 'classe_id'])->map(fn ($r) => (array) $r)->all(),
            'accreditation_departement' => DB::table('accreditation_departement')->get(['accreditation_id', 'departement_id'])->map(fn ($r) => (array) $r)->all(),
            // Comptes conception & direction seulement (les autres comptes ne sont pas du ressort d'un clone de structure).
            'users' => User::with('accreditation')->get()
                ->filter(fn (User $u) => in_array($u->accreditation?->label, ['Direction', 'Conception'], true))
                ->map(fn (User $u) => [
                    'name' => $u->name,
                    'email' => $u->email,
                    'password' => $u->password, // hash tel quel : le cast `hashed` ne re-hache pas une valeur déjà hachée
                    'accreditation_id' => $u->accreditation_id,
                ])->values()->all(),
            'parametres' => Parametre::all()->map->only(['cle', 'valeur'])->all(),
            'periodes' => PeriodeCours::all()->map->only(['ordre', 'libelle', 'est_pause', 'heure_debut', 'heure_fin'])->all(),
            'feries' => Ferie::all()->map->only(['date', 'libelle', 'description'])->all(),
        ];
    }

    /**
     * @param  array<string, mixed>  $s  snapshot
     * @param  array{structure?:bool, classes?:bool, acces?:bool, config?:bool}  $p
     * @return array<string, array{crees:int, mis_a_jour:int}>
     */
    private function ecrire(array $s, array $p): array
    {
        $this->map = [];
        $r = [];

        // Les classes et les accréditations s'appuient sur les maps de structure.
        $structure = ! empty($p['structure']) || ! empty($p['classes']);
        $classes = ! empty($p['classes']);
        $acces = ! empty($p['acces']);
        $config = ! empty($p['config']);

        if ($structure) {
            $r['systemes'] = $this->copierSystemes($s['systemes']);
            $r['sections'] = $this->copierSections($s['sections']);
            $r['specialites'] = $this->copierSimple($s['specialites'], Specialite::class, 'specialite', ['code'], ['nom', 'cycle', 'actif', 'ordre'], ['section_id' => 'section']);
            $r['departements'] = $this->copierSimple($s['departements'], Departement::class, 'departement', ['code'], ['nom', 'actif', 'ordre'], ['section_id' => 'section']);
            $r['disciplines'] = $this->copierSimple($s['disciplines'], Discipline::class, 'discipline', ['code'], ['nom', 'departement'], []);
            $r['fonctions'] = $this->copierFonctions($s['fonctions']);
            $this->copierPivot($s['discipline_specialite'], 'discipline_specialite', ['discipline_id' => 'discipline', 'specialite_id' => 'specialite']);
            $this->copierPivot($s['departement_discipline'], 'departement_discipline', ['departement_id' => 'departement', 'discipline_id' => 'discipline']);
            $r['modules'] = $this->copierModules($s['modules']);
        }

        if ($classes) {
            $r['classes'] = $this->copierClasses($s['classes']);
            $r['maquettes'] = $this->copierClasseModule($s['classe_module']);
            $r['matieres'] = $this->copierClasseDiscipline($s['classe_discipline']);
        }

        if ($acces) {
            $r['accreditations'] = $this->copierSimple($s['accreditations'], Accreditation::class, 'accreditation', ['label'], ['groupe', 'acces_total', 'niveau', 'exclut_administration', 'acces_technique', 'systeme', 'gere_scolarite'], []);
            $this->copierPivot($s['accreditation_specialite'], 'accreditation_specialite', ['accreditation_id' => 'accreditation', 'specialite_id' => 'specialite']);
            $this->copierPivot($s['accreditation_classe'], 'accreditation_classe', ['accreditation_id' => 'accreditation', 'classe_id' => 'classe']);
            $this->copierPivot($s['accreditation_departement'], 'accreditation_departement', ['accreditation_id' => 'accreditation', 'departement_id' => 'departement']);
            $r['comptes'] = $this->copierUsers($s['users']);
        }

        if ($config) {
            $r['parametres'] = $this->copierConfig($s['parametres'], Parametre::class, ['cle'], ['valeur']);
            $r['periodes'] = $this->copierConfig($s['periodes'], PeriodeCours::class, ['ordre'], ['libelle', 'est_pause', 'heure_debut', 'heure_fin']);
            $r['feries'] = $this->copierConfig($s['feries'], Ferie::class, ['date'], ['libelle', 'description']);
        }

        return $r;
    }

    /** Systèmes : la cible a déjà le catalogue ; on rapproche par code et on reporte l'activation. */
    private function copierSystemes(array $lignes): array
    {
        $c = 0;
        $m = 0;
        foreach ($lignes as $l) {
            $t = Systeme::firstOrCreate(
                ['code' => $l['code']],
                collect($l)->only(['abbreviation', 'nom', 'nb_cycles', 'nb_niveaux', 'actif', 'ordre'])->all(),
            );
            if (! $t->wasRecentlyCreated && $l['actif'] && ! $t->actif) {
                $t->update(['actif' => true]); // reporter l'activation choisie par la source
                $m++;
            }
            $t->wasRecentlyCreated ? $c++ : null;
            $this->map['systeme'][$l['id']] = $t->id;
        }

        return ['crees' => $c, 'mis_a_jour' => $m];
    }

    /** Sections : clé (systeme, code) ; systeme_id nullable (section « Administration » hors système). */
    private function copierSections(array $lignes): array
    {
        $c = 0;
        foreach ($lignes as $l) {
            $systemeId = $l['systeme_id'] === null ? null : ($this->map['systeme'][$l['systeme_id']] ?? null);
            $t = Section::firstOrCreate(
                ['systeme_id' => $systemeId, 'code' => $l['code']],
                collect($l)->only(['nom', 'actif', 'ordre'])->all(),
            );
            $t->wasRecentlyCreated ? $c++ : null;
            $this->map['section'][$l['id']] = $t->id;
        }

        return ['crees' => $c, 'mis_a_jour' => 0];
    }

    /**
     * Copie générique par clé(s) naturelle(s), avec FK re-mappées. Fusion sans
     * écrasement : si la ligne existe déjà chez la cible, on ne la modifie pas.
     *
     * @param  list<string>  $cles        colonnes de la clé naturelle
     * @param  list<string>  $attrs       colonnes copiées à la création
     * @param  array<string, string>  $fks  colonne FK => nom de map (ancien id → nouvel id)
     */
    private function copierSimple(array $lignes, string $modele, string $mapNom, array $cles, array $attrs, array $fks): array
    {
        $c = 0;
        foreach ($lignes as $l) {
            $recherche = [];
            foreach ($cles as $k) {
                $recherche[$k] = $l[$k];
            }
            $valeurs = collect($l)->only($attrs)->all();
            foreach ($fks as $col => $nom) {
                $valeurs[$col] = $l[$col] === null ? null : ($this->map[$nom][$l[$col]] ?? null);
            }
            $t = $modele::firstOrCreate($recherche, $valeurs);
            $t->wasRecentlyCreated ? $c++ : null;
            $this->map[$mapNom][$l['id']] = $t->id;
        }

        return ['crees' => $c, 'mis_a_jour' => 0];
    }

    /** Fonctions : clé = nom (unique) ; le code (F1/F2…) est auto-attribué par la cible, non recopié. */
    private function copierFonctions(array $lignes): array
    {
        $c = 0;
        foreach ($lignes as $l) {
            $t = Fonction::firstOrCreate(
                ['nom' => $l['nom']],
                collect($l)->only(['nom_en', 'famille', 'niveau', 'administrative', 'est_chef'])->all(),
            );
            $t->wasRecentlyCreated ? $c++ : null;
            $this->map['fonction'][$l['id']] = $t->id;
        }

        return ['crees' => $c, 'mis_a_jour' => 0];
    }

    /** Modules : clé (specialite_id, niveau, code) ; met à jour les attributs si le module existe déjà. */
    private function copierModules(array $lignes): array
    {
        $c = 0;
        $m = 0;
        foreach ($lignes as $l) {
            $specialiteId = $this->map['specialite'][$l['specialite_id']] ?? null;
            if ($specialiteId === null) {
                continue; // spécialité non copiée → module ignoré
            }
            $disciplineId = $l['discipline_id'] === null ? null : ($this->map['discipline'][$l['discipline_id']] ?? null);
            $attrs = [
                'intitule' => $l['intitule'], 'bloc' => $l['bloc'], 'volume_horaire' => $l['volume_horaire'],
                'credit' => $l['credit'], 'ordre' => $l['ordre'], 'discipline_id' => $disciplineId,
            ];
            $existant = Module::where('specialite_id', $specialiteId)->where('niveau', $l['niveau'])->where('code', $l['code'])->first();
            if ($existant) {
                $existant->update($attrs);
                $m++;
                $t = $existant;
            } else {
                $t = Module::create(['specialite_id' => $specialiteId, 'niveau' => $l['niveau'], 'code' => $l['code'], ...$attrs]);
                $c++;
            }
            $this->map['module'][$l['id']] = $t->id;
        }

        return ['crees' => $c, 'mis_a_jour' => $m];
    }

    private function copierClasses(array $lignes): array
    {
        $c = 0;
        foreach ($lignes as $l) {
            $valeurs = collect($l)->only(['nom', 'niveau', 'option', 'specialite', 'effectif', 'systeme_notation'])->all();
            $valeurs['specialite_id'] = $l['specialite_id'] === null ? null : ($this->map['specialite'][$l['specialite_id']] ?? null);
            $valeurs['effectif'] = 0; // effectif recalculé sur les inscriptions, qui ne sont pas copiées
            $t = Classe::firstOrCreate(['code' => $l['code']], $valeurs);
            $t->wasRecentlyCreated ? $c++ : null;
            $this->map['classe'][$l['id']] = $t->id;
        }

        return ['crees' => $c, 'mis_a_jour' => 0];
    }

    private function copierClasseModule(array $lignes): array
    {
        $c = 0;
        $m = 0;
        foreach ($lignes as $l) {
            $classeId = $this->map['classe'][$l['classe_id']] ?? null;
            $moduleId = $this->map['module'][$l['module_id']] ?? null;
            if ($classeId === null || $moduleId === null) {
                continue;
            }
            $attrs = ['credit' => $l['credit'], 'volume_horaire' => $l['volume_horaire'], 'trimestres' => $l['trimestres'], 'ordre' => $l['ordre'], 'enseignant_id' => null];
            $existant = ClasseModule::where('classe_id', $classeId)->where('module_id', $moduleId)->first();
            if ($existant) {
                $existant->update($attrs);
                $m++;
            } else {
                ClasseModule::create(['classe_id' => $classeId, 'module_id' => $moduleId, ...$attrs]);
                $c++;
            }
        }

        return ['crees' => $c, 'mis_a_jour' => $m];
    }

    private function copierClasseDiscipline(array $lignes): array
    {
        $c = 0;
        $m = 0;
        foreach ($lignes as $l) {
            $classeId = $this->map['classe'][$l['classe_id']] ?? null;
            $disciplineId = $this->map['discipline'][$l['discipline_id']] ?? null;
            if ($classeId === null || $disciplineId === null) {
                continue;
            }
            $attrs = ['coefficient' => $l['coefficient'], 'ordre' => $l['ordre'], 'enseignant_id' => null];
            $existant = ClasseDiscipline::where('classe_id', $classeId)->where('discipline_id', $disciplineId)->first();
            if ($existant) {
                $existant->update($attrs);
                $m++;
            } else {
                ClasseDiscipline::create(['classe_id' => $classeId, 'discipline_id' => $disciplineId, ...$attrs]);
                $c++;
            }
        }

        return ['crees' => $c, 'mis_a_jour' => $m];
    }

    /**
     * Rattache un pivot many-to-many sans détacher. Les deux ids sont re-mappés ;
     * une entrée dont l'un des côtés n'a pas été copié est ignorée.
     *
     * @param  array<string, string>  $cols  colonne pivot => nom de map
     */
    private function copierPivot(array $lignes, string $table, array $cols): void
    {
        [$colA, $colB] = array_keys($cols);
        [$mapA, $mapB] = array_values($cols);
        foreach ($lignes as $l) {
            $a = $this->map[$mapA][$l[$colA]] ?? null;
            $b = $this->map[$mapB][$l[$colB]] ?? null;
            if ($a === null || $b === null) {
                continue;
            }
            DB::table($table)->insertOrIgnore([$colA => $a, $colB => $b, 'created_at' => now(), 'updated_at' => now()]);
        }
    }

    /** Comptes : rapprochés par email, hash de mot de passe conservé, accréditation re-mappée. */
    private function copierUsers(array $lignes): array
    {
        $c = 0;
        foreach ($lignes as $l) {
            if (User::where('email', $l['email'])->exists()) {
                continue; // un compte de cet email existe déjà (ex. la direction seedée) : on ne le touche pas
            }
            $accId = $l['accreditation_id'] === null ? null : ($this->map['accreditation'][$l['accreditation_id']] ?? null);
            User::create([
                'name' => $l['name'],
                'email' => $l['email'],
                'password' => $l['password'],
                'accreditation_id' => $accId,
                'enseignant_id' => null,
            ]);
            $c++;
        }

        return ['crees' => $c, 'mis_a_jour' => 0];
    }

    /**
     * Config : la valeur de la source prime (updateOrCreate) — l'intention est
     * d'aligner la cible sur les réglages de la source.
     *
     * @param  list<string>  $cles
     * @param  list<string>  $attrs
     */
    private function copierConfig(array $lignes, string $modele, array $cles, array $attrs): array
    {
        $c = 0;
        $m = 0;
        foreach ($lignes as $l) {
            $recherche = [];
            foreach ($cles as $k) {
                $recherche[$k] = $l[$k];
            }
            $existant = $modele::where($recherche)->first();
            $modele::updateOrCreate($recherche, collect($l)->only($attrs)->all());
            $existant ? $m++ : $c++;
        }

        return ['crees' => $c, 'mis_a_jour' => $m];
    }
}
