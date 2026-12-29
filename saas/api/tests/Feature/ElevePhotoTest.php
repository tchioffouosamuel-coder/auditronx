<?php

namespace Tests\Feature;

use App\Models\Eleve;
use App\Models\Enseignant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Photo de la fiche élève (§bulletins APC).
 *
 * Reprise de la gestion de photos de l'application `www/photos`, adaptée au
 * socle multi-établissement : le fichier va sur le disque `public_direct`,
 * déjà cloisonné par établissement par le [TenantManager], et l'URL servie
 * porte un suffixe de version pour casser le cache après un remplacement.
 */
class ElevePhotoTest extends TestCase
{
    use RefreshDatabase;

    private function actingAsBackoffice(): User
    {
        $user = User::factory()->create();
        $this->withToken($user->createToken('backoffice')->plainTextToken);

        return $user;
    }

    private function eleve(): Eleve
    {
        return Eleve::create([
            'matricule_national' => 'TPV25-0142',
            'nom' => 'NGONO',
            'prenoms' => 'Aline',
            'sexe' => Eleve::SEXE_FEMININ,
        ]);
    }

    public function test_le_backoffice_televerse_une_photo(): void
    {
        Storage::fake('public_direct');
        $this->actingAsBackoffice();
        $eleve = $this->eleve();

        $reponse = $this->postJson("/api/eleves/{$eleve->id}/photo", [
            'photo' => UploadedFile::fake()->image('photo.jpg', 400, 400),
        ])->assertOk();

        // Le fichier est bâti sur l'id, non sur le matricule.
        $chemin = "eleves-photos/{$eleve->id}.jpg";
        Storage::disk('public_direct')->assertExists($chemin);

        $eleve->refresh();
        $this->assertSame($chemin, $eleve->photo_path);
        $this->assertNotNull($eleve->photo_updated_at);

        // L'URL servie porte le suffixe de version tiré de photo_updated_at.
        $this->assertStringContainsString($chemin, $reponse->json('photo_url'));
        $this->assertStringContainsString('?v=', $reponse->json('photo_url'));
    }

    public function test_un_envoi_remplace_la_photo_precedente(): void
    {
        Storage::fake('public_direct');
        $this->actingAsBackoffice();
        $eleve = $this->eleve();

        $this->postJson("/api/eleves/{$eleve->id}/photo", [
            'photo' => UploadedFile::fake()->image('un.jpg'),
        ])->assertOk();

        $this->postJson("/api/eleves/{$eleve->id}/photo", [
            'photo' => UploadedFile::fake()->image('deux.jpg'),
        ])->assertOk();

        // Un seul fichier : l'id sert de nom stable, l'ancien est écrasé.
        $this->assertCount(1, Storage::disk('public_direct')->files('eleves-photos'));
    }

    public function test_la_suppression_retire_le_fichier_et_vide_la_colonne(): void
    {
        Storage::fake('public_direct');
        $this->actingAsBackoffice();
        $eleve = $this->eleve();

        $this->postJson("/api/eleves/{$eleve->id}/photo", [
            'photo' => UploadedFile::fake()->image('photo.jpg'),
        ])->assertOk();

        $chemin = "eleves-photos/{$eleve->id}.jpg";

        $this->deleteJson("/api/eleves/{$eleve->id}/photo")->assertNoContent();

        Storage::disk('public_direct')->assertMissing($chemin);
        $eleve->refresh();
        $this->assertNull($eleve->photo_path);
        $this->assertNull($eleve->photo_updated_at);
        $this->assertNull($eleve->photo_url);
    }

    public function test_un_fichier_non_image_est_refuse(): void
    {
        Storage::fake('public_direct');
        $this->actingAsBackoffice();
        $eleve = $this->eleve();

        $this->postJson("/api/eleves/{$eleve->id}/photo", [
            'photo' => UploadedFile::fake()->create('document.pdf', 100, 'application/pdf'),
        ])->assertStatus(422)->assertJsonValidationErrors('photo');
    }

    public function test_un_enseignant_ne_peut_pas_gerer_la_photo(): void
    {
        Storage::fake('public_direct');
        $eleve = $this->eleve();

        $enseignant = Enseignant::factory()->create();
        $this->withToken($enseignant->createToken('mobile')->plainTextToken);

        $this->postJson("/api/eleves/{$eleve->id}/photo", [
            'photo' => UploadedFile::fake()->image('photo.jpg'),
        ])->assertForbidden();

        $this->deleteJson("/api/eleves/{$eleve->id}/photo")->assertForbidden();
    }
}
