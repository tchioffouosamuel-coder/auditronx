<?php

namespace App\Console\Commands;

use App\Models\Central\Etablissement;
use App\Tenancy\TenantManager;
use Database\Seeders\AccreditationCatalogueSeeder;
use Illuminate\Console\Command;
use Throwable;

/**
 * Pose le catalogue des rôles de l'administration scolaire (Chapitre IX,
 * Art. 32) dans chaque établissement déjà provisionné.
 *
 *   php artisan auditron:accreditations-seed
 *   php artisan auditron:accreditations-seed --etablissement=LTM
 *
 * Idempotent et non destructif (firstOrCreate, voir AccreditationCatalogueSeeder) :
 * relançable sans risque, ne touche pas aux accréditations existantes ni à
 * leurs rattachements. Un échec sur un établissement n'arrête pas les autres.
 */
class AccreditationsSeed extends Command
{
    protected $signature = 'auditron:accreditations-seed
        {--etablissement=* : Limiter à ces codes (défaut : tous les établissements actifs)}
        {--inclure-suspendus : Inclure aussi les établissements suspendus}';

    protected $description = 'Seed le catalogue des rôles de l\'administration scolaire (Art. 32) dans chaque établissement.';

    public function handle(TenantManager $tenants): int
    {
        $etablissements = $this->etablissements();

        if ($etablissements->isEmpty()) {
            $this->warn('Aucun établissement ne correspond.');

            return self::SUCCESS;
        }

        $echecs = [];

        foreach ($etablissements as $etablissement) {
            $this->line("→ [{$etablissement->code}] catalogue des rôles");

            try {
                $tenants->execute($etablissement, function () {
                    app(AccreditationCatalogueSeeder::class)->run();
                });
            } catch (Throwable $e) {
                $echecs[$etablissement->code] = $e->getMessage();
                $this->error("  ✗ {$etablissement->code} : {$e->getMessage()}");
            }
        }

        foreach ($echecs as $code => $message) {
            $this->error("Échec {$code} : {$message}");
        }

        return $echecs === [] ? self::SUCCESS : self::FAILURE;
    }

    /** @return \Illuminate\Support\Collection<int, Etablissement> */
    private function etablissements()
    {
        $codes = array_map(
            fn ($code) => Etablissement::normaliseCode($code),
            (array) $this->option('etablissement')
        );

        $statuts = $this->option('inclure-suspendus')
            ? [Etablissement::STATUT_ACTIF, Etablissement::STATUT_SUSPENDU]
            : [Etablissement::STATUT_ACTIF];

        return Etablissement::query()
            ->whereNotNull('provisionne_le')
            ->when($codes !== [], fn ($q) => $q->whereIn('code', $codes))
            ->when($codes === [], fn ($q) => $q->whereIn('statut', $statuts))
            ->orderBy('code')
            ->get();
    }
}
