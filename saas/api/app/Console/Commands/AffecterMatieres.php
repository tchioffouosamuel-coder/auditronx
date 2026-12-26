<?php

namespace App\Console\Commands;

use App\Models\Central\Etablissement;
use App\Models\Classe;
use App\Models\ClasseDiscipline;
use App\Models\Discipline;
use App\Models\Enseignant;
use App\Tenancy\TenantManager;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Affecte les matières (pivot classe_discipline) aux classes d'un établissement
 * à partir d'un export JSON « matières par classe » (coefficient + enseignant).
 *
 *   php artisan auditron:affecter-matieres affectations.json --etablissement=LTM
 *   php artisan auditron:affecter-matieres affectations.json --etablissement=LTM --dry-run
 *
 * Chaque entrée du JSON : { classe, niveau, matiere, coefficient, enseignant }.
 * Le code de classe et les noms (matière, enseignant) sont rapprochés de façon
 * tolérante (casse, accents, espaces multiples). Les classes de Seconde sont
 * ignorées par sécurité (elles relèvent de l'APC, pas des matières).
 *
 * Remplacement par classe : pour chaque classe présente dans le fichier, la
 * liste de ses matières est reconstruite à partir du fichier (source de
 * vérité). Les classes absentes du fichier ne sont pas touchées.
 */
class AffecterMatieres extends Command
{
    protected $signature = 'auditron:affecter-matieres
        {fichier : Chemin du JSON des affectations}
        {--etablissement=* : Codes des établissements (défaut : tous les actifs)}
        {--dry-run : Afficher ce qui serait fait sans rien écrire}';

    protected $description = 'Affecte les matières (coefficient + enseignant) aux classes depuis un JSON.';

    public function handle(TenantManager $tenants): int
    {
        $chemin = $this->argument('fichier');
        if (! is_file($chemin)) {
            $this->error("Fichier introuvable : {$chemin}");

            return self::FAILURE;
        }

        $lignes = json_decode((string) file_get_contents($chemin), true);
        if (! is_array($lignes)) {
            $this->error('JSON invalide.');

            return self::FAILURE;
        }

        // Regroupement par code de classe (normalisé), Seconde exclue.
        $parClasse = [];
        foreach ($lignes as $l) {
            $niveau = $this->normNom((string) ($l['niveau'] ?? ''));
            $code = $this->normCode((string) ($l['classe'] ?? ''));
            if ($code === '' || $niveau === '2NDE' || str_starts_with($code, '2NDE_')) {
                continue;
            }
            $parClasse[$code][] = $l;
        }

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

        $sec = $this->option('dry-run') ? ' [DRY-RUN]' : '';
        foreach ($etablissements as $etablissement) {
            $this->line("→ [{$etablissement->code}] affectation des matières{$sec}");
            try {
                $tenants->execute($etablissement, fn () => $this->traiter($parClasse));
            } catch (Throwable $e) {
                $this->error("  ✗ {$etablissement->code} : {$e->getMessage()}");
            }
        }

        return self::SUCCESS;
    }

    /** @param array<string, array<int, array<string, mixed>>> $parClasse */
    private function traiter(array $parClasse): void
    {
        $dryRun = (bool) $this->option('dry-run');

        // Index du tenant.
        $classes = Classe::all()->keyBy(fn ($c) => $this->normCode((string) $c->code));
        $disciplines = Discipline::all()->keyBy(fn ($d) => $this->normNom((string) $d->nom));
        $alias = $this->aliasMatieres();
        $enseignantIndex = Enseignant::all()
            ->map(fn ($e) => ['id' => $e->id, 'set' => $this->tokens((string) $e->nom)])
            ->all();

        $classesTouchees = 0;
        $matieresInserees = 0;
        $classesAbsentes = [];
        $disciplinesInconnues = [];
        $enseignantsInconnus = [];
        $sansEnseignant = 0;

        foreach ($parClasse as $codeClasse => $lignes) {
            $classe = $classes->get($codeClasse);
            if (! $classe) {
                $classesAbsentes[$codeClasse] = true;
                continue;
            }

            // Résout les matières de la classe (dédoublonnées par discipline).
            $aInserer = [];
            foreach ($lignes as $l) {
                $normMat = $this->normNom((string) ($l['matiere'] ?? ''));
                $normMat = $alias[$normMat] ?? $normMat;
                $discipline = $disciplines->get($normMat);
                if (! $discipline) {
                    $disciplinesInconnues[trim((string) ($l['matiere'] ?? ''))] = true;
                    continue;
                }
                $nomEnseignant = trim((string) ($l['enseignant'] ?? ''));
                $enseignantId = $nomEnseignant !== '' ? $this->resoudreEnseignant($nomEnseignant, $enseignantIndex) : null;
                if ($nomEnseignant !== '' && ! $enseignantId) {
                    $enseignantsInconnus[$nomEnseignant] = true;
                }

                $aInserer[$discipline->id] = [
                    'coefficient' => max(0.5, (float) ($l['coefficient'] ?? 1)),
                    'enseignant_id' => $enseignantId,
                ];
                if (! $enseignantId) {
                    $sansEnseignant++;
                }
            }

            if ($aInserer === []) {
                continue;
            }

            $classesTouchees++;
            $matieresInserees += count($aInserer);

            if ($dryRun) {
                continue;
            }

            DB::transaction(function () use ($classe, $aInserer) {
                $classe->matieres()->delete();
                $ordre = 0;
                foreach ($aInserer as $disciplineId => $infos) {
                    ClasseDiscipline::create([
                        'classe_id' => $classe->id,
                        'discipline_id' => $disciplineId,
                        'coefficient' => $infos['coefficient'],
                        'enseignant_id' => $infos['enseignant_id'],
                        'ordre' => ++$ordre,
                    ]);
                }
            });
        }

        $this->info("  Classes affectées : {$classesTouchees} · matières posées : {$matieresInserees} · sans enseignant : {$sansEnseignant}");
        if ($classesAbsentes !== []) {
            $this->warn('  Classes du fichier absentes du tenant ('.count($classesAbsentes).') : '.implode(', ', array_keys($classesAbsentes)));
        }
        if ($disciplinesInconnues !== []) {
            $this->warn('  Matières non trouvées ('.count($disciplinesInconnues).') : '.implode(' | ', array_keys($disciplinesInconnues)));
        }
        if ($enseignantsInconnus !== []) {
            $this->warn('  Enseignants non trouvés ('.count($enseignantsInconnus).') : '.implode(' | ', array_slice(array_keys($enseignantsInconnus), 0, 40)).(count($enseignantsInconnus) > 40 ? ' …' : ''));
        }
    }

    /** Code de classe normalisé : majuscules, espaces/underscores/tirets → un underscore. */
    private function normCode(string $s): string
    {
        return strtoupper(preg_replace('/[\s_-]+/', '_', trim($s)) ?? '');
    }

    /**
     * Alias de matières dont le libellé diffère entre l'export et le catalogue.
     * Clés et valeurs sont normalisées (normNom).
     *
     * @return array<string, string>
     */
    private function aliasMatieres(): array
    {
        return [
            'E P S SPORT' => 'E P S EDUCATION PHYSIQUE ET SPORTIVE',
            'TECHNO SCHEMA' => 'TECHNO SCHEMA ELECTRONIQUE',
        ];
    }

    /** Honorifiques et mentions ignorés dans la comparaison des noms. */
    private const HONORIFIQUES = ['DR', 'EPSE', 'EPOUSE', 'EP', 'MR', 'MME', 'MLLE', 'M'];

    /** Jeu de tokens significatifs d'un nom (sans honorifiques), trié et unique. */
    private function tokens(string $nom): array
    {
        $tokens = array_values(array_filter(
            explode(' ', $this->normNom($nom)),
            fn ($t) => $t !== '' && ! in_array($t, self::HONORIFIQUES, true),
        ));
        $tokens = array_values(array_unique($tokens));
        sort($tokens);

        return $tokens;
    }

    /**
     * Résout l'enseignant par tokens : correspondance exacte du jeu de tokens,
     * sinon sous-ensemble (l'un inclus dans l'autre, ≥ 2 tokens communs). On
     * n'accepte que si le résultat est unique (sinon on laisse vide).
     *
     * @param  array<int, array{id:int, set:array<int,string>}>  $index
     */
    private function resoudreEnseignant(string $nom, array $index): ?int
    {
        $cible = $this->tokens($nom);
        if ($cible === []) {
            return null;
        }

        $exacts = array_values(array_filter($index, fn ($e) => $e['set'] === $cible));
        if (count($exacts) === 1) {
            return $exacts[0]['id'];
        }
        if (count($exacts) > 1) {
            return null; // homonymes exacts : on n'arbitre pas
        }

        $sousEnsembles = array_values(array_filter($index, function ($e) use ($cible) {
            $commun = array_values(array_intersect($e['set'], $cible));
            if (count($commun) < 2) {
                return false;
            }

            // L'un est inclus dans l'autre (tous les tokens communs = l'un des deux jeux).
            return $commun === $e['set'] || $commun === $cible;
        }));

        return count($sousEnsembles) === 1 ? $sousEnsembles[0]['id'] : null;
    }

    /** Nom normalisé : majuscules, sans accents, espaces/ponctuation condensés. */
    private function normNom(string $s): string
    {
        $s = trim($s);
        $accents = ['À','Á','Â','Ã','Ä','Å','à','á','â','ã','ä','å','É','È','Ê','Ë','é','è','ê','ë','Î','Ï','Í','Ì','î','ï','í','ì','Ô','Ö','Ò','Ó','ô','ö','ò','ó','Û','Ü','Ù','Ú','û','ü','ù','ú','Ç','ç','Ñ','ñ'];
        $sans = ['A','A','A','A','A','A','A','A','A','A','A','A','E','E','E','E','E','E','E','E','I','I','I','I','I','I','I','I','O','O','O','O','O','O','O','O','U','U','U','U','U','U','U','U','C','C','N','N'];
        $s = str_replace($accents, $sans, $s);
        $s = mb_strtoupper($s, 'UTF-8');
        $s = preg_replace('/[^A-Z0-9]+/', ' ', $s) ?? '';

        return trim(preg_replace('/\s+/', ' ', $s) ?? '');
    }
}
