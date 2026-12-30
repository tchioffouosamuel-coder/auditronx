<?php

namespace Tests\Feature;

use App\Models\Accreditation;
use App\Models\Enseignant;
use App\Models\Section;
use App\Models\Specialite;
use App\Models\Systeme;
use App\Models\User;
use Database\Seeders\AccreditationCatalogueSeeder;
use Database\Seeders\StructureCatalogueSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Structure de l'établissement : Système → Section → Spécialité.
 *
 * Points sensibles couverts : le seeder du catalogue est idempotent et ne
 * réinitialise pas l'activation ; l'activation d'un système est réservée au
 * backoffice ; on ne crée pas de section sous un système inactif ; une
 * spécialité se rattache à une section et l'index filtre par section.
 */
class StructureTest extends TestCase
{
    use RefreshDatabase;

    private function actingAsBackoffice(): void
    {
        $user = User::factory()->create();
        $this->withToken($user->createToken('backoffice')->plainTextToken);
    }

    private function systeme(bool $actif = true): Systeme
    {
        return Systeme::create([
            'code' => 'ESTP-FRANC',
            'abbreviation' => 'ETF',
            'nom' => 'Enseignement Technique Francophone',
            'nb_cycles' => 2,
            'nb_niveaux' => 7,
            'actif' => $actif,
        ]);
    }

    public function test_le_seeder_pose_les_quatre_systemes_inactifs(): void
    {
        app(StructureCatalogueSeeder::class)->run();

        $this->assertSame(4, Systeme::count());
        $this->assertDatabaseHas('systemes', ['code' => 'ESTP-FRANC', 'abbreviation' => 'ETF', 'actif' => false]);
        $this->assertSame(0, Systeme::where('actif', true)->count());
    }

    public function test_le_seeder_pose_les_secteurs_des_systemes_techniques(): void
    {
        app(StructureCatalogueSeeder::class)->run();

        // Les systèmes techniques reçoivent Industriel + Commercial.
        $etf = Systeme::where('code', 'ESTP-FRANC')->first();
        $this->assertEqualsCanonicalizing(
            ['IND', 'COM'],
            $etf->sections()->pluck('code')->all(),
        );

        // Les systèmes généraux n'ont pas de secteur standard.
        $egf = Systeme::where('code', 'ESG-FRANC')->first();
        $this->assertSame(0, $egf->sections()->count());
    }

    public function test_le_catalogue_de_roles_cree_les_accreditations_sans_clobber(): void
    {
        // Une accréditation déjà posée par la Direction, avec son périmètre.
        Accreditation::create(['label' => 'Censorat', 'groupe' => '*', 'acces_total' => true]);

        app(AccreditationCatalogueSeeder::class)->run();
        app(AccreditationCatalogueSeeder::class)->run(); // idempotent

        // Le rôle existant n'est pas écrasé (firstOrCreate).
        $censorat = Accreditation::where('label', 'Censorat')->get();
        $this->assertCount(1, $censorat);
        $this->assertTrue($censorat->first()->estAccesTotal());

        // Les étiquettes organisationnelles sont créées, à périmètre vide.
        $sports = Accreditation::where('label', 'Sports scolaires')->first();
        $this->assertNotNull($sports);
        $this->assertFalse($sports->estAccesTotal());
        $this->assertNull($sports->groupe);
    }

    public function test_le_seeder_est_idempotent_et_preserve_activation(): void
    {
        app(StructureCatalogueSeeder::class)->run();
        Systeme::where('code', 'ESTP-FRANC')->update(['actif' => true]);

        // Un re-run (backfill) ne doit ni dupliquer, ni désactiver ce que
        // l'établissement a activé.
        app(StructureCatalogueSeeder::class)->run();

        $this->assertSame(4, Systeme::count());
        $this->assertTrue(Systeme::where('code', 'ESTP-FRANC')->first()->actif);
    }

    public function test_le_backoffice_active_un_systeme(): void
    {
        $this->actingAsBackoffice();
        $systeme = $this->systeme(actif: false);

        $this->patchJson("/api/systemes/{$systeme->id}/activer")
            ->assertOk()
            ->assertJsonPath('actif', true);

        $this->assertTrue($systeme->fresh()->actif);
    }

    public function test_un_enseignant_ne_peut_pas_activer_un_systeme(): void
    {
        $systeme = $this->systeme(actif: false);
        $enseignant = Enseignant::factory()->create();
        $this->withToken($enseignant->createToken('mobile')->plainTextToken);

        $this->patchJson("/api/systemes/{$systeme->id}/activer")->assertForbidden();
        $this->assertFalse($systeme->fresh()->actif);
    }

