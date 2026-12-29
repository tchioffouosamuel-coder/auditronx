<?php

namespace Tests\Feature;

use App\Models\Accreditation;
use App\Models\Classe;
use App\Models\Discipline;
use App\Models\EmploiDuTemps;
use App\Models\Enseignant;
use App\Models\LeconRealisee;
use App\Models\Programme;
use App\Models\ProgressionLecon;
use App\Models\Specialite;
use App\Models\User;
use App\Services\AnneeScolaire;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Stats pédagogiques par matière (phase 5), scopées au périmètre. */
class PedagogieStatsTest extends TestCase
{
    use RefreshDatabase;

    private function lecon(Programme $programme, int $ordre): ProgressionLecon
    {
        return ProgressionLecon::create([
            'programme_id' => $programme->id,
            'trimestre' => 1,
            'unite_enseignement' => "Leçon $ordre",
            'ordre' => $ordre,
        ]);
    }

    public function test_recouvrement_par_matiere_scope_par_specialite(): void
    {
        $annee = AnneeScolaire::courante();
        $specA = Specialite::create(['code' => 'A', 'nom' => 'Spé A']);
        $specB = Specialite::create(['code' => 'B', 'nom' => 'Spé B']);
        $cA = Classe::create(['nom' => '1A', 'code' => '1A', 'specialite_id' => $specA->id]);
        $cB = Classe::create(['nom' => '1B', 'code' => '1B', 'specialite_id' => $specB->id]);

        $maths = Discipline::create(['nom' => 'Maths', 'code' => 'MA']);
        $maths->specialites()->attach($specA->id);

        // Classe A : 2 leçons planifiées, 1 réalisée → 50 %.
        $progA = Programme::create(['discipline_id' => $maths->id, 'classe_id' => $cA->id, 'annee_scolaire' => $annee, 'nb_seances_prevues' => 10]);
        $l1 = $this->lecon($progA, 1);
        $this->lecon($progA, 2);

        $enseignant = Enseignant::factory()->create();
        $edt = EmploiDuTemps::create([
            'enseignant_id' => $enseignant->id,
            'classe_id' => $cA->id,
            'discipline_id' => $maths->id,
            'jour' => 1,
            'heure_debut' => '08:00',
            'heure_fin' => '09:00',
        ]);
        LeconRealisee::create([
            'enseignant_id' => $enseignant->id,
            'emploi_du_temps_id' => $edt->id,
            'progression_lecon_id' => $l1->id,
            'date' => now()->toDateString(),
        ]);

        // Une absence : l'assiduité porte alors une clé "classe:discipline", ce
        // qui exerce la fusion des clés (régression #500 : clés mal lues).
        $eleve = \App\Models\Eleve::create(['matricule_national' => 'E-'.uniqid(), 'nom' => 'ELEVE', 'prenoms' => 'Test']);
        $inscription = \App\Models\Inscription::create([
            'eleve_id' => $eleve->id,
            'classe_id' => $cA->id,
            'annee_scolaire' => $annee,
            'statut' => 'actif',
            'actif' => true,
        ]);
        \App\Models\AppelEleve::create([
            'inscription_id' => $inscription->id,
            'emploi_du_temps_id' => $edt->id,
            'date' => now()->toDateString(),
            'annee_scolaire' => $annee,
            'trimestre' => 1,
            'statut' => \App\Models\AppelEleve::STATUT_ABSENT,
        ]);

        // Classe B (hors périmètre) : des leçons, qui ne doivent pas compter.
        $progB = Programme::create(['discipline_id' => $maths->id, 'classe_id' => $cB->id, 'annee_scolaire' => $annee, 'nb_seances_prevues' => 10]);
        $this->lecon($progB, 1);
        $this->lecon($progB, 2);
        $this->lecon($progB, 3);

        // Animateur de la spécialité A.
        $acc = Accreditation::create(['label' => 'Animateur A']);
        $acc->specialites()->attach($specA->id);
        $user = User::factory()->create(['accreditation_id' => $acc->id]);
        $this->withToken($user->createToken('backoffice')->plainTextToken);

        $reponse = $this->getJson('/api/stats/pedagogie?trimestre=1')->assertOk();

        // Grain classe × matière : une seule ligne (classe A, hors périmètre B).
        $reponse->assertJsonCount(1, 'lignes');
        $reponse->assertJsonPath('lignes.0.code', 'MA');
        $reponse->assertJsonPath('lignes.0.classe', '1A');
        // 1 réalisée / 2 prévues en présentiel pour la classe A SEULEMENT.
        $reponse->assertJsonPath('lignes.0.presentiel.prevues', 2);
        $reponse->assertJsonPath('lignes.0.presentiel.faites', 1);
        $reponse->assertJsonPath('lignes.0.presentiel.taux', 50);
        $reponse->assertJsonPath('lignes.0.assiduite.absences', 1);
    }

    public function test_acces_total_voit_toutes_les_classes(): void
    {
        $annee = AnneeScolaire::courante();
        $spec = Specialite::create(['code' => 'A', 'nom' => 'Spé A', 'cycle' => '2']);
        $c1 = Classe::create(['nom' => '1', 'code' => 'C1', 'niveau' => '1ère année', 'specialite_id' => $spec->id]);
        $c2 = Classe::create(['nom' => '2', 'code' => 'C2', 'niveau' => 'Terminale', 'specialite_id' => $spec->id]);
        $maths = Discipline::create(['nom' => 'Maths', 'code' => 'MA']);

        foreach ([$c1, $c2] as $classe) {
            $prog = Programme::create(['discipline_id' => $maths->id, 'classe_id' => $classe->id, 'annee_scolaire' => $annee, 'nb_seances_prevues' => 10]);
            $this->lecon($prog, 1);
            $this->lecon($prog, 2);
        }

        $dir = User::factory()->create([
            'accreditation_id' => Accreditation::create(['label' => 'Direction', 'acces_total' => true])->id,
        ]);
        $this->withToken($dir->createToken('backoffice')->plainTextToken);

        $this->getJson('/api/stats/pedagogie?trimestre=1')
            ->assertOk()
            // Une ligne par classe (grain classe × matière) : 2 classes, chacune
            // 2 leçons prévues en présentiel.
            ->assertJsonCount(2, 'lignes')
            ->assertJsonPath('lignes.0.presentiel.prevues', 2)
            ->assertJsonPath('lignes.1.presentiel.prevues', 2)
            // Même spécialité, cycles différents : c'est le niveau qui décide.
            ->assertJsonPath('lignes.0.cycle', 'Cycle 1')
            ->assertJsonPath('lignes.1.cycle', 'Cycle 2');
    }
}
