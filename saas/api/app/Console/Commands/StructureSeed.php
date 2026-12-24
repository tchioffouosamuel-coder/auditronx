<?php

namespace App\Console\Commands;

use App\Models\Central\Etablissement;
use App\Tenancy\TenantManager;
use Database\Seeders\StructureCatalogueSeeder;
use Illuminate\Console\Command;
use Throwable;

/**
 * Pose (ou met à jour) le catalogue des systèmes d'enseignement dans chaque
 * établissement déjà provisionné.
 *
 *   php artisan auditron:structure-seed
 *   php artisan auditron:structure-seed --etablissement=LTM
 *
 * Idempotent et non destructif (voir StructureCatalogueSeeder) : relançable
 * sans risque, préserve l'état `actif` choisi par chaque établissement. Un
 * échec sur un établissement n'arrête pas les autres.
 */
class StructureSeed extends Command
{
    protected $signature = 'auditron:structure-seed
        {--etablissement=* : Limiter à ces codes (défaut : tous les établissements actifs)}
        {--inclure-suspendus : Inclure aussi les établissements suspendus}';

    protected $description = 'Seed le catalogue des systèmes d\'enseignement (EGF, ETF, EGA, ETA) dans chaque établissement.';

    public function handle(TenantManager $tenants): int
    {
        $etablissements = $this->etablissements();

        if ($etablissements->isEmpty()) {
            $this->warn('Aucun établissement ne correspond.');

            return self::SUCCESS;
        }

        $echecs = [];

        foreach ($etablissements as $etablissement) {
            $this->line("→ [{$etablissement->code}] catalogue structure");

            try {
                $tenants->execute($etablissement, function () {
                    app(StructureCatalogueSeeder::class)->run();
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
