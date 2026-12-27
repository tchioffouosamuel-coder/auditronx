<?php

namespace App\Console\Commands;

use App\Models\Central\Etablissement;
use App\Services\AnneeScolaire;
use App\Services\ProgrammeOfficielImporteur;
use App\Services\ProgressionMaterialiser;
use App\Tenancy\TenantManager;
use Illuminate\Console\Command;
use Throwable;

/**
 * Remplit le référentiel « programme officiel » (programmes_officiels +
 * lecons_officielles) à partir des fiches de progression, puis — en option — le
 * matérialise en projection par classe.
 *
 * Deux sources possibles, non exclusives :
 *
 *   1. Un JSON de référentiels (une entrée par discipline/spécialité/niveau) :
 *        php artisan auditron:importer-programmes-officiels referentiels.json --etablissement=LTM
 *
 *   2. --depuis-progressions : dérive l'officiel des ProgressionLecon déjà
 *      injectées par classe (1A Maths/Français/Anglais/ECM…), sans retranscrire
 *      les fiches. Pour chaque (discipline, spécialité|niveau) on prend la
 *      classe la mieux renseignée comme modèle :
 *        php artisan auditron:importer-programmes-officiels --depuis-progressions --etablissement=LTM
 *
 * --materialiser lance la projection par classe à la fin (voir
 * auditron:materialiser-progressions). --annee force l'année scolaire cible.
 *
 * Idempotent (updateOrCreate) ; --dry-run n'écrit rien.
 */
class ImporterProgrammesOfficiels extends Command
{
    protected $signature = 'auditron:importer-programmes-officiels
        {fichier? : JSON des référentiels officiels}
        {--depuis-progressions : Dérive l\'officiel des ProgressionLecon déjà injectées}
        {--materialiser : Projette l\'officiel sur les classes après l\'import}
        {--annee= : Année scolaire cible (défaut : année courante)}
        {--etablissement=* : Codes des établissements (défaut : tous les provisionnés)}
        {--dry-run : Afficher ce qui serait fait sans rien écrire}';

    protected $description = 'Remplit le référentiel des programmes officiels (JSON ou dérivation) et le matérialise par classe.';

    public function handle(TenantManager $tenants, ProgrammeOfficielImporteur $importeur, ProgressionMaterialiser $materialiser): int
    {
        $chemin = $this->argument('fichier');
        $depuis = (bool) $this->option('depuis-progressions');

        if (! $chemin && ! $depuis) {
            $this->error('Fournir un fichier JSON ou l\'option --depuis-progressions.');

            return self::FAILURE;
        }

        $lignes = [];
        if ($chemin) {
            if (! is_file($chemin)) {
                $this->error("Fichier introuvable : {$chemin}");

                return self::FAILURE;
            }
            $lignes = json_decode((string) file_get_contents($chemin), true);
            if (! is_array($lignes)) {
                $this->error('JSON invalide.');

                return self::FAILURE;
            }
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

        $annee = AnneeScolaire::normalise((string) $this->option('annee')) ?? AnneeScolaire::courante();
        $dryRun = (bool) $this->option('dry-run');
        $sec = $dryRun ? ' [DRY-RUN]' : '';

        foreach ($etablissements as $etablissement) {
            $this->line("→ [{$etablissement->code}] programmes officiels{$sec}");
            try {
                $tenants->execute($etablissement, function () use ($importeur, $materialiser, $lignes, $depuis, $annee, $dryRun) {
                    $referentiels = $importeur->preparer($lignes, $depuis, $annee);
                    foreach ($importeur->avertissements() as $a) {
                        $this->warn('  '.$a);
                    }
                    if ($referentiels === []) {
                        $this->warn('  Aucun référentiel à importer.');

                        return;
                    }

                    if ($dryRun) {
                        $lecons = array_sum(array_map(fn ($r) => count($r['lecons']), $referentiels));
                        $this->info('  Référentiels : '.count($referentiels)." · leçons : {$lecons}");

                        return;
                    }

                    $res = $importeur->persister($referentiels);
                    $this->info("  Référentiels : {$res['referentiels']} · leçons officielles : {$res['lecons']}");

                    if ($this->option('materialiser')) {
                        $proj = $materialiser->pourTenant($annee);
                        $this->info("  Matérialisation : {$proj['classes']} classes · {$proj['lecons']} leçons projetées");
                    }
                });
            } catch (Throwable $e) {
                $this->error("  ✗ {$etablissement->code} : {$e->getMessage()}");
            }
        }

        return self::SUCCESS;
    }
}
