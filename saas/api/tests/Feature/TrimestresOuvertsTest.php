<?php

namespace Tests\Feature;

use App\Models\Classe;
use App\Models\ClasseModule;
use App\Models\Eleve;
use App\Models\Enseignant;
use App\Models\Inscription;
use App\Models\Module;
use App\Models\Specialite;
use App\Models\User;
use App\Services\AnneeScolaire;
use App\Services\TrimestresOuverts;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Ouverture/fermeture des trimestres à la saisie. Un enseignant ne saisit que
 * dans un trimestre ouvert ; la Direction ouvre, ferme et garde la main.
 */
class TrimestresOuvertsTest extends TestCase
{
    use RefreshDatabase;

    private Specialite $specialite;

    private Classe $classe;

    protected function setUp(): void
    {
        parent::setUp();
        $this->specialite = Specialite::create(['code' => 'TPV', 'nom' => 'Transformation']);
        $this->classe = Classe::create([
            'nom' => '1re TPV', 'code' => '1TPV', 'niveau' => 'Seconde',
            'specialite_id' => $this->specialite->id,
        ]);
    }

    private function actingAsBackoffice(): void
    {
        $user = User::factory()->create();
        $this->withToken($user->createToken('backoffice')->plainTextToken);
    }

    /** Un module programmé sur tous les trimestres, éventuellement attribué. */
    private function moduleAttribue(?Enseignant $enseignant = null): ClasseModule
    {
        $module = Module::create([
            'specialite_id' => $this->specialite->id, 'niveau' => 'Seconde',
            'code' => 'C1', 'intitule' => 'Module C1',
            'bloc' => Module::BLOC_COMPETENCES_PARTICULIERES, 'credit' => 4,
        ]);

        return ClasseModule::create([
            'classe_id' => $this->classe->id, 'module_id' => $module->id,
            'credit' => 4, 'volume_horaire' => 150, 'trimestres' => [1, 2, 3],
            'enseignant_id' => $enseignant?->id,
        ]);
    }

    private function inscrit(): Inscription
    {
        $eleve = Eleve::create(['matricule_national' => 'M1', 'nom' => 'ALPHA']);

        return Inscription::create([
            'eleve_id' => $eleve->id, 'classe_id' => $this->classe->id,
            'annee_scolaire' => AnneeScolaire::courante(),
        ]);
    }

    public function test_par_defaut_seul_le_premier_trimestre_est_ouvert(): void
    {
        $annee = AnneeScolaire::courante();
        $this->assertTrue(TrimestresOuverts::estOuvert($annee, 1));
        $this->assertFalse(TrimestresOuverts::estOuvert($annee, 2));
        $this->assertFalse(TrimestresOuverts::estOuvert($annee, 3));
    }

    public function test_lendpoint_de_lecture_rend_le_defaut(): void
    {
        $this->actingAsBackoffice();

        $this->getJson('/api/parametres/trimestres')
            ->assertOk()
            ->assertJsonPath('ouverts', [1]);
    }

    public function test_la_direction_ouvre_un_trimestre(): void
    {
        $this->actingAsBackoffice();
        $annee = AnneeScolaire::courante();

        $this->putJson('/api/parametres/trimestres', ['ouverts' => [1, 2]])
            ->assertOk()
            ->assertJsonPath('ouverts', [1, 2]);

        $this->assertTrue(TrimestresOuverts::estOuvert($annee, 2));
    }

    public function test_un_enseignant_ne_peut_pas_saisir_dans_un_trimestre_ferme(): void
    {
        $enseignant = Enseignant::factory()->create();
        $ligne = $this->moduleAttribue($enseignant);
        $inscription = $this->inscrit();
        $this->withToken($enseignant->createToken('mobile')->plainTextToken);

        // T2 fermé par défaut : refus explicite avant même d'écrire.
        $this->putJson('/api/notes/bulk', [
            'classe_id' => $this->classe->id,
            'trimestre' => 2,
            'classe_module_id' => $ligne->id,
            'notes' => [['inscription_id' => $inscription->id, 'moyenne_uea' => 50, 'note_integratrice' => 30]],
        ])->assertStatus(422)->assertJsonValidationErrors('trimestre');

        $this->assertDatabaseCount('notes_modules', 0);
    }

    public function test_un_enseignant_saisit_une_fois_le_trimestre_ouvert(): void
    {
        $enseignant = Enseignant::factory()->create();
        $ligne = $this->moduleAttribue($enseignant);
        $inscription = $this->inscrit();
        TrimestresOuverts::definir(AnneeScolaire::courante(), [1, 2]);
        $this->withToken($enseignant->createToken('mobile')->plainTextToken);

        $this->putJson('/api/notes/bulk', [
            'classe_id' => $this->classe->id,
            'trimestre' => 2,
            'classe_module_id' => $ligne->id,
            'notes' => [['inscription_id' => $inscription->id, 'moyenne_uea' => 50, 'note_integratrice' => 30]],
        ])->assertOk();

        $this->assertDatabaseCount('notes_modules', 1);
    }

    public function test_la_direction_saisit_dans_un_trimestre_ferme(): void
    {
        $ligne = $this->moduleAttribue();
        $inscription = $this->inscrit();
        $this->actingAsBackoffice();

        // T3 fermé par défaut, mais la Direction garde la main.
        $this->putJson('/api/notes/bulk', [
            'classe_id' => $this->classe->id,
            'trimestre' => 3,
            'classe_module_id' => $ligne->id,
            'notes' => [['inscription_id' => $inscription->id, 'moyenne_uea' => 50, 'note_integratrice' => 30]],
        ])->assertOk();

        $this->assertDatabaseCount('notes_modules', 1);
    }
}
