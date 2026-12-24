<?php

namespace Tests\Feature;

use App\Models\Enseignant;
use App\Models\Section;
use App\Models\Specialite;
use App\Models\Systeme;
use App\Models\User;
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

        $this->assertDatabaseCount('sections', 0);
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
}
