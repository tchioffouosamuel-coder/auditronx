<?php

namespace Tests\Feature;

use App\Models\Classe;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Codes d'établissement aux examens (OBC / DECC) et drapeau « classe d'examen ».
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
            ->assertJson(['code_obc' => '', 'code_decc' => '']);

        $this->putJson('/api/parametres/examens', ['code_obc' => 'OBC-123', 'code_decc' => 'DECC-999'])
            ->assertOk()
            ->assertJson(['code_obc' => 'OBC-123', 'code_decc' => 'DECC-999']);

        $this->getJson('/api/parametres/examens')
            ->assertJson(['code_obc' => 'OBC-123', 'code_decc' => 'DECC-999']);

        $this->assertDatabaseHas('parametres', ['cle' => 'examens.code_etablissement_obc', 'valeur' => 'OBC-123']);
        $this->assertDatabaseHas('parametres', ['cle' => 'examens.code_etablissement_decc', 'valeur' => 'DECC-999']);
    }

    public function test_classe_porte_le_drapeau_examen_et_son_code(): void
    {
        $this->backoffice();

        $classe = Classe::create(['nom' => 'Tle F4', 'code' => 'TF4']);

        $this->putJson("/api/classes/{$classe->id}", ['est_classe_examen' => 1, 'code_examen' => 'BAC-F4'])
            ->assertOk()
            ->assertJsonPath('est_classe_examen', true)
            ->assertJsonPath('code_examen', 'BAC-F4');

        $this->assertDatabaseHas('classes', ['id' => $classe->id, 'est_classe_examen' => true, 'code_examen' => 'BAC-F4']);
    }
}
