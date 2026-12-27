<?php

namespace App\Console\Commands;

use App\Models\Central\Etablissement;
use App\Services\AnneeScolaire;
use App\Services\ProgressionMaterialiser;
use App\Tenancy\TenantManager;
use Illuminate\Console\Command;
use Throwable;

/**
 * Projette le référentiel officiel sur les classes (programmes +
 * progression_lecons), pour une année donnée. À lancer après avoir rempli le
 * référentiel (auditron:importer-programmes-officiels). Idempotent : les lignes
 * de classe déjà présentes au même ordre sont adoptées, les leçons réalisées
 * restent valides.
 *
 *   php artisan auditron:materialiser-progressions --etablissement=LTM
 *   php artisan auditron:materialiser-progressions --annee=2026/2027 --etablissement=TEST
 */
class MaterialiserProgressions extends Command
{
    protected $signature = 'auditron:materialiser-progressions
        {--annee= : Année scolaire cible (défaut : année courante)}
        {--etablissement=* : Codes des établissements (défaut : tous les provisionnés)}';

    protected $description = 'Projette les programmes officiels sur les classes (progression par classe).';

    public function handle(TenantManager $tenants, ProgressionMaterialiser $materialiser): int
    {
        $annee = AnneeScolaire::normalise((string) $this->option('annee')) ?? AnneeScolaire::courante();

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

        foreach ($etablissements as $etablissement) {
            $this->line("→ [{$etablissement->code}] matérialisation ({$annee})");
            try {
                $res = $tenants->execute($etablissement, fn () => $materialiser->pourTenant($annee));
                $this->info("  {$res['classes']} classes · {$res['lecons']} leçons projetées");
            } catch (Throwable $e) {
                $this->error("  ✗ {$etablissement->code} : {$e->getMessage()}");
            }
        }

        return self::SUCCESS;
    }
}
