<?php

namespace Tests\Feature;

use App\Models\Accreditation;
use App\Models\Specialite;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Actions groupées sur les accréditations. */
class AccreditationsBulkTest extends TestCase
{
    use RefreshDatabase;

    private Accreditation $direction;

    protected function setUp(): void
    {
        parent::setUp();
        $this->direction = Accreditation::create(['label' => 'Direction', 'acces_total' => true]);
        $this->connecter($this->direction);
    }

    private function connecter(Accreditation $accreditation): void
    {
        $user = User::factory()->create(['accreditation_id' => $accreditation->id]);
        $this->withToken($user->createToken('backoffice')->plainTextToken);
    }

    /** @return array<int, int> */
    private function deux(): array
    {
        return [Accreditation::create(['label' => 'A'])->id, Accreditation::create(['label' => 'B'])->id];
    }

    private function poser(array $ids, string $champ, mixed $valeur)
    {
        return $this->postJson('/api/accreditations/bulk-update', compact('ids', 'champ', 'valeur'));
    }

    public function test_pose_un_droit_et_une_portee_sur_la_selection(): void
    {
        $ids = $this->deux();
        $spe = Specialite::create(['code' => 'F3', 'nom' => 'Électrotechnique']);

        $this->poser($ids, 'exclut_administration', '1')->assertOk()->assertJsonPath('modifies', 2);
        $this->assertTrue(Accreditation::find($ids[1])->exclut_administration);

        $this->poser($ids, 'specialites', [$spe->id])->assertOk();
        $this->assertSame([$spe->id], Accreditation::find($ids[0])->specialites()->pluck('specialites.id')->all());

        $this->poser($ids, 'specialites', null)->assertOk();
        $this->assertSame(0, Accreditation::find($ids[0])->specialites()->count());
    }

    public function test_refuse_un_champ_ou_une_valeur_non_prevus(): void
    {
        $ids = $this->deux();

        $this->poser($ids, 'label', 'X')->assertStatus(422);
        $this->poser($ids, 'systeme', '1')->assertStatus(422);
        $this->poser($ids, 'acces_total', null)->assertStatus(422);
        $this->poser($ids, 'classes', [999])->assertStatus(422);
    }

    public function test_ne_retire_pas_a_lauteur_la_gestion_des_acces(): void
    {
        $ids = [...$this->deux(), $this->direction->id];

        $this->poser($ids, 'exclut_administration', '1')->assertStatus(422);
        $this->assertFalse((bool) $this->direction->fresh()->exclut_administration);
        $this->assertFalse((bool) Accreditation::find($ids[0])->exclut_administration);
    }

    public function test_supprime_la_selection_sauf_si_un_compte_lutilise(): void
    {
        $ids = $this->deux();
        User::factory()->create(['accreditation_id' => $ids[1]]);

        // Sans accréditation, ce compte aurait l'accès total.
        $this->postJson('/api/accreditations/bulk-delete', ['ids' => $ids])->assertStatus(422);
        $this->deleteJson("/api/accreditations/{$ids[1]}")->assertStatus(422);
        $this->assertSame(2, Accreditation::whereIn('id', $ids)->count());

        $this->postJson('/api/accreditations/bulk-delete', ['ids' => [$ids[0]]])->assertOk()->assertJsonPath('supprimes', 1);
    }

    public function test_protege_les_accreditations_systeme(): void
    {
        $systeme = Accreditation::create(['label' => 'Conception', 'systeme' => true]);

        $this->poser([$systeme->id], 'acces_total', '1')->assertForbidden();
        $this->postJson('/api/accreditations/bulk-delete', ['ids' => [$systeme->id]])->assertForbidden();
    }

    public function test_reserve_aux_comptes_a_acces_total(): void
    {
        $ids = $this->deux();
        $this->connecter(Accreditation::create(['label' => 'Chef', 'groupe' => 'Sciences']));

        $this->poser($ids, 'acces_total', '1')->assertForbidden();
        $this->postJson('/api/accreditations/bulk-delete', ['ids' => $ids])->assertForbidden();
    }
}
