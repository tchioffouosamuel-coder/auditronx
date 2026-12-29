<?php

namespace App\Console\Commands;

use App\Models\Central\Etablissement;
use App\Models\Classe;
use App\Models\ClasseDiscipline;
use App\Models\Inscription;
use App\Models\NoteDiscipline;
use App\Tenancy\TenantManager;
use Illuminate\Console\Command;
use Throwable;

/**
 * Importe les notes de l'ancien système (classique) à partir d'un JSON dérivé
 * des synthèses trimestrielles (SYGEST). Une note /20 par (inscription, matière
 * de la classe, trimestre, séquence) → table notes_disciplines.
 *
 * JSON attendu :
 *   {
 *     "trimestre": 1,
 *     "classes": [
 *       { "classe": "Tle F5",
 *         "eleves": [
 *           { "nom": "...",
 *             "notes": [ { "discipline": "Anglais", "sequence": 1, "note": 11.0 }, ... ] }
 *         ] }
 *     ]
 *   }
 *
 *   php artisan auditron:importer-notes-classiques notes-t1.json --etablissement=LTM --etablissement=TEST
 *
 * Matching : classe par nom exact ; élève par nom complet
 * (deux homonymes dans la classe : ligne écartée) ; matière (discipline)
 * par nom insensible aux espaces, avec l'alias E.P.S et un repli préfixe unique
 * (en-têtes SYGEST tronqués). Idempotent (upsert) ; les notes verrouillées (un
 * bulletin validé) ne sont jamais écrasées. --dry-run n'écrit rien.
 */
class ImporterNotesClassiques extends Command
{
    protected $signature = 'auditron:importer-notes-classiques
        {fichier : JSON des notes (synthèses)}
        {--trimestre= : Force le trimestre (défaut : celui du JSON)}
        {--etablissement=* : Codes des établissements (défaut : tous les provisionnés)}
        {--dry-run : Afficher ce qui serait fait sans rien écrire}';

    protected $description = 'Importe les notes classiques (/20 par séquence) depuis un JSON de synthèses, par upsert.';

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

        $trimestre = (int) ($this->option('trimestre') ?: ($data['trimestre'] ?? 1));
        $dryRun = (bool) $this->option('dry-run');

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

        $sec = $dryRun ? ' [DRY-RUN]' : '';
        $this->line('Trimestre '.$trimestre.' · '.count($data['classes']).' classes → '.$etablissements->count()." établissement(s){$sec}");

