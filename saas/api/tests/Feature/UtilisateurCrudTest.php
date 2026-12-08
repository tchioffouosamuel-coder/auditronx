<?php

namespace Tests\Feature;

use App\Models\Accreditation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * CRUD des comptes backoffice (dont l'équipe Conception), réservé aux
 * accréditations à accès total.
 */
class UtilisateurCrudTest extends TestCase
{
    use RefreshDatabase;

    private function accesTotal(): User
    {
        $accreditation = Accreditation::create(['label' => 'Direction', 'groupe' => '*']);
        $user = User::factory()->create(['accreditation_id' => $accreditation->id]);
        $this->withToken($user->createToken('backoffice')->plainTextToken);

        return $user;
    }

    public function test_cree_un_utilisateur_avec_accreditation(): void
    {
        $this->accesTotal();
        $accreditation = Accreditation::create(['label' => 'Conception', 'acces_technique' => true]);

        $this->postJson('/api/utilisateurs', [
            'name' => 'Ingénieur',
            'email' => 'inge@auditron.test',
            'password' => 'secret1234',
            'accreditation_id' => $accreditation->id,
        ])->assertCreated()->assertJsonPath('accreditation.label', 'Conception');

        $cree = User::where('email', 'inge@auditron.test')->firstOrFail();
        $this->assertTrue(Hash::check('secret1234', $cree->password));
    }

    public function test_un_mot_de_passe_vide_a_ledition_conserve_lactuel(): void
    {
        $this->accesTotal();
        $cible = User::factory()->create(['password' => Hash::make('ancien1234')]);

        $this->putJson("/api/utilisateurs/{$cible->id}", [
            'name' => 'Nom modifié',
            'email' => $cible->email,
            'password' => '',
        ])->assertOk();

        $this->assertTrue(Hash::check('ancien1234', $cible->fresh()->password));
        $this->assertSame('Nom modifié', $cible->fresh()->name);
    }

    public function test_on_ne_peut_pas_supprimer_son_propre_compte(): void
    {
        $moi = $this->accesTotal();

        $this->deleteJson("/api/utilisateurs/{$moi->id}")->assertStatus(422);
        $this->assertDatabaseHas('users', ['id' => $moi->id]);
    }

    public function test_un_role_restreint_ne_peut_pas_gerer_les_utilisateurs(): void
    {
        $accreditation = Accreditation::create(['label' => 'Censeur', 'groupe' => 'Sciences']);
        $user = User::factory()->create(['accreditation_id' => $accreditation->id]);
        $this->withToken($user->createToken('backoffice')->plainTextToken);

        $this->getJson('/api/utilisateurs')->assertForbidden();
        $this->postJson('/api/utilisateurs', [
            'name' => 'X', 'email' => 'x@y.z', 'password' => 'secret1234',
        ])->assertForbidden();
    }
}
