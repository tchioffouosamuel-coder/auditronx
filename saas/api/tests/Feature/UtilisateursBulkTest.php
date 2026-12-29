<?php

namespace Tests\Feature;

use App\Models\Accreditation;
use App\Models\Enseignant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Actions groupées sur les comptes utilisateurs. */
class UtilisateursBulkTest extends TestCase
{
    use RefreshDatabase;

    private User $moi;

    private Accreditation $direction;

    private Accreditation $censeur;

    protected function setUp(): void
    {
        parent::setUp();
        $this->direction = Accreditation::create(['label' => 'Direction', 'acces_total' => true]);
        $this->censeur = Accreditation::create(['label' => 'Censeur']);
        $this->moi = User::factory()->create(['accreditation_id' => $this->direction->id]);
        $this->withToken($this->moi->createToken('backoffice')->plainTextToken);
    }

    private function compte(array $attributs = []): User
    {
        return User::factory()->create(['accreditation_id' => $this->censeur->id, ...$attributs]);
    }

    private function poser(array $ids, mixed $valeur, string $champ = 'accreditation_id')
    {
        return $this->postJson('/api/utilisateurs/bulk-update', compact('ids', 'champ', 'valeur'));
    }

    public function test_donne_la_meme_accreditation_a_plusieurs_comptes(): void
    {
        $a = $this->compte(['accreditation_id' => null]);
        $b = $this->compte(['accreditation_id' => $this->direction->id]);

        $this->poser([$a->id, $b->id], $this->censeur->id)->assertOk()->assertJsonPath('modifies', 2);
        $this->assertSame($this->censeur->id, $a->fresh()->accreditation_id);
        $this->assertSame($this->censeur->id, $b->fresh()->accreditation_id);
    }

    public function test_refuse_une_accreditation_vide_et_les_autres_colonnes(): void
    {
        $a = $this->compte();

        $this->poser([$a->id], null)->assertStatus(422);
        $this->poser([$a->id], 'x', 'email')->assertStatus(422);
        $this->assertSame($this->censeur->id, $a->fresh()->accreditation_id);
    }

    public function test_ne_retire_pas_a_lauteur_la_gestion_des_acces(): void
    {
        $a = $this->compte();

        $this->poser([$a->id, $this->moi->id], $this->censeur->id)->assertStatus(422);
        $this->assertSame($this->direction->id, $this->moi->fresh()->accreditation_id);
    }

    public function test_supprime_les_comptes_non_proteges_seulement(): void
    {
        $a = $this->compte();
        $b = $this->compte();
        $enseignant = $this->compte(['name' => 'KAMGA', 'enseignant_id' => Enseignant::factory()->create()->id]);
        $admin = $this->compte(['accreditation_id' => $this->direction->id]);

        foreach ([$enseignant, $admin, $this->moi] as $protege) {
            $this->postJson('/api/utilisateurs/bulk-delete', ['ids' => [$a->id, $protege->id]])
                ->assertStatus(422)->assertJsonPath('message', fn ($m) => str_contains($m, $protege->name));
        }
        $this->assertNotNull($a->fresh());

        $this->postJson('/api/utilisateurs/bulk-delete', ['ids' => [$a->id, $b->id]])->assertOk()->assertJsonPath('supprimes', 2);
    }

    public function test_reserve_aux_comptes_a_acces_total(): void
    {
        $a = $this->compte();
        $this->app['auth']->forgetGuards();
        $this->withToken($this->compte()->createToken('backoffice')->plainTextToken);

        $this->poser([$a->id], $this->direction->id)->assertForbidden();
        $this->postJson('/api/utilisateurs/bulk-delete', ['ids' => [$a->id]])->assertForbidden();
    }
}
