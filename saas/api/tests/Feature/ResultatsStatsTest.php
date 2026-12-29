<?php

namespace Tests\Feature;

use App\Models\Accreditation;
use App\Models\Classe;
use App\Models\ClasseDiscipline;
use App\Models\Discipline;
use App\Models\Eleve;
use App\Models\Inscription;
use App\Models\NoteDiscipline;
use App\Models\Specialite;
use App\Models\User;
use App\Services\AnneeScolaire;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Tableau de bord des résultats : effectif, réussite, moyennes, classement. */
class ResultatsStatsTest extends TestCase
{
    use RefreshDatabase;

    public function test_bilan_resultats_structure_et_calcul(): void
    {
        $annee = AnneeScolaire::courante();

        $spec = Specialite::create(['code' => 'A', 'nom' => 'Spé A', 'cycle' => '2']);
        $classe = Classe::create(['nom' => '1A', 'code' => '1A', 'niveau' => '1ere Année', 'specialite_id' => $spec->id, 'systeme_notation' => 'classique']);
        $maths = Discipline::create(['nom' => 'Maths', 'code' => 'MA']);
        $cd = ClasseDiscipline::create(['classe_id' => $classe->id, 'discipline_id' => $maths->id, 'coefficient' => 2]);

        // Deux élèves : une fille à 12/20 (réussite), un garçon à 8/20 (échec).
        foreach ([['F', 12], ['M', 8]] as [$sexe, $note]) {
            $eleve = Eleve::create(['matricule_national' => 'E-'.uniqid(), 'nom' => 'ELEVE', 'prenoms' => $sexe, 'sexe' => $sexe]);
            $inscription = Inscription::create([
                'eleve_id' => $eleve->id, 'classe_id' => $classe->id,
                'annee_scolaire' => $annee, 'statut' => 'actif', 'actif' => true,
            ]);
            NoteDiscipline::create([
                'inscription_id' => $inscription->id, 'classe_discipline_id' => $cd->id,
                'trimestre' => 1, 'sequence' => 1, 'note' => $note,
            ]);
        }

        $dir = User::factory()->create([
            'accreditation_id' => Accreditation::create(['label' => 'Direction', 'acces_total' => true])->id,
        ]);
        $this->withToken($dir->createToken('backoffice')->plainTextToken);

        $reponse = $this->getJson('/api/stats/resultats?trimestre=1')->assertOk();

        $reponse->assertJsonPath('global.effectif.t', 2);
        $reponse->assertJsonPath('global.evalues.t', 2);
        $reponse->assertJsonPath('global.moy_sup.t', 1); // seule la fille ≥ seuil
        $reponse->assertJsonPath('global.reussite.t', 50);
        $reponse->assertJsonPath('classement.0.classe', '1A');
        // Le cycle vient du niveau (1ère année), pas de la spécialité (2).
        $reponse->assertJsonPath('par_cycle.0.groupe', 'Cycle 1');
        $reponse->assertJsonStructure([
            'global' => ['effectif', 'evalues', 'participation', 'moy_sup', 'reussite', 'min', 'max', 'moyenne'],
            'par_cycle', 'par_niveau', 'par_classe', 'classement',
            'palmares' => [['systeme', 'label', 'meilleurs', 'faibles']],
        ]);
        // Palmarès scindé par système : la classe est classique, un seul bloc.
        $this->assertSame('classique', $reponse->json('palmares.0.systeme'));
        $this->assertSame('ELEVE F', $reponse->json('palmares.0.meilleurs.0.eleve'));
    }

    public function test_le_bilan_resultats_sexporte_en_pdf(): void
    {
        $dir = User::factory()->create([
            'accreditation_id' => Accreditation::create(['label' => 'Direction', 'acces_total' => true])->id,
        ]);
        $this->withToken($dir->createToken('backoffice')->plainTextToken);

        // L'include de l'entête établissement ne doit pas écraser la variable
        // `$entete` (ligne d'en-tête des tableaux) du blade.
        $this->get('/api/stats/resultats/export?format=pdf&trimestre=1')
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');
    }
}