    public function test_impossible_de_creer_une_section_sous_un_systeme_inactif(): void
    {
        $this->actingAsBackoffice();
        $systeme = $this->systeme(actif: false);

        $this->postJson('/api/sections', [
            'systeme_id' => $systeme->id,
            'code' => 'IND',
            'nom' => 'Industrielle',
        ])->assertStatus(422);

        $this->assertDatabaseMissing('sections', ['systeme_id' => $systeme->id]);
    }

    public function test_creer_une_section_sous_un_systeme_actif(): void
    {
        $this->actingAsBackoffice();
        $systeme = $this->systeme(actif: true);

        $this->postJson('/api/sections', [
            'systeme_id' => $systeme->id,
            'code' => 'IND',
            'nom' => 'Industrielle',
        ])->assertCreated();

        $this->assertDatabaseHas('sections', ['systeme_id' => $systeme->id, 'code' => 'IND']);
    }

    public function test_le_nom_suffit_a_creer_une_section(): void
    {
        $this->actingAsBackoffice();
        $systeme = $this->systeme(actif: true);
        $creer = fn (string $nom) => $this->postJson('/api/sections', ['systeme_id' => $systeme->id, 'nom' => $nom]);

        $id = $creer('Économie sociale')->assertCreated()
            ->assertJsonPath('code', 'ECONOMIE-SOCIALE')->assertJsonPath('ordre', 1)->json('id');
        // Deux noms distincts peuvent donner le même code.
        $creer('Economie-sociale')->assertCreated()
            ->assertJsonPath('code', 'ECONOMIE-SOCIALE-2')->assertJsonPath('ordre', 2);
        $creer('Économie sociale')->assertStatus(422)->assertJsonValidationErrors('nom');

        // Renommer garde le code et le rang.
        $this->putJson("/api/sections/{$id}", ['systeme_id' => $systeme->id, 'nom' => 'ESF'])
            ->assertOk()->assertJsonPath('code', 'ECONOMIE-SOCIALE')->assertJsonPath('ordre', 1);
    }

    public function test_rattacher_une_specialite_a_une_section_et_filtrer(): void
    {
        $this->actingAsBackoffice();
        $systeme = $this->systeme(actif: true);
        $section = Section::create(['systeme_id' => $systeme->id, 'code' => 'IND', 'nom' => 'Industrielle']);
        $autre = Section::create(['systeme_id' => $systeme->id, 'code' => 'TER', 'nom' => 'Tertiaire']);

        // Création d'une spécialité rattachée à la section.
        $this->postJson('/api/specialites', [
            'code' => 'F2',
            'nom' => 'Électronique',
            'section_id' => $section->id,
        ])->assertCreated()->assertJsonPath('section_id', $section->id);

        // Une autre spécialité sur l'autre section.
        Specialite::create(['code' => 'G1', 'nom' => 'Commerce', 'section_id' => $autre->id]);

        // L'index filtré par section ne renvoie que la spécialité de cette section.
        $this->getJson("/api/specialites?section_id={$section->id}")
            ->assertOk()
            ->assertJsonPath('data.0.code', 'F2')
            ->assertJsonCount(1, 'data');
    }

    public function test_supprimer_une_section_detache_les_specialites(): void
    {
        $this->actingAsBackoffice();
        $systeme = $this->systeme(actif: true);
        $section = Section::create(['systeme_id' => $systeme->id, 'code' => 'IND', 'nom' => 'Industrielle']);
        $specialite = Specialite::create(['code' => 'F2', 'nom' => 'Électronique', 'section_id' => $section->id]);

        $this->deleteJson("/api/sections/{$section->id}")->assertNoContent();

        // La spécialité survit, simplement détachée (nullOnDelete).
        $this->assertDatabaseHas('specialites', ['id' => $specialite->id, 'section_id' => null]);
    }

    public function test_les_specialites_sans_section_se_listent_puis_se_rangent(): void
    {
        $this->actingAsBackoffice();
        $section = Section::create(['systeme_id' => $this->systeme()->id, 'code' => 'IND', 'nom' => 'Industrielle']);
        $orpheline = Specialite::create(['code' => 'ZZ1', 'nom' => 'Orpheline']);
        Specialite::create(['code' => 'ZZ2', 'nom' => 'Rangée', 'section_id' => $section->id]);

        $codes = fn (string $filtre) => collect(
            $this->getJson("/api/specialites?section_id={$filtre}")->assertOk()->json('data')
        )->pluck('code')->all();

        $this->assertSame(['ZZ1'], $codes('aucune'));

        $this->postJson('/api/specialites/bulk-update', [
            'ids' => [$orpheline->id], 'champ' => 'section_id', 'valeur' => $section->id,
        ])->assertOk();

        $this->assertSame([], $codes('aucune'));
        $this->assertSame(['ZZ1', 'ZZ2'], $codes((string) $section->id));
    }
}
