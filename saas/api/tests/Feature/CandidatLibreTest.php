<?php

namespace Tests\Feature;

use App\Models\CandidatLibre;
use App\Models\Enseignant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Candidats libres (§photos & carte scolaire) : CRUD, photo et garde d'écriture.
 *
 * Fiche autonome (hors classe) ; même socle photo que la fiche élève (disque
 * `public_direct`, fichier nommé sur l'id, cloisonné par établissement).
 */
class CandidatLibreTest extends TestCase
{
    use RefreshDatabase;

    private function actingAsBackoffice(): User
    {
        $user = User::factory()->create();
        $this->withToken($user->createToken('backoffice')->plainTextToken);

        return $user;
    }

    public function test_le_backoffice_cree_et_liste_un_candidat(): void
    {
        $this->actingAsBackoffice();

        $this->postJson('/api/candidats-libres', [
            'nom' => 'MBALLA',
            'prenoms' => 'Jean Pierre',
            'sexe' => 'M',
            'date_naissance' => '16/08/2005',
            'examen' => 'BAC',
            'serie' => 'D',
        ])->assertCreated()
            ->assertJsonPath('nom', 'MBALLA')
            // Date camerounaise normalisée en ISO.
            ->assertJsonPath('date_naissance', '2005-08-16');

        $this->getJson('/api/candidats-libres')
            ->assertOk()
            ->assertJsonPath('data.0.nom_complet', 'MBALLA Jean Pierre');
    }

    public function test_mise_a_jour_et_suppression(): void
    {
        $this->actingAsBackoffice();
        $candidat = CandidatLibre::create(['nom' => 'ETO', 'prenoms' => 'Ava']);

        $this->putJson("/api/candidats-libres/{$candidat->id}", [
            'nom' => 'ETO',
            'prenoms' => 'Ava Marie',
            'serie' => 'A4',
        ])->assertOk()->assertJsonPath('prenoms', 'Ava Marie');

        $this->deleteJson("/api/candidats-libres/{$candidat->id}")->assertNoContent();
        $this->assertDatabaseMissing('candidats_libres', ['id' => $candidat->id]);
    }

    public function test_photo_televersee_puis_retiree(): void
    {
        Storage::fake('public_direct');
        $this->actingAsBackoffice();
        $candidat = CandidatLibre::create(['nom' => 'NDAM', 'prenoms' => 'Sofia']);

        $reponse = $this->postJson("/api/candidats-libres/{$candidat->id}/photo", [
            'photo' => UploadedFile::fake()->image('photo.jpg', 400, 400),
        ])->assertOk();

        $chemin = "candidats-libres-photos/{$candidat->id}.jpg";
        Storage::disk('public_direct')->assertExists($chemin);
        $this->assertStringContainsString('?v=', $reponse->json('photo_url'));

        $this->deleteJson("/api/candidats-libres/{$candidat->id}/photo")->assertNoContent();
        Storage::disk('public_direct')->assertMissing($chemin);
        $candidat->refresh();
        $this->assertNull($candidat->photo_path);
    }

    public function test_la_suppression_retire_aussi_la_photo(): void
    {
        Storage::fake('public_direct');
        $this->actingAsBackoffice();
        $candidat = CandidatLibre::create(['nom' => 'KAMGA', 'prenoms' => 'Luc']);

        $this->postJson("/api/candidats-libres/{$candidat->id}/photo", [
            'photo' => UploadedFile::fake()->image('photo.jpg'),
        ])->assertOk();

        $chemin = "candidats-libres-photos/{$candidat->id}.jpg";

        $this->deleteJson("/api/candidats-libres/{$candidat->id}")->assertNoContent();
        Storage::disk('public_direct')->assertMissing($chemin);
    }

    public function test_un_enseignant_ne_peut_pas_ecrire(): void
    {
        $enseignant = Enseignant::factory()->create();
        $this->withToken($enseignant->createToken('mobile')->plainTextToken);

        $this->postJson('/api/candidats-libres', ['nom' => 'X'])->assertForbidden();
    }
}
