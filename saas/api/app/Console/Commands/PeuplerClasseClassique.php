<?php

namespace App\Console\Commands;

use App\Models\Central\Etablissement;
use App\Models\Classe;
use App\Models\ClasseDiscipline;
use App\Models\Discipline;
use App\Models\Eleve;
use App\Models\Enseignant;
use App\Models\Inscription;
use App\Services\AnneeScolaire;
use App\Tenancy\TenantManager;
use Illuminate\Console\Command;
use Throwable;

/**
 * Prépare une classe du système classique à partir d'un JSON (dérivé des
 * exports SYGEST) : passe la classe en `classique`, inscrit ses élèves, et crée
 * ses matières (classe_discipline) avec coefficient et enseignant chargé. Les
 * NOTES ne sont pas touchées ici — elles s'importent ensuite avec
 * `auditron:importer-notes-classiques`.
 *
 * JSON attendu :
 *   { "annee_scolaire": "2026/2027",   // optionnel : défaut année courante
 *     "classes": [
 *       { "classe": "2nde STT",
 *         "eleves": [ {"nom_complet":"ABDOUL GANIOU GONI","sexe":"M",
 *                      "date_naissance":"2008-07-09","lieu_naissance":"MEIGANGA",
 *                      "matricule_national":"233047076","telephone":"675977497"}, ... ],
 *         "matieres": [ {"matiere":"Anglais","coefficient":3,"enseignant":"NGWA JOYCE Epse FOUBA"}, ... ] } ] }
 *
 *   php artisan auditron:peupler-classe-classique peuplement.json --etablissement=LTM --etablissement=TEST --dry-run
 *
 * Idempotent (upsert partout) ; un élève déjà inscrit cette année dans une AUTRE
 * classe n'est pas déplacé (conflit signalé). Enseignant apparié par nom tolérant
 * (accents, ordre, « Epse », initiales, préfixe) ; non apparié → affectation vide
 * et avertissement.
 */
