<?php

namespace Tests\Feature;

use App\Models\Classe;
use App\Models\ClasseDiscipline;
use App\Models\Discipline;
use App\Models\Eleve;
use App\Models\Inscription;
use App\Models\NoteDiscipline;
use App\Models\User;
use App\Services\AnneeScolaire;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ElevesEvaluesTest extends TestCase
{
    use RefreshDatabase;

    public function test_un_eleve_note_dans_plusieurs_matieres_compte_une_seule_fois(): void
    {
        $classe = Classe::create(['nom' => 'A', 'code' => 'A', 'niveau' => 'Seconde', 'systeme_notation' => 'classique']);
        $matieres = collect(['MA', 'FR', 'AN'])->map(fn ($code) => ClasseDiscipline::create([
            'classe_id' => $classe->id,
            'discipline_id' => Discipline::create(['nom' => $code, 'code' => $code])->id,
            'coefficient' => 1,
        ]));

        // La fille réussit (14 partout), le garçon échoue en moyenne (12, 6, 6),
        // le troisième élève n'a aucune note.
        foreach ([['F', [14, 14, 14]], ['M', [12, 6, 6]], ['M', []]] as $i => [$sexe, $notes]) {
            $eleve = Eleve::create(['matricule_national' => "M$i", 'nom' => "Nom$i", 'prenoms' => 'Test', 'sexe' => $sexe]);
            $inscription = Inscription::create([
                'eleve_id' => $eleve->id, 'classe_id' => $classe->id,
                'annee_scolaire' => AnneeScolaire::courante(), 'statut' => 'actif', 'actif' => true,
            ]);
            foreach ($notes as $k => $note) {
                NoteDiscipline::create([
                    'inscription_id' => $inscription->id, 'classe_discipline_id' => $matieres[$k]->id,
                    'trimestre' => 1, 'sequence' => 1, 'note' => $note,
                ]);
            }
        }
        $this->withToken(User::factory()->create()->createToken('backoffice')->plainTextToken);

        $this->getJson('/api/stats/pedagogie?trimestre=1')->assertOk()
            ->assertJsonCount(3, 'lignes')
            ->assertJsonCount(1, 'eleves_par_classe')
            ->assertJsonPath('eleves_par_classe.0.cycle', 'Cycle 2')
            ->assertJsonPath('eleves_par_classe.0.specialite', 'Sans spécialité')
            ->assertJsonPath('eleves_par_classe.0.eleves', ['f' => 1, 'g' => 1, 't' => 2])
            ->assertJsonPath('eleves_par_classe.0.reussite', ['f' => 1, 'g' => 0, 't' => 1]);
    }
}
