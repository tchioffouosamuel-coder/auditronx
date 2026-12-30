<?php

namespace Tests\Feature;

use App\Models\Accreditation;
use App\Models\Enseignant;
use App\Models\Signalement;
use App\Models\Specialite;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Les signalements & justificatifs sont tenus au périmètre d'accréditation. */
class SignalementPerimetreTest extends TestCase
{
    use RefreshDatabase;

    private Enseignant $dansPerimetre;

    private Enseignant $horsPerimetre;

    private function censeurA(): void
    {
        $specA = Specialite::create(['code' => 'A', 'nom' => 'Spé A']);
        $specB = Specialite::create(['code' => 'B', 'nom' => 'Spé B']);
        $this->dansPerimetre = Enseignant::factory()->create(['specialite_id' => $specA->id]);
        $this->horsPerimetre = Enseignant::factory()->create(['specialite_id' => $specB->id]);

        $acc = Accreditation::create(['label' => 'Censeur A']);
        $acc->specialites()->attach($specA->id);
        $user = User::factory()->create(['accreditation_id' => $acc->id]);
        $this->withToken($user->createToken('backoffice')->plainTextToken);
    }

    private function signalement(Enseignant $e): Signalement
    {
        return Signalement::create(['enseignant_id' => $e->id, 'date' => '2026-12-01', 'motif' => 'téléphone', 'duree_jours' => 1]);
    }

    public function test_la_liste_ne_montre_que_les_signalements_du_perimetre(): void
    {
        $this->censeurA();
        $this->signalement($this->dansPerimetre);
        $this->signalement($this->horsPerimetre);

        $reponse = $this->getJson('/api/signalements')->assertOk();
        $this->assertCount(1, $reponse->json('data'));
        $this->assertSame($this->dansPerimetre->id, $reponse->json('data.0.enseignant_id'));
    }

    public function test_impossible_de_signaler_un_enseignant_hors_perimetre(): void
    {
        $this->censeurA();

        $this->postJson('/api/signalements', [
            'enseignant_id' => $this->horsPerimetre->id, 'date' => '2026-12-01', 'motif' => 'x',
        ])->assertForbidden();

        $this->postJson('/api/signalements', [
            'enseignant_id' => $this->dansPerimetre->id, 'date' => '2026-12-01', 'motif' => 'ok',
        ])->assertCreated();
    }

    public function test_impossible_de_consulter_ou_modifier_un_signalement_hors_perimetre(): void
    {
        $this->censeurA();
        $etranger = $this->signalement($this->horsPerimetre);

        $this->getJson("/api/signalements/{$etranger->id}")->assertForbidden();
        $this->putJson("/api/signalements/{$etranger->id}", ['motif' => 'edit'])->assertForbidden();
        $this->deleteJson("/api/signalements/{$etranger->id}")->assertForbidden();
    }

    public function test_acces_total_voit_tout(): void
    {
        $specA = Specialite::create(['code' => 'A', 'nom' => 'Spé A']);
        $e1 = Enseignant::factory()->create(['specialite_id' => $specA->id]);
        $e2 = Enseignant::factory()->create();
        $this->signalement($e1);
        $this->signalement($e2);

        $dir = User::factory()->create([
            'accreditation_id' => Accreditation::create(['label' => 'Direction', 'acces_total' => true])->id,
        ]);
        $this->withToken($dir->createToken('backoffice')->plainTextToken);

        $this->assertCount(2, $this->getJson('/api/signalements')->assertOk()->json('data'));
    }
}
