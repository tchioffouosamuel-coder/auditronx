<?php

namespace App\Console\Commands;

use App\Models\Central\Etablissement;
use App\Models\Ferie;
use App\Tenancy\TenantManager;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Throwable;

/**
 * Crée/actualise les jours fériés d'un établissement (ou de tous) à partir d'un
 * JSON — typiquement dérivé du calendrier scolaire officiel. Multi-tenant :
 * toutes les bases provisionnées reçoivent la même liste nationale.
 *
 * JSON = tableau d'objets { "date": "YYYY-MM-DD", "libelle": "…",
 * "description"?: "…" }.
 *
 *   php artisan auditron:importer-feries database/data/feries-2026-2027.json
 *   php artisan auditron:importer-feries fichier.json --etablissement=LTM --etablissement=TEST
 *
 * Idempotent : upsert par date (la date est unique). --dry-run n'écrit rien.
 */
class ImporterFeries extends Command
{
    protected $signature = 'auditron:importer-feries
        {fichier : JSON des jours fériés}
        {--etablissement=* : Codes des établissements (défaut : tous les provisionnés)}
        {--dry-run : Afficher ce qui serait fait sans rien écrire}';

    protected $description = 'Crée/actualise les jours fériés (JSON) dans les établissements, par upsert sur la date.';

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

        // Normalise et valide les entrées une seule fois (la liste est identique
        // pour tous les tenants) : une date illisible est signalée, pas importée.
        $feries = [];
        foreach ($lignes as $i => $ligne) {
            $date = $this->dateOuNull($ligne['date'] ?? null);
            $libelle = trim((string) ($ligne['libelle'] ?? ''));
            if ($date === null || $libelle === '') {
                $this->warn('  Entrée ignorée (date ou libellé manquant) : #'.$i);
                continue;
            }
            // Dernière occurrence d'une date gagne (la date est unique en base).
            $feries[$date] = [
                'libelle' => $libelle,
                'description' => $this->texteOuNull($ligne['description'] ?? null),
            ];
        }

        if ($feries === []) {
            $this->warn('Aucun jour férié valide dans le fichier.');

            return self::SUCCESS;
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

        $dryRun = (bool) $this->option('dry-run');
        $sec = $dryRun ? ' [DRY-RUN]' : '';
        $this->line(count($feries)." jours fériés → ".$etablissements->count()." établissement(s){$sec}");

        foreach ($etablissements as $etablissement) {
            try {
                $tenants->execute($etablissement, function () use ($etablissement, $feries, $dryRun) {
                    if ($dryRun) {
                        $existants = Ferie::whereIn('date', array_keys($feries))->count();
                        $this->info("  [{$etablissement->code}] {$existants} déjà présents sur ".count($feries)." · ".(count($feries) - $existants)." à créer");

                        return;
                    }

                    $crees = 0;
                    $maj = 0;
                    foreach ($feries as $date => $data) {
                        $ferie = Ferie::updateOrCreate(['date' => $date], $data);
                        $ferie->wasRecentlyCreated ? $crees++ : $maj++;
                    }
                    $this->info("  [{$etablissement->code}] {$crees} créés · {$maj} mis à jour");
                });
            } catch (Throwable $e) {
                $this->error("  ✗ {$etablissement->code} : {$e->getMessage()}");
            }
        }

        return self::SUCCESS;
    }

    private function dateOuNull(mixed $v): ?string
    {
        if (! is_string($v) || trim($v) === '') {
            return null;
        }
        try {
            return Carbon::parse($v)->toDateString();
        } catch (Throwable) {
            return null;
        }
    }

    private function texteOuNull(mixed $v): ?string
    {
        $v = is_string($v) ? trim($v) : $v;

        return $v === '' || $v === null ? null : (string) $v;
    }
}
