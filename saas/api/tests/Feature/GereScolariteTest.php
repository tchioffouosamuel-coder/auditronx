<?php

namespace Tests\Feature;

use App\Models\Accreditation;
use App\Models\Specialite;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Drapeau `gere_scolarite` : un rôle purement pédagogique (section « Générale » :
 * des matières et des enseignants, aucune classe) ne crée ni classe, ni élève,
 * ni inscription, même s'il est bien un compte d'administration.
 */
class GereScolariteTest extends TestCase
{
    use RefreshDatabase;

    private function connecte(Accreditation $accreditation): void
    {
        $user = User::factory()->create(['accreditation_id' => $accreditation->id]);
        $this->withToken($user->createToken('backoffice')->plainTextToken);
    }

    public function test_un_role_pedagogique_sans_scolarite_ne_cree_ni_classe_ni_eleve(): void
    {
        $spec = Specialite::create(['code' => 'GEN', 'nom' => 'Enseignement général']);
        $acc = Accreditation::create(['label' => 'Animateur Générale', 'gere_scolarite' => false]);
        $acc->specialites()->attach($spec->id);
        $this->connecte($acc);

        $this->postJson('/api/classes', ['nom' => '1A', 'code' => 'C1'])->assertForbidden();
        $this->postJson('/api/eleves', ['nom' => 'MBALLA'])->assertForbidden();
        $this->postJson('/api/inscriptions', [])->assertForbidden();
    }

    public function test_un_role_de_scolarite_cree_classe_et_eleve(): void
    {
        // Accréditation standard : `gere_scolarite` vaut true par défaut.
        $acc = Accreditation::create(['label' => 'Scolarité']);
        $this->assertTrue($acc->refresh()->gere_scolarite, 'La scolarité doit être activée par défaut.');
        $this->connecte($acc);

        $this->postJson('/api/classes', ['nom' => '1A', 'code' => 'C1'])->assertCreated();
        $this->postJson('/api/eleves', ['nom' => 'MBALLA'])->assertCreated();
    }

    public function test_acces_total_gere_toujours_la_scolarite(): void
    {
        // Même drapeau à false, l'accès total (Direction) l'emporte.
        $acc = Accreditation::create(['label' => 'Direction', 'acces_total' => true, 'gere_scolarite' => false]);
        $this->connecte($acc);

        $this->postJson('/api/classes', ['nom' => '2B', 'code' => 'C2'])->assertCreated();
    }

    public function test_lediteur_accepte_et_renvoie_le_drapeau(): void
    {
        $admin = User::factory()->create([
            'accreditation_id' => Accreditation::create(['label' => 'Direction', 'acces_total' => true])->id,
        ]);
        $this->withToken($admin->createToken('backoffice')->plainTextToken);

        $this->postJson('/api/accreditations', ['label' => 'Animateur Générale', 'gere_scolarite' => false])
            ->assertCreated()
            ->assertJsonPath('gere_scolarite', false);
    }
}
