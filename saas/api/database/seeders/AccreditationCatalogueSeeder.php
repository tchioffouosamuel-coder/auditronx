<?php

namespace Database\Seeders;

use App\Models\Accreditation;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

/**
 * Catalogue des rôles de l'administration scolaire (arrêté portant organisation
 * de l'administration des établissements, Chapitre IX, Article 32).
 *
 * Pose les rôles officiels comme accréditations assignables. Beaucoup de ces
 * services (intendance, comptabilité-matières, documentation, orientation,
 * santé, activités péri/post-scolaires, sports) n'ont pas de module dans
 * l'application : leur accréditation est une **étiquette organisationnelle** à
 * périmètre vide (groupe null, aucun drapeau) — elle n'ouvre aucun accès tant
 * que la Direction ne lui confie pas un périmètre (spécialités / classes) depuis
 * l'écran Accréditations. Seuls les rôles réellement outillés par la plateforme
 * (Direction, Surveillance générale, Censorat, Chef des travaux) portent des
 * drapeaux.
 *
 * `firstOrCreate` sur le label : crée ce qui manque, **ne touche jamais** une
 * accréditation déjà présente (ni ses drapeaux, ni ses périmètres, ni les
 * utilisateurs qui lui sont rattachés). Idempotent et non destructif.
 *
 * Doit s'exécuter dans un contexte établissement.
 */
class AccreditationCatalogueSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * label => attributs appliqués uniquement à la création.
     *
     * @var array<string, array<string, mixed>>
     */
    private const ROLES = [
        // Rôles outillés par la plateforme (périmètre réel).
        'Direction' => ['groupe' => '*', 'acces_total' => true, 'exclut_administration' => false],
        'Censorat' => ['groupe' => null, 'exclut_administration' => false],
        'Surveillance générale' => ['groupe' => '*', 'exclut_administration' => true],
        'Chef des travaux' => ['groupe' => null, 'exclut_administration' => false],

        // Services administratifs sans module applicatif : étiquettes à
        // périmètre vide (voir en-tête). La Direction leur confie un périmètre
        // au besoin.
        'Intendance / Économat' => ['groupe' => null],
        'Comptabilité-matières' => ['groupe' => null],
        'Centre de documentation' => ['groupe' => null],
        'Orientation scolaire' => ['groupe' => null],
        'Service social et médecine scolaire' => ['groupe' => null],
        'Activités post et périscolaires' => ['groupe' => null],
        'Sports scolaires' => ['groupe' => null],
    ];

    public function run(): void
    {
        foreach (self::ROLES as $label => $attributs) {
            Accreditation::firstOrCreate(['label' => $label], $attributs);
        }
    }
}
