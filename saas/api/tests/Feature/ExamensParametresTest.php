<?php

namespace Tests\Feature;

use App\Models\Classe;
use App\Models\Examen;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Catalogue des examens, lien classe→examen (examen_id), affectation en lot et
 * codes d'établissement aux examens (OBC / DECC / GCE Board).
 */
class ExamensParametresTest extends TestCase
{
    use RefreshDatabase;

    private function backoffice(): void
    {
        $user = User::factory()->create();
        $this->withToken($user->createToken('backoffice')->plainTextToken);
    }

    public function test_codes_examens_vides_par_defaut_puis_enregistres(): void
    {
        $this->backoffice();

        $this->getJson('/api/parametres/examens')
            ->assertOk()
            ->assertJson(['code_obc' => '', 'code_cl_obc' => '']);

        $this->putJson('/api/parametres/examens', [
            'code_gce' => 'GCE-7', 'code_obc' => 'OBC-123', 'code_decc' => 'DECC-999',
            'code_cl_obc' => 'CLOBC-5',
        ])
            ->assertOk()
            ->assertJson(['code_obc' => 'OBC-123', 'code_cl_obc' => 'CLOBC-5']);

        $this->assertDatabaseHas('parametres', ['cle' => 'examens.code_etablissement_obc', 'valeur' => 'OBC-123']);
        $this->assertDatabaseHas('parametres', ['cle' => 'examens.code_cl_obc', 'valeur' => 'CLOBC-5']);
    }

    public function test_catalogue_examens_crud(): void
    {
        $this->backoffice();

        $id = $this->postJson('/api/examens', ['nom' => 'Baccalauréat F4', 'code' => 'BAC-F4', 'cycle' => '2', 'organe' => 'OBC'])
            ->assertCreated()
            ->assertJsonPath('organe', 'OBC')
            ->json('id');

        $this->getJson('/api/examens')->assertOk()->assertJsonPath('0.code', 'BAC-F4');

        // Organe hors liste refusé.
        $this->postJson('/api/examens', ['nom' => 'X', 'organe' => 'AUTRE'])->assertStatus(422);

        $this->deleteJson("/api/examens/{$id}")->assertNoContent();
    }

    public function test_classe_pointe_vers_un_examen_et_affectation_en_lot(): void
    {
        $this->backoffice();
        $examen = Examen::create(['nom' => 'Probatoire F4', 'code' => 'PROB-F4', 'organe' => 'OBC']);
        $c1 = Classe::create(['nom' => '1ère F4', 'code' => '1F4']);
        $c2 = Classe::create(['nom' => '1ère F3', 'code' => '1F3']);

        // Une classe individuellement.
        $this->putJson("/api/classes/{$c1->id}", ['est_classe_examen' => 1, 'examen_id' => $examen->id])
            ->assertOk()
            ->assertJsonPath('examen_id', $examen->id)
            ->assertJsonPath('examen.code', 'PROB-F4');

        // Le même examen à plusieurs classes d'un coup.
        $this->postJson('/api/classes/assigner-examen', ['ids' => [$c1->id, $c2->id], 'examen_id' => $examen->id])
            ->assertOk()
            ->assertJson(['modifies' => 2]);

        $this->assertDatabaseHas('classes', ['id' => $c2->id, 'examen_id' => $examen->id, 'est_classe_examen' => true]);

        // Retirer l'examen d'un lot remet le drapeau à faux.
        $this->postJson('/api/classes/assigner-examen', ['ids' => [$c1->id], 'examen_id' => null])
            ->assertOk();
        $this->assertDatabaseHas('classes', ['id' => $c1->id, 'examen_id' => null, 'est_classe_examen' => false]);
    }
}
