<?php

namespace Tests\Feature;

use App\Models\Accreditation;
use App\Models\Enseignant;
use App\Models\Fonction;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Détail « qui porte », fusion et actions groupées sur les fonctions du personnel. */
class FonctionActionsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $user = User::factory()->create([
            'accreditation_id' => Accreditation::create(['label' => 'Direction', 'acces_total' => true])->id,
        ]);
        $this->withToken($user->createToken('backoffice')->plainTextToken);
    }

    public function test_le_detail_liste_le_personnel_qui_porte_la_fonction(): void
    {
        $fonction = Fonction::create(['nom' => 'Surveillant ZZT', 'famille' => 'Vie scolaire', 'niveau' => 5]);
        Enseignant::factory()->create(['nom' => 'MBALLA JEAN', 'fonction_id' => $fonction->id, 'fonction' => 'Surveillant ZZT']);
        Enseignant::factory()->create(['nom' => 'ADJA SALAMATOU', 'fonction_id' => $fonction->id, 'fonction' => 'Surveillant ZZT']);

        $this->getJson("/api/fonctions/{$fonction->id}/personnel")
            ->assertOk()
            ->assertJsonPath('fonction.nom', 'Surveillant ZZT')
            ->assertJsonCount(2, 'personnel')
            ->assertJsonPath('personnel.0.nom', 'ADJA SALAMATOU'); // tri par nom
    }

    public function test_la_fusion_reporte_le_personnel_et_supprime_les_sources(): void
    {
        $cible = Fonction::create(['nom' => 'Cible Fusion ZZT', 'famille' => 'Enseignement', 'niveau' => 7]);
        $source = Fonction::create(['nom' => 'Source Fusion ZZT', 'famille' => 'Autre', 'niveau' => 5]);
        $prof = Enseignant::factory()->create(['fonction_id' => $source->id, 'fonction' => 'Source Fusion ZZT']);

        $this->postJson('/api/fonctions/fusionner', ['cible_id' => $cible->id, 'source_ids' => [$source->id]])
            ->assertOk()
            ->assertJsonPath('fusionnees', 1)
            ->assertJsonPath('personnel_deplace', 1);

        $this->assertDatabaseMissing('fonctions', ['id' => $source->id]);
        $this->assertDatabaseHas('enseignants', ['id' => $prof->id, 'fonction_id' => $cible->id, 'fonction' => 'Cible Fusion ZZT']);
    }

    public function test_la_fusion_refuse_le_titre_du_chef_comme_source(): void
    {
        $cible = Fonction::create(['nom' => 'Cible Fusion ZZT', 'famille' => 'Enseignement', 'niveau' => 7]);
        $chef = Fonction::create(['nom' => 'Chef Fusion ZZT', 'famille' => 'Direction', 'niveau' => 1, 'est_chef' => true]);

        $this->postJson('/api/fonctions/fusionner', ['cible_id' => $cible->id, 'source_ids' => [$chef->id]])
            ->assertStatus(422);
        $this->assertDatabaseHas('fonctions', ['id' => $chef->id]);
    }

    public function test_bulk_delete_refuse_une_fonction_encore_portee(): void
    {
        $libre = Fonction::create(['nom' => 'Libre ZZT', 'famille' => 'Autre', 'niveau' => 5]);
        $portee = Fonction::create(['nom' => 'Portee ZZT', 'famille' => 'Direction', 'niveau' => 2]);
        Enseignant::factory()->create(['fonction_id' => $portee->id, 'fonction' => 'Portee ZZT']);

        $this->postJson('/api/fonctions/bulk-delete', ['ids' => [$libre->id, $portee->id]])
            ->assertStatus(422);
        $this->assertDatabaseHas('fonctions', ['id' => $libre->id]); // rien supprimé si un intrus bloque
    }

    public function test_bulk_update_pose_la_famille_sur_la_selection(): void
    {
        $a = Fonction::create(['nom' => 'Aide A ZZT', 'famille' => 'Autre', 'niveau' => 5]);
        $b = Fonction::create(['nom' => 'Aide B ZZT', 'famille' => 'Autre', 'niveau' => 5]);

        $this->postJson('/api/fonctions/bulk-update', ['ids' => [$a->id, $b->id], 'champ' => 'famille', 'valeur' => 'Appui'])
            ->assertOk()
            ->assertJsonPath('modifies', 2);

        $this->assertDatabaseHas('fonctions', ['id' => $a->id, 'famille' => 'Appui']);
    }
}