        foreach ($etablissements as $etablissement) {
            try {
                $tenants->execute($etablissement, function () use ($etablissement, $data, $trimestre, $dryRun) {
                    $res = $this->importerTenant($data['classes'], $trimestre, $dryRun);
                    $this->info(sprintf(
                        '  [%s] notes %s: %d · élèves non trouvés: %d · disciplines non matchées: %d · classes absentes: %d',
                        $etablissement->code,
                        $dryRun ? 'importables' : 'écrites',
                        $res['notes'],
                        $res['eleves_absents'],
                        $res['disc_absentes'],
                        $res['classes_absentes'],
                    ));
                    foreach (array_slice($res['avertissements'], 0, 15) as $a) {
                        $this->warn('    '.$a);
                    }
                    if (count($res['avertissements']) > 15) {
                        $this->warn('    … +'.(count($res['avertissements']) - 15).' autres avertissements');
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
     * @return array{notes:int, eleves_absents:int, disc_absentes:int, classes_absentes:int, avertissements:array<int,string>}
     */
    private function importerTenant(array $classes, int $trimestre, bool $dryRun): array
    {
        $notes = 0;
        $elevesAbsents = 0;
        $discAbsentes = 0;
        $classesAbsentes = 0;
        $avert = [];
        $discVues = [];

        foreach ($classes as $c) {
            $nomClasse = (string) ($c['classe'] ?? '');
            $classe = Classe::where('nom', $nomClasse)->first();
            if (! $classe) {
                $classesAbsentes++;
                $avert[] = "Classe absente : {$nomClasse}";
                continue;
            }

            // Index des matières de la classe : nom normalisé (sans espaces) → id.
            $matieres = ClasseDiscipline::with('discipline')->where('classe_id', $classe->id)->get();
            $parNom = [];
            $epsId = null;
            foreach ($matieres as $m) {
                if (! $m->discipline) {
                    continue;
                }
                $n = $this->norm($m->discipline->nom);
                $parNom[str_replace(' ', '', $n)] = $m->id;
                if (str_starts_with($n, 'E P S') || str_starts_with(str_replace(' ', '', $n), 'EPS')) {
                    $epsId = $m->id;
                }
            }

            // Index des inscriptions de la classe par nom normalisé ; un nom porté
            // par deux élèves ne désigne personne.
            $parEleve = [];
            foreach (Inscription::with('eleve')->where('classe_id', $classe->id)->get() as $ins) {
                $cle = $this->norm((string) $ins->eleve?->nom_complet);
                $parEleve[$cle] = array_key_exists($cle, $parEleve) ? null : $ins->id;
            }

            foreach ((array) ($c['eleves'] ?? []) as $el) {
                $inscriptionId = $parEleve[$this->norm((string) ($el['nom'] ?? ''))] ?? null;
                if (! $inscriptionId) {
                    $elevesAbsents++;
                    continue;
                }

                foreach ((array) ($el['notes'] ?? []) as $n) {
                    $note = $n['note'] ?? null;
                    if (! is_numeric($note) || $note < 0 || $note > 20) {
                        continue;
                    }
                    $sequence = (int) ($n['sequence'] ?? 0);
                    if ($sequence < 1) {
                        continue;
                    }
                    $matiereId = $this->resoudreMatiere((string) ($n['discipline'] ?? ''), $parNom, $epsId);
                    if (! $matiereId) {
                        $cle = $nomClasse.' :: '.trim((string) ($n['discipline'] ?? ''));
                        if (! isset($discVues[$cle])) {
                            $discVues[$cle] = true;
                            $discAbsentes++;
                            $avert[] = 'Discipline non matchée : '.$cle;
                        }
                        continue;
                    }

                    if ($dryRun) {
                        $notes++;
                        continue;
                    }

                    $existante = NoteDiscipline::where([
                        'inscription_id' => $inscriptionId,
                        'classe_discipline_id' => $matiereId,
                        'trimestre' => $trimestre,
                        'sequence' => $sequence,
                    ])->first();

                    if ($existante && $existante->verrouillee_at !== null) {
                        continue; // note verrouillée par un bulletin validé : on n'écrase pas
                    }

                    NoteDiscipline::updateOrCreate(
                        [
                            'inscription_id' => $inscriptionId,
                            'classe_discipline_id' => $matiereId,
                            'trimestre' => $trimestre,
                            'sequence' => $sequence,
                        ],
                        ['note' => round((float) $note, 2)],
                    );
                    $notes++;
                }
            }
        }

        return [
            'notes' => $notes,
            'eleves_absents' => $elevesAbsents,
            'disc_absentes' => $discAbsentes,
            'classes_absentes' => $classesAbsentes,
            'avertissements' => $avert,
        ];
    }

    /**
     * Résout une discipline de la synthèse vers une matière de la classe :
     * égalité sans espaces, alias E.P.S, puis repli sur un préfixe unique (les
     * en-têtes SYGEST sont parfois tronqués, « TECHNO - SCHEMA » pour
     * « TECHNO -SCHEMA ELECTRONIQUE »).
     *
     * @param  array<string, int>  $parNom
     */
    private function resoudreMatiere(string $discipline, array $parNom, ?int $epsId): ?int
    {
        $n = $this->norm($discipline);
        $compact = str_replace(' ', '', $n);

        if (isset($parNom[$compact])) {
            return $parNom[$compact];
        }
        if ($epsId && (str_starts_with($n, 'E P S') || str_starts_with($compact, 'EPS'))) {
            return $epsId;
        }
        // Repli : préfixe unique (≥ 5 caractères compactés), dans un sens ou l'autre.
        if (strlen($compact) >= 5) {
            $candidats = [];
            foreach ($parNom as $nom => $id) {
                if (str_starts_with($nom, $compact) || str_starts_with($compact, $nom)) {
                    $candidats[$id] = true;
                }
            }
            if (count($candidats) === 1) {
                return array_key_first($candidats);
            }
        }

        return null;
    }

    private function norm(string $s): string
    {
        $s = trim($s);
        $a = ['À','Á','Â','Ã','Ä','à','á','â','ã','ä','É','È','Ê','Ë','é','è','ê','ë','Î','Ï','Í','Ì','î','ï','í','ì','Ô','Ö','Ò','Ó','ô','ö','ò','ó','Û','Ü','Ù','Ú','û','ü','ù','ú','Ç','ç','Ñ','ñ'];
        $b = ['A','A','A','A','A','A','A','A','A','A','E','E','E','E','E','E','E','E','I','I','I','I','I','I','I','I','O','O','O','O','O','O','O','O','U','U','U','U','U','U','U','U','C','C','N','N'];
        $s = str_replace($a, $b, $s);
        $s = mb_strtoupper($s, 'UTF-8');
        $s = preg_replace('/[^A-Z0-9]+/', ' ', $s) ?? '';

        return trim(preg_replace('/\s+/', ' ', $s) ?? '');
    }
}
