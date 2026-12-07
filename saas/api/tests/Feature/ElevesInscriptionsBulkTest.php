<?php

namespace Tests\Feature;

use App\Models\Classe;
use App\Models\Eleve;
use App\Models\Enseignant;
use App\Models\Inscription;
use App\Models\User;
use App\Services\AnneeScolaire;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Actions groupées de la section des élèves : suppression multiple et
 * définition multiple d'une colonne, sur les fiches comme sur les inscriptions.
 */
class ElevesInscriptionsBulkTest extends TestCase
{
    use RefreshDatabase;

    private Classe $classe;

    protected function setUp(): void
    {
        parent::setUp();
        $this->classe = Classe::create(['nom' => '2nde F4-BA', 'code' => '2F4BA', 'niveau' => 'Seconde']);
    }

    private function actingAsBackoffice(): void
    {
        $user = User::factory()->create();
        $this->withToken($user->createToken('backoffice')->plainTextToken);
    }

    private function eleve(string $matricule): Eleve
    {
        return Eleve::create([
            'matricule' => $matricule,
            'nom' => "Nom {$matricule}",
            'sexe' => Eleve::SEXE_FEMININ,
        ]);
    }

    public function test_suppression_multiple_de_fiches_eleves(): void
    {
        $this->actingAsBackoffice();
        $a = $this->eleve('M1');
        $b = $this->eleve('M2');
        $c = $this->eleve('M3');

        $this->postJson('/api/eleves/bulk-delete', ['ids' => [$a->id, $b->id]])
            ->assertOk()
            ->assertJsonPath('supprimes', 2);

        $this->assertDatabaseMissing('eleves', ['id' => $a->id]);
        $this->assertDatabaseHas('eleves', ['id' => $c->id]);
    }

    public function test_definition_multiple_du_sexe_sur_des_fiches(): void
    {
        $this->actingAsBackoffice();
        $a = $this->eleve('M1');
        $b = $this->eleve('M2');

        $this->postJson('/api/eleves/bulk-update', [
            'ids' => [$a->id, $b->id],
            'champ' => 'sexe',
            'valeur' => Eleve::SEXE_MASCULIN,
        ])->assertOk()->assertJsonPath('modifies', 2);

        $this->assertSame(Eleve::SEXE_MASCULIN, $a->fresh()->sexe);
        $this->assertSame(Eleve::SEXE_MASCULIN, $b->fresh()->sexe);
    }

    public function test_un_champ_identite_nest_pas_modifiable_en_lot(): void
    {
        $this->actingAsBackoffice();
        $a = $this->eleve('M1');

        // Le matricule identifie l'élève : hors liste blanche.
        $this->postJson('/api/eleves/bulk-update', [
            'ids' => [$a->id],
            'champ' => 'matricule',
            'valeur' => 'X9',
        ])->assertStatus(422);
    }

    public function test_deplacement_multiple_dinscriptions_vers_une_classe(): void
    {
        $this->actingAsBackoffice();
        $autre = Classe::create(['nom' => '1re F2', 'code' => '1F2', 'niveau' => 'Première']);
        $annee = AnneeScolaire::courante();

        $i1 = Inscription::create(['eleve_id' => $this->eleve('M1')->id, 'classe_id' => $this->classe->id, 'annee_scolaire' => $annee]);
        $i2 = Inscription::create(['eleve_id' => $this->eleve('M2')->id, 'classe_id' => $this->classe->id, 'annee_scolaire' => $annee]);

        $this->postJson('/api/inscriptions/bulk-update', [
            'ids' => [$i1->id, $i2->id],
            'champ' => 'classe_id',
            'valeur' => $autre->id,
        ])->assertOk()->assertJsonPath('modifies', 2);

        $this->assertSame($autre->id, $i1->fresh()->classe_id);
        $this->assertSame($autre->id, $i2->fresh()->classe_id);
    }

    public function test_statut_multiple_sur_inscriptions(): void
    {
        $this->actingAsBackoffice();
        $annee = AnneeScolaire::courante();
        $i1 = Inscription::create(['eleve_id' => $this->eleve('M1')->id, 'classe_id' => $this->classe->id, 'annee_scolaire' => $annee]);

        $this->postJson('/api/inscriptions/bulk-update', [
            'ids' => [$i1->id],
            'champ' => 'statut',
            'valeur' => Inscription::STATUT_REDOUBLANT,
        ])->assertOk();

        $this->assertSame(Inscription::STATUT_REDOUBLANT, $i1->fresh()->statut);
    }

    public function test_un_enseignant_ne_peut_pas_agir_en_lot(): void
    {
        $a = $this->eleve('M1');
        $enseignant = Enseignant::factory()->create();
        $this->withToken($enseignant->createToken('mobile')->plainTextToken);

        $this->postJson('/api/eleves/bulk-delete', ['ids' => [$a->id]])->assertForbidden();
    }
}