class PeuplerClasseClassique extends Command
{
    protected $signature = 'auditron:peupler-classe-classique
        {fichier : JSON de peuplement}
        {--annee= : Force l\'année scolaire (défaut : courante)}
        {--etablissement=* : Codes des établissements (défaut : tous les provisionnés)}
        {--dry-run : Afficher ce qui serait fait sans rien écrire}';

    protected $description = 'Peuple une classe classique : élèves inscrits + matières (coefficient, enseignant), par upsert.';

    public function handle(TenantManager $tenants): int
    {
        $chemin = $this->argument('fichier');
        if (! is_file($chemin)) {
            $this->error("Fichier introuvable : {$chemin}");

            return self::FAILURE;
        }
        $data = json_decode((string) file_get_contents($chemin), true);
        if (! is_array($data) || ! isset($data['classes']) || ! is_array($data['classes'])) {
            $this->error('JSON invalide (clé "classes" manquante).');

            return self::FAILURE;
        }

        $dryRun = (bool) $this->option('dry-run');
        $annee = (string) ($this->option('annee') ?: ($data['annee_scolaire'] ?? AnneeScolaire::courante()));

        $codes = array_map(fn ($c) => Etablissement::normaliseCode($c), (array) $this->option('etablissement'));
        $etablissements = Etablissement::query()
            ->whereNotNull('provisionne_le')
            ->when($codes !== [], fn ($q) => $q->whereIn('code', $codes))
            ->orderBy('code')
            ->get();

        if ($etablissements->isEmpty()) {
            $this->warn('Aucun établissement ne correspond.');

            return self::SUCCESS;
        }

        $this->line('Année '.$annee.' · '.count($data['classes']).' classes → '.$etablissements->count().' établissement(s)'.($dryRun ? ' [DRY-RUN]' : ''));

        foreach ($etablissements as $etablissement) {
            try {
                $tenants->execute($etablissement, function () use ($etablissement, $data, $annee, $dryRun) {
                    $res = $this->peuplerTenant($data['classes'], $annee, $dryRun);
                    $this->info(sprintf(
                        '  [%s] élèves créés:%d inscrits:%d · matières:%d · profs appariés:%d/%d',
                        $etablissement->code,
                        $res['eleves_crees'], $res['inscriptions'], $res['matieres'],
                        $res['profs_ok'], $res['profs_total'],
                    ));
                    foreach (array_slice($res['avertissements'], 0, 30) as $a) {
                        $this->warn('    '.$a);
                    }
                    if (count($res['avertissements']) > 30) {
                        $this->warn('    … +'.(count($res['avertissements']) - 30).' autres avertissements');
                    }
                });
            } catch (Throwable $e) {
                $this->error("  ✗ {$etablissement->code} : {$e->getMessage()}");
            }
        }

        return self::SUCCESS;
    }

    /**
     * @param  array<int, array<string, mixed>>  $classes
     * @return array<string, mixed>
     */
    private function peuplerTenant(array $classes, string $annee, bool $dryRun): array
    {
        $elevesCrees = 0;
        $inscriptions = 0;
        $matieres = 0;
        $profsOk = 0;
        $profsTotal = 0;
        $avert = [];

        $ensTokens = [];
        foreach (Enseignant::query()->pluck('nom', 'id') as $id => $nom) {
            $ensTokens[$id] = $this->tokens((string) $nom);
        }

        foreach ($classes as $c) {
            $nomClasse = (string) ($c['classe'] ?? '');
            $classe = Classe::where('nom', $nomClasse)->first();
            if (! $classe) {
                $avert[] = "Classe absente : {$nomClasse}";
                continue;
            }

            if ($classe->systeme_notation !== 'classique' && ! $dryRun) {
                $classe->systeme_notation = 'classique';
                $classe->save();
            }

            // --- Élèves + inscriptions ---
            foreach ((array) ($c['eleves'] ?? []) as $el) {
                $mat = trim((string) ($el['matricule_national'] ?? '')) ?: null;
                $nomComplet = trim((string) ($el['nom_complet'] ?? ''));
                if ($nomComplet === '') {
                    continue;
                }

                $eleve = null;
                if ($mat) {
                    $eleve = Eleve::where('matricule_national', $mat)->first();
                } else {
                    // Sans matricule : repli sur le nom complet pour ne pas dupliquer.
                    $eleve = Eleve::query()->get()->first(fn (Eleve $e) => $this->norm((string) $e->nom_complet) === $this->norm($nomComplet));
                }

                if (! $eleve) {
                    if ($dryRun) {
                        $elevesCrees++;
                    } else {
                        $eleve = Eleve::create([
                            'matricule_national' => $mat,
                            'nom' => $nomComplet,
                            'prenoms' => null,
                            'sexe' => in_array(strtoupper((string) ($el['sexe'] ?? '')), ['M', 'F'], true) ? strtoupper((string) $el['sexe']) : null,
                            'date_naissance' => $this->dateOuNull((string) ($el['date_naissance'] ?? '')),
                            'lieu_naissance' => trim((string) ($el['lieu_naissance'] ?? '')) ?: null,
                            'telephone' => trim((string) ($el['telephone'] ?? '')) ?: null,
                        ]);
                        $elevesCrees++;
                    }
                }

                // Inscription de l'année : ne pas déplacer un élève déjà inscrit ailleurs.
                $eleveId = $eleve?->id;
                if (! $eleveId && $dryRun) {
                    $inscriptions++; // en dry-run l'élève serait créé ; on compte l'inscription prévue

                    continue;
                }
                if (! $eleveId) {
                    continue;
                }

                $existante = Inscription::where('eleve_id', $eleveId)->where('annee_scolaire', $annee)->first();
                if ($existante && (int) $existante->classe_id !== (int) $classe->id) {
                    $avert[] = "Élève déjà inscrit ailleurs ({$annee}) : {$nomComplet}";
                    continue;
                }
                if ($existante) {
                    continue; // déjà inscrit dans cette classe
                }
                if (! $dryRun) {
                    Inscription::create([
                        'eleve_id' => $eleveId,
                        'classe_id' => $classe->id,
                        'annee_scolaire' => $annee,
                        'statut' => Inscription::STATUT_REGULIER,
                        'actif' => true,
                    ]);
                }
                $inscriptions++;
            }

            // --- Matières (classe_discipline) + affectation ---
            $ordre = 0;
            foreach ((array) ($c['matieres'] ?? []) as $m) {
                $nomMat = trim((string) ($m['matiere'] ?? ''));
                if ($nomMat === '') {
                    continue;
                }
                $ordre++;
                $profsTotal++;

                $discipline = $this->disciplineParNom($nomMat, $dryRun);
                $enseignantId = $this->matchEnseignant((string) ($m['enseignant'] ?? ''), $ensTokens);
                if ($enseignantId) {
                    $profsOk++;
                } else {
                    $avert[] = "Enseignant non apparié [{$nomClasse}] {$nomMat} : ".(string) ($m['enseignant'] ?? '—');
                }

                if ($dryRun || ! $discipline) {
                    $matieres++;
                    continue;
                }

                ClasseDiscipline::updateOrCreate(
                    ['classe_id' => $classe->id, 'discipline_id' => $discipline->id],
                    [
                        'coefficient' => (float) ($m['coefficient'] ?? 1),
                        'enseignant_id' => $enseignantId,
                        'ordre' => $ordre,
                    ],
                );
                $matieres++;
            }
        }

        return [
            'eleves_crees' => $elevesCrees,
            'inscriptions' => $inscriptions,
            'matieres' => $matieres,
            'profs_ok' => $profsOk,
            'profs_total' => $profsTotal,
            'avertissements' => $avert,
        ];
    }

    /** Trouve une discipline par nom normalisé, sinon la crée. */
    private function disciplineParNom(string $nom, bool $dryRun): ?Discipline
    {
        $cible = $this->compact($nom);
        $existante = Discipline::query()->get()->first(fn (Discipline $d) => $this->compact((string) $d->nom) === $cible);
        if ($existante) {
            return $existante;
        }
        if ($dryRun) {
            return null;
        }

        return Discipline::create([
            'nom' => $nom,
            'code' => $this->codeDiscipline($nom),
        ]);
    }

    private function codeDiscipline(string $nom): string
    {
        $base = substr($this->compact($nom), 0, 10) ?: 'DISC';
        $code = $base;
        $i = 2;
        while (Discipline::where('code', $code)->exists()) {
            $code = substr($base, 0, 9).$i;
            $i++;
        }

        return $code;
    }

    private function dateOuNull(string $s): ?string
    {
        return preg_match('/^\d{4}-\d{2}-\d{2}$/', $s) ? $s : null;
    }

    /**
     * Apparie un nom d'enseignant (ordre/accents/« Epse »/initiales variables)
     * à un enseignant existant, par comparaison de jetons avec tolérance de
     * préfixe. Renvoie l'id, ou null si rien d'univoque.
     *
     * @param  array<int, array<int, string>>  $ensTokens  id => jetons
     */
    private function matchEnseignant(string $query, array $ensTokens): ?int
    {
        $q = $this->tokens($query);
        if ($q === []) {
            return null;
        }
        $best = null;
        $meilleur = 0;
        $exaequo = false;
        foreach ($ensTokens as $id => $toks) {
            $score = 0;
            foreach ($q as $qt) {
                foreach ($toks as $et) {
                    if ($this->jetonsEgaux($qt, $et)) {
                        $score++;
                        break;
                    }
                }
            }
            $complet = $score === count($q);
            $eff = $complet ? $score + 100 : $score;
            if ($eff > $meilleur) {
                $meilleur = $eff;
                $best = $id;
                $exaequo = false;
            } elseif ($eff === $meilleur && $eff > 0) {
                $exaequo = true;
            }
        }
        if ($best !== null && ! $exaequo && ($meilleur >= 100 || $meilleur >= 2)) {
            return $best;
        }

        return null;
    }

    private function jetonsEgaux(string $a, string $b): bool
    {
        if ($a === $b) {
            return true;
        }

        return mb_strlen($a) >= 4 && mb_strlen($b) >= 4 && (str_starts_with($a, $b) || str_starts_with($b, $a));
    }

    /** @return array<int, string> */
    private function tokens(string $s): array
    {
        $stop = ['EPSE', 'EPOUSE', 'EP', 'II', 'EPS'];
        $out = [];
        foreach (explode(' ', $this->norm($s)) as $t) {
            if (mb_strlen($t) > 1 && ! in_array($t, $stop, true)) {
                $out[] = $t;
            }
        }

        return $out;
    }

    private function compact(string $s): string
    {
        return str_replace(' ', '', $this->norm($s));
    }

    private function norm(string $s): string
    {
        $s = trim($s);
        $a = ['À', 'Á', 'Â', 'Ã', 'Ä', 'à', 'á', 'â', 'ã', 'ä', 'É', 'È', 'Ê', 'Ë', 'é', 'è', 'ê', 'ë', 'Î', 'Ï', 'Í', 'Ì', 'î', 'ï', 'í', 'ì', 'Ô', 'Ö', 'Ò', 'Ó', 'ô', 'ö', 'ò', 'ó', 'Û', 'Ü', 'Ù', 'Ú', 'û', 'ü', 'ù', 'ú', 'Ç', 'ç', 'Ñ', 'ñ'];
        $b = ['A', 'A', 'A', 'A', 'A', 'A', 'A', 'A', 'A', 'A', 'E', 'E', 'E', 'E', 'E', 'E', 'E', 'E', 'I', 'I', 'I', 'I', 'I', 'I', 'I', 'I', 'O', 'O', 'O', 'O', 'O', 'O', 'O', 'O', 'U', 'U', 'U', 'U', 'U', 'U', 'U', 'U', 'C', 'C', 'N', 'N'];
        $s = str_replace($a, $b, $s);
        $s = mb_strtoupper($s, 'UTF-8');
        $s = preg_replace('/[^A-Z0-9]+/', ' ', $s) ?? '';

        return trim(preg_replace('/\s+/', ' ', $s) ?? '');
    }
}
