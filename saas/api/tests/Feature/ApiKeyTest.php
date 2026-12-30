<?php

namespace Tests\Feature;

use App\Models\Accreditation;
use App\Models\ApiKey;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Clés API d'intégration : création, accès /api/v1, scopes, révocation. */
class ApiKeyTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        $admin = User::factory()->create([
            'accreditation_id' => Accreditation::create(['label' => 'Direction', 'acces_total' => true])->id,
        ]);
        $this->withToken($admin->createToken('backoffice')->plainTextToken);

        return $admin;
    }

    public function test_cree_une_cle_puis_accede_en_lecture_avec_le_scope(): void
    {
        $this->admin();

        $reponse = $this->postJson('/api/api-keys', ['nom' => 'Intégration ENT', 'scopes' => ['eleves:read']])
            ->assertCreated()
            ->assertJsonPath('cle.nom', 'Intégration ENT');

        $secret = $reponse->json('secret');
        $this->assertNotEmpty($secret);
        $this->assertStringStartsWith('ak_', $secret);

        // La clé ouvre /api/v1/eleves (scope eleves:read).
        $this->withHeader('X-Api-Key', $secret)->getJson('/api/v1/eleves')->assertOk();
    }

    public function test_le_secret_nest_pas_relisible(): void
    {
        $this->admin();
        $this->postJson('/api/api-keys', ['nom' => 'K', 'scopes' => ['eleves:read']])->assertCreated();

        // La liste ne renvoie jamais le secret ni son hash.
        $this->getJson('/api/api-keys')
            ->assertOk()
            ->assertJsonMissing(['secret'])
            ->assertJsonMissingPath('0.cle_hash');
    }

    public function test_scope_insuffisant_est_refuse(): void
    {
        $this->admin();
        $secret = $this->postJson('/api/api-keys', ['nom' => 'K', 'scopes' => ['classes:read']])
            ->assertCreated()->json('secret');

        // classes:read n'ouvre pas les élèves.
        $this->withHeader('X-Api-Key', $secret)->getJson('/api/v1/eleves')
            ->assertForbidden()
            ->assertJsonPath('erreur', 'scope_insuffisant');

        // mais ouvre bien les classes.
        $this->withHeader('X-Api-Key', $secret)->getJson('/api/v1/classes')->assertOk();
    }

    public function test_cle_absente_ou_invalide_est_refusee(): void
    {
        $this->getJson('/api/v1/eleves')->assertStatus(401)->assertJsonPath('erreur', 'cle_absente');
        $this->withHeader('X-Api-Key', 'ak_TEST_999_deadbeef')->getJson('/api/v1/eleves')
            ->assertStatus(401)->assertJsonPath('erreur', 'cle_invalide');
    }

    public function test_cle_revoquee_est_refusee(): void
    {
        $this->admin();
        $reponse = $this->postJson('/api/api-keys', ['nom' => 'K', 'scopes' => ['eleves:read']])->assertCreated();
        $secret = $reponse->json('secret');
        $id = $reponse->json('cle.id');

        $this->deleteJson("/api/api-keys/{$id}")->assertNoContent();

        $this->withHeader('X-Api-Key', $secret)->getJson('/api/v1/eleves')
            ->assertStatus(401)->assertJsonPath('erreur', 'cle_revoquee');
    }

    public function test_la_gestion_est_reservee_a_lacces_total(): void
    {
        // Un compte à périmètre restreint (spécialité) ne gère pas les clés.
        $spec = \App\Models\Specialite::create(['code' => 'A', 'nom' => 'Spé A']);
        $acc = Accreditation::create(['label' => 'Censeur A']);
        $acc->specialites()->attach($spec->id);
        $user = User::factory()->create(['accreditation_id' => $acc->id]);
        $this->withToken($user->createToken('backoffice')->plainTextToken);

        $this->getJson('/api/api-keys')->assertForbidden();
        $this->postJson('/api/api-keys', ['nom' => 'K', 'scopes' => ['eleves:read']])->assertForbidden();
    }

    public function test_rotation_change_le_secret(): void
    {
        $this->admin();
        $reponse = $this->postJson('/api/api-keys', ['nom' => 'K', 'scopes' => ['eleves:read']])->assertCreated();
        $ancien = $reponse->json('secret');
        $id = $reponse->json('cle.id');

        $nouveau = $this->postJson("/api/api-keys/{$id}/rotate")->assertOk()->json('secret');
        $this->assertNotEquals($ancien, $nouveau);

        // L'ancien secret ne marche plus, le nouveau oui.
        $this->withHeader('X-Api-Key', $ancien)->getJson('/api/v1/eleves')->assertStatus(401);
        $this->withHeader('X-Api-Key', $nouveau)->getJson('/api/v1/eleves')->assertOk();
    }
}
