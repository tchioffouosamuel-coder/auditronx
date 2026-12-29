<?php

namespace Tests\Feature;

use App\Models\Classe;
use App\Models\Eleve;
use App\Models\Enseignant;
use App\Models\Inscription;
use App\Models\ProfilEleve;
use App\Models\Transfert;
use App\Models\User;
use App\Services\AnneeScolaire;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Transferts, profils spécifiques et matricules nationaux. */
class ScolariteTest extends TestCase
{
    use RefreshDatabase;

    private Classe $classe;

    protected function setUp(): void
    {
        parent::setUp();
        $this->classe = Classe::create(['nom' => '1A COME', 'code' => '1A_COME', 'niveau' => '1ère année']);
        $this->withToken(User::factory()->create()->createToken('backoffice')->plainTextToken);
    }

    private function inscrire(string $nom, ?string $national = null): Inscription
    {
        $eleve = Eleve::create(['nom' => "Nom {$nom}", 'sexe' => 'F', 'matricule_national' => $national]);

        return Inscription::create([
            'eleve_id' => $eleve->id, 'classe_id' => $this->classe->id, 'annee_scolaire' => AnneeScolaire::courante(), 'actif' => true,
        ]);
    }

    private function transferer(Inscription $inscription)
    {
        return $this->postJson('/api/transferts', [
            'inscription_id' => $inscription->id,
            'etablissement_destination' => 'Lycée de Garoua',
            'date_depart' => '2026-12-29',
        ]);
    }

    public function test_un_transfert_sort_l_eleve_des_listes_sans_supprimer_son_inscription(): void
    {
        [$a, $b] = [$this->inscrire('A'), $this->inscrire('B')];

        $reponse = $this->transferer($a)->assertCreated()->assertJsonPath('numero', 1)->assertJsonPath('eleve.nom_complet', 'Nom A');
        $this->assertStringContainsString('-CT-', $reponse->json('reference'));

        $this->assertFalse($a->fresh()->actif);
        $this->getJson("/api/eleves?classe_id={$this->classe->id}")->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $b->eleve_id);
        $this->getJson('/api/eleves')->assertJsonCount(1, 'data');
        $this->getJson('/api/eleves/inscrits')->assertOk()->assertJsonCount(1, 'eleves')->assertJsonPath('eleves.0.nom_complet', 'Nom B');

        // Déjà parti : pas de second transfert.
        $this->transferer($a)->assertUnprocessable();
        $this->assertSame(1, Transfert::count());
    }

    public function test_annuler_un_transfert_reactive_l_eleve_sans_liberer_le_numero(): void
    {
        $a = $this->inscrire('A');
        $id = $this->transferer($a)->json('id');

        $this->deleteJson("/api/transferts/{$id}")->assertOk()->assertJsonPath('annule', true);
        $this->assertTrue($a->fresh()->actif);
        $this->deleteJson("/api/transferts/{$id}")->assertStatus(422);

        $this->transferer($a)->assertCreated()->assertJsonPath('numero', 2);
        $this->getJson('/api/transferts')->assertOk()->assertJsonCount(2);
    }

    public function test_les_profils_specifiques_s_ajoutent_et_se_retirent(): void
    {
        $a = $this->inscrire('A');
        $corps = ['eleve_id' => $a->eleve_id, 'categorie' => ProfilEleve::HANDICAP];

        $id = $this->postJson('/api/profils-eleves', $corps)->assertOk()->json('id');
        $this->postJson('/api/profils-eleves', $corps + ['precision' => 'Moteur'])->assertOk()->assertJsonPath('id', $id);
        $this->getJson('/api/profils-eleves')->assertOk()->assertJsonCount(1)->assertJsonPath('0.precision', 'Moteur');
        $this->postJson('/api/profils-eleves', ['categorie' => 'autre'] + $corps)->assertUnprocessable();

        $this->deleteJson("/api/profils-eleves/{$id}")->assertNoContent();
        $this->assertSame(0, ProfilEleve::count());
    }

    public function test_un_enseignant_n_accede_a_aucun_de_ces_ecrans(): void
    {
        $this->withToken(Enseignant::factory()->create()->createToken('mobile')->plainTextToken);

        foreach (['/api/profils-eleves', '/api/transferts', '/api/eleves/inscrits'] as $url) {
            $this->getJson($url)->assertForbidden();
        }
        $this->postJson('/api/matricule-national/import', ['lignes' => [['eleve_id' => 1]]])->assertForbidden();
    }

    public function test_l_import_des_matricules_simule_puis_applique(): void
    {
        $a = $this->inscrire('A');
        $b = $this->inscrire('B', '222');
        $c = $this->inscrire('C', '333');
        $d = $this->inscrire('D');
        $lignes = [
            ['eleve_id' => $a->eleve_id, 'matricule_national' => '111'],
            ['eleve_id' => $b->eleve_id, 'matricule_national' => ''],
            ['eleve_id' => $c->eleve_id, 'matricule_national' => '333'],
            ['eleve_id' => $d->eleve_id, 'matricule_national' => '222'],
            ['eleve_id' => 999999, 'matricule_national' => '999'],
        ];

        $this->postJson('/api/matricule-national/import', compact('lignes'))->assertOk()
            ->assertJsonPath('applique', false)
            ->assertJsonCount(1, 'changements')
            ->assertJsonPath('inchanges', 1)
            ->assertJsonPath('refus.0.motif', 'Déjà attribué à Nom B')
            ->assertJsonPath('refus.1.motif', 'Élève introuvable');
        $this->assertNull($a->eleve->fresh()->matricule_national);

        $this->postJson('/api/matricule-national/import', compact('lignes') + ['appliquer' => true])->assertOk();
        $this->assertSame(
            ['Nom A' => '111', 'Nom B' => '222', 'Nom C' => '333', 'Nom D' => null],
            Eleve::orderBy('nom')->pluck('matricule_national', 'nom')->all(),
        );
    }
}
