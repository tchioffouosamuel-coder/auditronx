<?php

namespace Tests\Feature;

use App\Models\Module;
use App\Models\Specialite;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Actions groupées du référentiel APC : supprimer plusieurs modules, poser la
 * même valeur de colonne sur une sélection. Le point sensible est la bascule
 * de spécialité ou de niveau, qui entre dans la clé d'unicité du module.
 */
class ModuleBulkTest extends TestCase
{
    use RefreshDatabase;

    private function actingAsBackoffice(): void
    {
        $user = User::factory()->create();
        $this->withToken($user->createToken('backoffice')->plainTextToken);
    }

    private function module(Specialite $specialite, string $code, string $niveau = 'Seconde', ?int $credit = null): Module
    {
        return Module::create([
            'specialite_id' => $specialite->id,
            'niveau' => $niveau,
            'code' => $code,
            'intitule' => "Module {$code}",
            'bloc' => Module::BLOC_COMPETENCES_GENERALES,
            'credit' => $credit,
        ]);
    }

    public function test_la_suppression_groupee_retire_les_modules_coches(): void
    {
        $this->actingAsBackoffice();
        $sp = Specialite::create(['code' => 'SH', 'nom' => 'Sciences humaines']);
        $a = $this->module($sp, 'C1');
        $b = $this->module($sp, 'C2');
        $c = $this->module($sp, 'C3');

        $this->postJson('/api/modules/bulk-delete', ['ids' => [$a->id, $b->id]])
            ->assertOk()
            ->assertJsonPath('supprimes', 2);

        $this->assertDatabaseMissing('modules', ['id' => $a->id]);
        $this->assertDatabaseHas('modules', ['id' => $c->id]);
    }

    public function test_definir_un_credit_en_lot_pose_la_meme_valeur(): void
    {
        $this->actingAsBackoffice();
        $sp = Specialite::create(['code' => 'F2', 'nom' => 'Fabrication']);
        $a = $this->module($sp, 'C1');
        $b = $this->module($sp, 'C2');

        $this->postJson('/api/modules/bulk-update', [
            'ids' => [$a->id, $b->id],
            'champ' => 'credit',
            'valeur' => 4,
        ])->assertOk()->assertJsonPath('modifies', 2);

        $this->assertSame(4, $a->fresh()->credit);
        $this->assertSame(4, $b->fresh()->credit);
    }

    public function test_un_credit_vide_efface_la_valeur(): void
    {
        $this->actingAsBackoffice();
        $sp = Specialite::create(['code' => 'F2', 'nom' => 'Fabrication']);
        $a = $this->module($sp, 'C1', credit: 3);

        $this->postJson('/api/modules/bulk-update', [
            'ids' => [$a->id],
            'champ' => 'credit',
            'valeur' => '',
        ])->assertOk();

        $this->assertNull($a->fresh()->credit);
    }

    public function test_changer_de_specialite_est_refuse_si_un_code_entre_en_collision(): void
    {
        $this->actingAsBackoffice();
        $source = Specialite::create(['code' => 'MVT', 'nom' => 'Mécanique']);
        $cible = Specialite::create(['code' => 'F6', 'nom' => 'Maintenance']);

        // Un module C1 existe déjà dans la spécialité cible.
        $this->module($cible, 'C1');
        $aDeplacer = $this->module($source, 'C1');

        $this->postJson('/api/modules/bulk-update', [
            'ids' => [$aDeplacer->id],
            'champ' => 'specialite_id',
            'valeur' => $cible->id,
        ])->assertStatus(422);

        // Rien n'a bougé : la bascule entière est refusée.
        $this->assertSame($source->id, $aDeplacer->fresh()->specialite_id);
    }

    public function test_une_colonne_hors_liste_blanche_est_refusee(): void
    {
        $this->actingAsBackoffice();
        $sp = Specialite::create(['code' => 'SH', 'nom' => 'Sciences humaines']);
        $a = $this->module($sp, 'C1');

        // `code` n'est pas modifiable en lot (il identifie le module).
        $this->postJson('/api/modules/bulk-update', [
            'ids' => [$a->id],
            'champ' => 'code',
            'valeur' => 'X9',
        ])->assertStatus(422);
    }

    public function test_un_enseignant_ne_peut_pas_agir_en_lot(): void
    {
        $sp = Specialite::create(['code' => 'SH', 'nom' => 'Sciences humaines']);
        $a = $this->module($sp, 'C1');

        $enseignant = \App\Models\Enseignant::factory()->create();
        $this->withToken($enseignant->createToken('mobile')->plainTextToken);

        $this->postJson('/api/modules/bulk-delete', ['ids' => [$a->id]])->assertForbidden();
    }
}
