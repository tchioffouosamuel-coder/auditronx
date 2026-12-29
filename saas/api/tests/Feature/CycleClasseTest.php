<?php

namespace Tests\Feature;

use App\Models\Classe;
use App\Models\Eleve;
use App\Models\Inscription;
use App\Models\User;
use App\Services\AnneeScolaire;
use App\Services\CycleNiveau;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CycleClasseTest extends TestCase
{
    use RefreshDatabase;

    public function test_le_cycle_se_deduit_du_niveau(): void
    {
        $attendus = [
            1 => ['1ère année', '2ème année', '3ème année', '4ème année', '6ème', '5e', '4ème', '3e', 'Form 1', 'Form 5', '1', '5'],
            2 => ['Seconde', '2nde', '1ère', '1ière', 'Première', 'Probatoire', 'Terminale', 'Tle', 'Lower Sixth', 'Upper Sixth', '6', '7'],
        ];

        foreach ($attendus as $cycle => $niveaux) {
            foreach ($niveaux as $niveau) {
                $this->assertSame($cycle, CycleNiveau::depuis($niveau), $niveau);
            }
        }

        foreach ([null, '', 'Autre'] as $inconnu) {
            $this->assertNull(CycleNiveau::depuis($inconnu));
        }
    }

    public function test_la_liste_des_classes_porte_le_cycle(): void
    {
        Classe::create(['nom' => '1A ESF', 'code' => '1A_ESF', 'niveau' => '1ère année']);
        Classe::create(['nom' => 'TLE F3', 'code' => 'TLE_F3', 'niveau' => 'Terminale']);
        $this->withToken(User::factory()->create()->createToken('backoffice')->plainTextToken);

        $this->getJson('/api/classes')->assertOk()
            ->assertJsonPath('data.0.cycle', 1)
            ->assertJsonPath('data.1.cycle', 2);
    }

    public function test_la_liste_des_classes_compte_les_inscrits_actifs_de_l_annee(): void
    {
        $classe = Classe::create(['nom' => 'A', 'code' => 'A', 'niveau' => 'Seconde', 'effectif' => 30]);
        Classe::create(['nom' => 'B', 'code' => 'B', 'niveau' => 'Seconde']);
        $courante = AnneeScolaire::courante();
        foreach ([[$courante, true], [$courante, true], [$courante, false], ['2001-2002', true]] as $i => [$annee, $actif]) {
            $eleve = Eleve::create(['matricule_national' => "M$i", 'nom' => "Nom$i", 'prenoms' => 'Test']);
            Inscription::create(['eleve_id' => $eleve->id, 'classe_id' => $classe->id, 'annee_scolaire' => $annee])
                ->update(['actif' => $actif]);
        }
        $this->withToken(User::factory()->create()->createToken('backoffice')->plainTextToken);

        $this->getJson('/api/classes')->assertOk()
            ->assertJsonPath('data.0.inscrits_count', 2)
            ->assertJsonPath('data.0.effectif', 30)
            ->assertJsonPath('data.1.inscrits_count', 0);
    }
}
