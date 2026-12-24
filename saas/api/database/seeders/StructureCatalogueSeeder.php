<?php

namespace Database\Seeders;

use App\Models\Section;
use App\Models\Systeme;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

/**
 * Catalogue commun des systèmes d'enseignement (EGF, ETF, EGA, ETA).
 *
 * Posé à l'identique dans chaque base tenant — à la création de
 * l'établissement (via TenantSeeder) et, pour les établissements déjà en
 * production, par la commande `auditron:structure-seed`.
 *
 * Idempotent, et surtout NON destructif : un re-run met à jour les métadonnées
 * d'affichage (abréviation, libellé, nb de cycles/niveaux, ordre) mais ne
 * touche jamais le drapeau `actif` d'un système déjà présent — sans quoi un
 * backfill désactiverait les systèmes que l'établissement a pris soin
 * d'activer. `actif` n'est posé (à false) qu'à la toute première création.
 *
 * Doit s'exécuter dans un contexte établissement (voir
 * App\Tenancy\ProvisionneurEtablissement / la commande de backfill).
 */
class StructureCatalogueSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Les quatre systèmes standards. Les compteurs cycles/niveaux ne sont que
     * des métadonnées de carte (les cycles/niveaux restent du texte ailleurs).
     *
     * @var list<array{code:string, abbreviation:string, nom:string, nb_cycles:int, nb_niveaux:int, ordre:int}>
     */
    private const SYSTEMES = [
        ['code' => 'ESG-FRANC',  'abbreviation' => 'EGF', 'nom' => 'Enseignement Général Francophone',   'nb_cycles' => 2, 'nb_niveaux' => 0, 'ordre' => 1],
        ['code' => 'ESTP-FRANC', 'abbreviation' => 'ETF', 'nom' => 'Enseignement Technique Francophone', 'nb_cycles' => 2, 'nb_niveaux' => 7, 'ordre' => 2],
        ['code' => 'ESG-ANGL',   'abbreviation' => 'EGA', 'nom' => 'Enseignement Général Anglophone',     'nb_cycles' => 2, 'nb_niveaux' => 0, 'ordre' => 3],
        ['code' => 'ESTP-ANGL',  'abbreviation' => 'ETA', 'nom' => 'Enseignement Technique Anglophone',   'nb_cycles' => 2, 'nb_niveaux' => 7, 'ordre' => 4],
    ];

    /**
     * Sections standard par code de système.
     *
     * Les deux secteurs de l'enseignement technique — industriel et commercial —
     * viennent de l'arrêté d'organisation de l'administration scolaire
     * (chef d'établissement technique assisté d'un adjoint par secteur). Les
     * systèmes généraux (EGF/EGA) n'ont pas de secteur de ce type : ils restent
     * sans section standard, à charge de l'établissement d'en créer au besoin.
     *
     * Renseigner davantage cette table puis relancer le seeder backfille les
     * sections partout, sans migration ni désactivation de l'existant.
     *
     * @var array<string, list<array{code:string, nom:string, ordre:int}>>
     */
    private const SECTIONS_PAR_SYSTEME = [
        'ESTP-FRANC' => [
            ['code' => 'IND', 'nom' => 'Secteur Industriel', 'ordre' => 1],
            ['code' => 'COM', 'nom' => 'Secteur Commercial', 'ordre' => 2],
        ],
        'ESTP-ANGL' => [
            ['code' => 'IND', 'nom' => 'Industrial Sector', 'ordre' => 1],
            ['code' => 'COM', 'nom' => 'Commercial Sector', 'ordre' => 2],
        ],
    ];

    public function run(): void
    {
        foreach (self::SYSTEMES as $def) {
            $systeme = Systeme::firstOrNew(['code' => $def['code']]);
            $systeme->abbreviation = $def['abbreviation'];
            $systeme->nom = $def['nom'];
            $systeme->nb_cycles = $def['nb_cycles'];
            $systeme->nb_niveaux = $def['nb_niveaux'];
            $systeme->ordre = $def['ordre'];
            if (! $systeme->exists) {
                // Première pose : inactif, l'établissement activera ce qu'il utilise.
                $systeme->actif = false;
            }
            $systeme->save();

            foreach (self::SECTIONS_PAR_SYSTEME[$def['code']] ?? [] as $sec) {
                $section = Section::firstOrNew(['systeme_id' => $systeme->id, 'code' => $sec['code']]);
                $section->nom = $sec['nom'];
                $section->ordre = $sec['ordre'];
                if (! $section->exists) {
                    $section->actif = true;
                }
                $section->save();
            }
        }
    }
}
