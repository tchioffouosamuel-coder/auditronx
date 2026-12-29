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
            'matricule_national' => $matricule,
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
            'champ' => 'matricule_national',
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

    public function test_transfert_cree_linscription_si_elle_nexiste_pas(): void
    {
        $this->actingAsBackoffice();
        $cible = Classe::create(['nom' => '1re F2', 'code' => '1F2', 'niveau' => 'Première']);
        $eleve = $this->eleve('M1');

        $this->postJson('/api/eleves/transferer', [
            'ids' => [$eleve->id],
            'classe_id' => $cible->id,
        ])->assertOk()->assertJsonPath('transferes', 1);

        $this->assertDatabaseHas('inscriptions', [
            'eleve_id' => $eleve->id,
            'classe_id' => $cible->id,
            'statut' => Inscription::STATUT_REGULIER,
            'actif' => true,
        ]);
    }

    public function test_transfert_deplace_sans_changer_le_statut(): void
    {
        $this->actingAsBackoffice();
        $annee = AnneeScolaire::courante();
        $cible = Classe::create(['nom' => '1re F2', 'code' => '1F2', 'niveau' => 'Première']);
        $eleve = $this->eleve('M1');
        Inscription::create([
            'eleve_id' => $eleve->id,
            'classe_id' => $this->classe->id,
            'annee_scolaire' => $annee,
            'statut' => Inscription::STATUT_REDOUBLANT,
        ]);

        $this->postJson('/api/eleves/transferer', [
            'ids' => [$eleve->id],
            'classe_id' => $cible->id,
        ])->assertOk();

        // Déplacé, et toujours redoublant : un transfert ne change pas le statut.
        $this->assertSame(1, Inscription::where('eleve_id', $eleve->id)->count());
        $this->assertDatabaseHas('inscriptions', [
            'eleve_id' => $eleve->id,
            'classe_id' => $cible->id,
            'statut' => Inscription::STATUT_REDOUBLANT,
        ]);
    }

    public function test_transfert_multiple(): void
    {
        $this->actingAsBackoffice();
        $cible = Classe::create(['nom' => '1re F2', 'code' => '1F2', 'niveau' => 'Première']);
        $a = $this->eleve('M1');
        $b = $this->eleve('M2');

        $this->postJson('/api/eleves/transferer', [
            'ids' => [$a->id, $b->id],
            'classe_id' => $cible->id,
        ])->assertOk()->assertJsonPath('transferes', 2);

        $this->assertSame(2, Inscription::where('classe_id', $cible->id)->count());
    }

    public function test_creation_avec_classe_inscrit_leleve(): void
    {
        $this->actingAsBackoffice();

        $this->postJson('/api/eleves', [
            'nom' => 'NOUVEL ELEVE',
            'classe_id' => $this->classe->id,
        ])->assertCreated();

        $eleve = Eleve::where('nom', 'NOUVEL ELEVE')->firstOrFail();
        $this->assertDatabaseHas('inscriptions', [
            'eleve_id' => $eleve->id,
            'classe_id' => $this->classe->id,
            'annee_scolaire' => AnneeScolaire::courante(),
            'statut' => Inscription::STATUT_REGULIER,
        ]);
    }

    public function test_creation_sans_classe_ne_cree_pas_dinscription(): void
    {
        $this->actingAsBackoffice();

        $this->postJson('/api/eleves', [
            'nom' => 'SANS CLASSE',
        ])->assertCreated();

        $this->assertSame(0, Inscription::count());
    }

    public function test_creation_sans_matricule_nen_fabrique_pas(): void
    {
        $this->actingAsBackoffice();

        $this->postJson('/api/eleves', ['nom' => 'SANS MATRICULE'])->assertCreated();

        $eleve = Eleve::where('nom', 'SANS MATRICULE')->firstOrFail();
        $this->assertNull($eleve->matricule_national);
        $this->assertArrayNotHasKey('matricule', $eleve->getAttributes());
    }

    public function test_effectifs_compte_filles_garcons_total_par_classe(): void
    {
        $this->actingAsBackoffice();
        $annee = AnneeScolaire::courante();

        $f1 = Eleve::create(['matricule_national' => 'F1', 'nom' => 'A', 'sexe' => Eleve::SEXE_FEMININ]);
        $f2 = Eleve::create(['matricule_national' => 'F2', 'nom' => 'B', 'sexe' => Eleve::SEXE_FEMININ]);
        $g1 = Eleve::create(['matricule_national' => 'G1', 'nom' => 'C', 'sexe' => Eleve::SEXE_MASCULIN]);
        foreach ([$f1, $f2, $g1] as $e) {
            Inscription::create(['eleve_id' => $e->id, 'classe_id' => $this->classe->id, 'annee_scolaire' => $annee]);
        }

        $ligne = collect($this->getJson('/api/classes/effectifs')->assertOk()->json('classes'))
            ->firstWhere('id', $this->classe->id);

        $this->assertSame(2, $ligne['filles']);
        $this->assertSame(1, $ligne['garcons']);
        $this->assertSame(3, $ligne['total']);
        $this->assertSame(0, $ligne['redoublants']);
    }

    public function test_effectifs_detaille_les_redoublants_par_sexe(): void
    {
        $this->actingAsBackoffice();
        $annee = AnneeScolaire::courante();
        $cas = [
            ['F1', Eleve::SEXE_FEMININ, Inscription::STATUT_REDOUBLANT],
            ['F2', Eleve::SEXE_FEMININ, Inscription::STATUT_REGULIER],
            ['G1', Eleve::SEXE_MASCULIN, Inscription::STATUT_REDOUBLANT],
            ['G2', Eleve::SEXE_MASCULIN, Inscription::STATUT_REDOUBLANT],
            ['X1', null, Inscription::STATUT_REGULIER],
        ];
        foreach ($cas as [$matricule, $sexe, $statut]) {
            $eleve = Eleve::create(['matricule_national' => $matricule, 'nom' => $matricule, 'sexe' => $sexe]);
            Inscription::create(['eleve_id' => $eleve->id, 'classe_id' => $this->classe->id, 'annee_scolaire' => $annee, 'statut' => $statut]);
        }

        $ligne = collect($this->getJson('/api/classes/effectifs')->assertOk()->json('classes'))
            ->firstWhere('id', $this->classe->id);

        $this->assertSame(1, $ligne['redoublants_filles']);
        $this->assertSame(2, $ligne['redoublants_garcons']);
        $this->assertSame(3, $ligne['redoublants']);
        $this->assertSame(2, $ligne['filles']);
        $this->assertSame(2, $ligne['garcons']);
        // L'élève sans sexe renseigné n'entre que dans le total.
        $this->assertSame(5, $ligne['total']);
    }

    public function test_un_enseignant_ne_peut_pas_agir_en_lot(): void
    {
        $a = $this->eleve('M1');
        $enseignant = Enseignant::factory()->create();
        $this->withToken($enseignant->createToken('mobile')->plainTextToken);

        $this->postJson('/api/eleves/bulk-delete', ['ids' => [$a->id]])->assertForbidden();
    }
}
