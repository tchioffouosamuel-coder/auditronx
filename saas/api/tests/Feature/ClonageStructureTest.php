<?php

namespace Tests\Feature;

use App\Models\Accreditation;
use App\Models\Classe;
use App\Models\ClasseModule;
use App\Models\Discipline;
use App\Models\Module;
use App\Models\Parametre;
use App\Models\Section;
use App\Models\Specialite;
use App\Models\Systeme;
use App\Models\User;
use App\Services\CloneurStructure;
use App\Tenancy\TenantManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Clone de la structuration de l'établissement courant (TEST) vers une cible,
 * via [CloneurStructure]. Vérifie le re-mappage des FK, la fusion non
 * destructive et l'idempotence.
 */
class ClonageStructureTest extends TestCase
{
    use RefreshDatabase;

    /** Pose une structure représentative dans le tenant courant (source). */
    private function poserStructureSource(): void
    {
        $sys = Systeme::create(['code' => 'ETF', 'abbreviation' => 'ETF', 'nom' => 'Technique', 'nb_cycles' => 2, 'nb_niveaux' => 7, 'actif' => true, 'ordre' => 1]);
        $sec = Section::create(['systeme_id' => $sys->id, 'code' => 'IND', 'nom' => 'Industriel', 'actif' => true, 'ordre' => 1]);
        $spe = Specialite::create(['code' => 'F4', 'nom' => 'Génie civil', 'section_id' => $sec->id, 'cycle' => 2, 'actif' => true, 'ordre' => 1]);
        $disc = Discipline::create(['code' => 'MATH', 'nom' => 'Mathématiques']);
        $spe->disciplines()->attach($disc->id);
        $mod = Module::create(['specialite_id' => $spe->id, 'niveau' => 'Tle', 'code' => 'M1', 'intitule' => 'Béton', 'bloc' => Module::BLOC_COMPETENCES_PARTICULIERES, 'credit' => 4, 'volume_horaire' => 60, 'ordre' => 1, 'discipline_id' => $disc->id]);
        $cl = Classe::create(['code' => 'TLEF4', 'nom' => 'Tle F4', 'niveau' => 'Tle', 'specialite_id' => $spe->id, 'effectif' => 30, 'systeme_notation' => 'apc']);
        ClasseModule::create(['classe_id' => $cl->id, 'module_id' => $mod->id, 'credit' => 4, 'volume_horaire' => 60, 'trimestres' => [1, 2, 3], 'ordre' => 1, 'enseignant_id' => null]);

        $acc = Accreditation::create(['label' => 'Censorat', 'groupe' => 'Sciences', 'acces_total' => false]);
        $acc->specialites()->attach($spe->id);
        $conception = Accreditation::create(['label' => 'Conception', 'groupe' => '*', 'acces_technique' => true, 'systeme' => true]);
        User::factory()->create(['accreditation_id' => $conception->id, 'email' => 'tech@source.test', 'name' => 'Le Technicien']);

        Parametre::create(['cle' => 'annee_scolaire', 'valeur' => '2026-2027']);
    }

    private function cloner(string $cibleCode): array
    {
        $source = app(TenantManager::class)->resoudre($this->codeEtablissement);
        $cible = app(TenantManager::class)->resoudre($cibleCode);

        return app(CloneurStructure::class)->cloner($source, $cible, [
            'structure' => true, 'classes' => true, 'acces' => true, 'config' => true,
        ]);
    }

    public function test_clone_la_structure_en_remappant_les_fk(): void
    {
        $cible = $this->etablissementSupplementaire('CIBLE');
        $this->poserStructureSource();

        $this->cloner('CIBLE');

        app(TenantManager::class)->execute($cible, function () {
            $sys = Systeme::where('code', 'ETF')->firstOrFail();
            $this->assertTrue((bool) $sys->actif, 'activation reportée');

            $sec = Section::where('code', 'IND')->firstOrFail();
            $this->assertSame($sys->id, $sec->systeme_id, 'FK systeme re-mappée');

            $spe = Specialite::where('code', 'F4')->firstOrFail();
            $this->assertSame($sec->id, $spe->section_id, 'FK section re-mappée');

            $disc = Discipline::where('code', 'MATH')->firstOrFail();
            $mod = Module::where('code', 'M1')->firstOrFail();
            $this->assertSame($spe->id, $mod->specialite_id);
            $this->assertSame($disc->id, $mod->discipline_id, 'discipline du module re-mappée');

            $cl = Classe::where('code', 'TLEF4')->firstOrFail();
            $this->assertSame($spe->id, $cl->specialite_id);
            $this->assertSame(0, (int) $cl->effectif, 'effectif remis à zéro (pas d’élèves copiés)');

            $cm = ClasseModule::where('classe_id', $cl->id)->where('module_id', $mod->id)->firstOrFail();
            $this->assertNull($cm->enseignant_id, 'aucun enseignant copié');

            // Accréditation + pivot spécialité re-mappé, et compte Conception copié.
            $acc = Accreditation::where('label', 'Censorat')->firstOrFail();
            $this->assertTrue($acc->specialites()->where('specialites.id', $spe->id)->exists());
            $this->assertTrue(User::where('email', 'tech@source.test')->exists());

            // Config alignée.
            $this->assertSame('2026-2027', Parametre::where('cle', 'annee_scolaire')->value('valeur'));
        });
    }

    public function test_est_idempotent_et_non_destructif(): void
    {
        $cible = $this->etablissementSupplementaire('CIBLE');

        // La cible a déjà une spécialité qui lui est propre : elle doit survivre.
        app(TenantManager::class)->execute($cible, function () {
            Specialite::create(['code' => 'LOCAL', 'nom' => 'Propre à la cible', 'actif' => true]);
        });

        $this->poserStructureSource();

        $this->cloner('CIBLE');
        $this->cloner('CIBLE'); // second passage : ne doit rien dupliquer

        app(TenantManager::class)->execute($cible, function () {
            $this->assertSame(1, Specialite::where('code', 'F4')->count(), 'pas de doublon de spécialité');
            $this->assertSame(1, Module::where('code', 'M1')->count(), 'pas de doublon de module');
            $this->assertSame(1, Classe::where('code', 'TLEF4')->count(), 'pas de doublon de classe');
            $this->assertSame(1, User::where('email', 'tech@source.test')->count(), 'pas de doublon de compte');
            $this->assertNotNull(Specialite::where('code', 'LOCAL')->first(), 'la spécialité propre à la cible survit');
        });
    }
}
