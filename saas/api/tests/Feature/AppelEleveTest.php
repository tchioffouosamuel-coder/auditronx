<?php

namespace Tests\Feature;

use App\Models\Classe;
use App\Models\Discipline;
use App\Models\Eleve;
use App\Models\EmploiDuTemps;
use App\Models\Enseignant;
use App\Models\Inscription;
use App\Models\User;
use App\Services\AnneeScolaire;
use App\Services\TrimestresOuverts;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Appel des élèves par séance (un créneau d'emploi du temps à une date).
 * L'enseignant ne saisit que sur ses propres créneaux ; le back-office sur
 * tous. Le cumul est persisté pour alimenter le bloc CONDUITE du bulletin
 * (le branchement au bulletin est couvert par ConseilClasseTest).
 */
class AppelEleveTest extends TestCase
{
    use RefreshDatabase;

    private function cours(Enseignant $enseignant, Classe $classe): EmploiDuTemps
    {
        return EmploiDuTemps::create([
            'enseignant_id' => $enseignant->id,
            'classe_id' => $classe->id,
            'discipline_id' => Discipline::factory()->create()->id,
            'jour' => now()->isoWeekday(),
            'heure_debut' => '08:10',
            'heure_fin' => '09:30',
        ]);
    }

    private function inscrire(Classe $classe, string $matricule = 'E1'): Inscription
    {
        $eleve = Eleve::create(['matricule_national' => $matricule, 'nom' => 'ELEVE']);

        return Inscription::create([
            'eleve_id' => $eleve->id,
            'classe_id' => $classe->id,
            'annee_scolaire' => AnneeScolaire::courante(),
        ]);
    }

    public function test_un_enseignant_prend_lappel_de_son_cours_et_le_cumul_est_persiste(): void
    {
        $classe = Classe::factory()->create();
        $enseignant = Enseignant::factory()->create();
        $cours = $this->cours($enseignant, $classe);
        $inscription = $this->inscrire($classe);
        $this->withToken($enseignant->createToken('mobile')->plainTextToken);

        $this->postJson('/api/mes-cours-du-jour/appel', [
            'emploi_du_temps_id' => $cours->id,
            'date' => now()->toDateString(),
            'lignes' => [
                ['inscription_id' => $inscription->id, 'statut' => 'absent', 'motif' => 'maladie'],
            ],
        ])->assertOk()->assertJsonPath('eleves.0.statut', 'absent');

        // Motif justifiant → justifie=1 ; trimestre = le plus haut ouvert (défaut 1).
        $this->assertDatabaseHas('appels_eleves', [
            'inscription_id' => $inscription->id,
            'emploi_du_temps_id' => $cours->id,
            'statut' => 'absent',
            'motif' => 'maladie',
            'justifie' => true,
            'trimestre' => 1,
        ]);
    }

    public function test_marquer_present_efface_un_appel_anterieur(): void
    {
        $classe = Classe::factory()->create();
        $enseignant = Enseignant::factory()->create();
        $cours = $this->cours($enseignant, $classe);
        $inscription = $this->inscrire($classe);
        $this->withToken($enseignant->createToken('mobile')->plainTextToken);

        $corps = fn (string $statut) => [
            'emploi_du_temps_id' => $cours->id,
            'date' => now()->toDateString(),
            'lignes' => [['inscription_id' => $inscription->id, 'statut' => $statut]],
        ];

        $this->postJson('/api/mes-cours-du-jour/appel', $corps('absent'))->assertOk();
        $this->assertDatabaseCount('appels_eleves', 1);

        // Correction : repasser présent (sans remarque) efface la ligne.
        $this->postJson('/api/mes-cours-du-jour/appel', $corps('present'))->assertOk();
        $this->assertDatabaseCount('appels_eleves', 0);
    }

    public function test_un_enseignant_ne_peut_pas_prendre_lappel_dun_autre_cours(): void
    {
        $classe = Classe::factory()->create();
        $autre = Enseignant::factory()->create();
        $cours = $this->cours($autre, $classe);
        $inscription = $this->inscrire($classe);

        $enseignant = Enseignant::factory()->create();
        $this->withToken($enseignant->createToken('mobile')->plainTextToken);

        $this->postJson('/api/mes-cours-du-jour/appel', [
            'emploi_du_temps_id' => $cours->id,
            'date' => now()->toDateString(),
            'lignes' => [['inscription_id' => $inscription->id, 'statut' => 'absent']],
        ])->assertForbidden();

        $this->assertDatabaseCount('appels_eleves', 0);
    }

    public function test_le_backoffice_peut_prendre_lappel(): void
    {
        $classe = Classe::factory()->create();
        $enseignant = Enseignant::factory()->create();
        $cours = $this->cours($enseignant, $classe);
        $inscription = $this->inscrire($classe);

        $admin = User::factory()->create();
        $this->withToken($admin->createToken('backoffice')->plainTextToken);

        $this->postJson('/api/mes-cours-du-jour/appel', [
            'emploi_du_temps_id' => $cours->id,
            'date' => now()->toDateString(),
            'lignes' => [['inscription_id' => $inscription->id, 'statut' => 'retard']],
        ])->assertOk();

        $this->assertDatabaseHas('appels_eleves', [
            'inscription_id' => $inscription->id,
            'statut' => 'retard',
            'justifie' => false,
        ]);
    }
}
