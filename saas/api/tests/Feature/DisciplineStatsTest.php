<?php

namespace Tests\Feature;

use App\Models\Accreditation;
use App\Models\Classe;
use App\Models\Discipline;
use App\Models\Programme;
use App\Models\ProgressionLecon;
use App\Models\Specialite;
use App\Models\User;
use App\Services\AnneeScolaire;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Statistiques d'une discipline : suivi pédagogique par classe + notes. */
class DisciplineStatsTest extends TestCase
{
    use RefreshDatabase;

    private function directeur(): void
    {
        $user = User::factory()->create([
            'accreditation_id' => Accreditation::create(['label' => 'Direction', 'acces_total' => true])->id,
        ]);
        $this->withToken($user->createToken('backoffice')->plainTextToken);
    }

    public function test_stats_discipline_repond_avec_la_structure_attendue(): void
    {
        $this->directeur();
        $annee = AnneeScolaire::courante();

        $spec = Specialite::create(['code' => 'A', 'nom' => 'Spé A']);
        $classe = Classe::create(['nom' => '1A', 'code' => '1A', 'specialite_id' => $spec->id]);
        $maths = Discipline::create(['nom' => 'Maths', 'code' => 'MA']);

        // Une matière rattachée à la classe (pivot classique) + une leçon planifiée.
        \App\Models\ClasseDiscipline::create([
            'classe_id' => $classe->id,
            'discipline_id' => $maths->id,
            'coefficient' => 2,
        ]);
        $prog = Programme::create([
            'discipline_id' => $maths->id,
            'classe_id' => $classe->id,
            'annee_scolaire' => $annee,
            'nb_seances_prevues' => 10,
        ]);
        ProgressionLecon::create([
            'programme_id' => $prog->id,
            'trimestre' => 1,
            'unite_enseignement' => 'Leçon 1',
            'ordre' => 1,
        ]);

        $this->getJson("/api/disciplines/{$maths->id}/stats?trimestre=1")
            ->assertOk()
            ->assertJsonPath('discipline.code', 'MA')
            ->assertJsonPath('pedagogique.0.classe', '1A')
            ->assertJsonPath('pedagogique.0.recouvrement.planifiees', 1)
            ->assertJsonPath('notes.nb_eleves', 0)
            ->assertJsonStructure([
                'discipline' => ['id', 'code', 'nom', 'specialites'],
                'pedagogique' => [['classe_id', 'classe', 'recouvrement', 'reussite', 'assiduite' => ['pointages', 'absences', 'taux']]],
                'notes' => ['nb_eleves', 'moyenne', 'max', 'min', 'taux_reussite', 'meilleurs', 'faibles'],
                'assiduite_eleves' => ['assidus', 'moins_assidus'],
            ]);
    }
}
