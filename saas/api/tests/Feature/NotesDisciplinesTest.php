<?php

namespace Tests\Feature;

use App\Models\Classe;
use App\Models\ClasseDiscipline;
use App\Models\Discipline;
use App\Models\Eleve;
use App\Models\Enseignant;
use App\Models\Inscription;
use App\Models\NoteDiscipline;
use App\Models\Specialite;
use App\Models\User;
use App\Services\AnneeScolaire;
use App\Services\BaremeClassique;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Saisie des notes de l'ancien système (classique) : note /20 par matière et
 * par séquence, périmètre enseignant, verrou de trimestre. Plus les formules du
 * barème (moyenne matière, moyenne générale pondérée, moyenne annuelle).
 */
class NotesDisciplinesTest extends TestCase
{
    use RefreshDatabase;

    private Classe $classe;

    private ClasseDiscipline $maths;

    private string $annee;

    protected function setUp(): void
    {
        parent::setUp();
        BaremeClassique::oublier();

        $specialite = Specialite::create(['code' => 'ELT', 'nom' => 'Électrotechnique']);
        $this->classe = Classe::create([
            'nom' => '3e ELT', 'code' => '3ELT', 'niveau' => 'Troisième',
            'specialite_id' => $specialite->id, 'systeme_notation' => 'classique',
        ]);
        $this->annee = AnneeScolaire::courante();

        $math = Discipline::create(['code' => 'MATH', 'nom' => 'Mathématiques']);
        $this->maths = ClasseDiscipline::create([
            'classe_id' => $this->classe->id, 'discipline_id' => $math->id, 'coefficient' => 4,
        ]);
    }

    private function actingAsBackoffice(): User
    {
        $user = User::factory()->create();
        $this->withToken($user->createToken('backoffice')->plainTextToken);

        return $user;
    }

    private function inscription(string $nom): Inscription
    {
        $eleve = Eleve::create([
            'matricule_national' => 'M'.fake()->unique()->numberBetween(1000, 999999),
            'nom' => $nom, 'prenoms' => 'Test', 'sexe' => Eleve::SEXE_MASCULIN,
        ]);

        return Inscription::create([
            'eleve_id' => $eleve->id, 'classe_id' => $this->classe->id,
            'annee_scolaire' => $this->annee, 'actif' => true,
        ]);
    }

    /* ------------------------------------------------------------------ */
    /* Barème (configuration + formules)                                   */
    /* ------------------------------------------------------------------ */

    public function test_le_bareme_classique_se_lit_et_sedite(): void
    {
        $this->actingAsBackoffice();

        $this->getJson('/api/parametres/bareme-classique')
            ->assertOk()
            ->assertJsonPath('note_maximale', 20)
            ->assertJsonPath('nombre_sequences', 2);

        $this->putJson('/api/parametres/bareme-classique', [
            'seuil_reussite' => 10, 'nombre_sequences' => 3,
        ])->assertOk()->assertJsonPath('nombre_sequences', 3);

        BaremeClassique::oublier();
        $this->assertSame(3, BaremeClassique::nombreSequences());
    }

    public function test_des_mentions_non_decroissantes_sont_refusees(): void
    {
        $this->actingAsBackoffice();

        $this->putJson('/api/parametres/bareme-classique', [
            'mentions' => ['Excellent' => 14, 'Très bien' => 16, 'Bien' => 14, 'Assez bien' => 12, 'Passable' => 10],
        ])->assertStatus(422)->assertJsonValidationErrors('mentions');
    }

    public function test_moyenne_matiere_ignore_les_sequences_vides(): void
    {
        $this->assertSame(13.0, BaremeClassique::moyenneMatiere([12, 14, null]));
        $this->assertNull(BaremeClassique::moyenneMatiere([null, null]));
    }

    public function test_moyenne_generale_est_ponderee_par_coefficient(): void
    {
        // (15×4 + 10×2) / (4+2) = 80/6 = 13.33
        $this->assertSame(13.33, BaremeClassique::moyenneGenerale([
            ['moyenne' => 15, 'coefficient' => 4],
            ['moyenne' => 10, 'coefficient' => 2],
            ['moyenne' => null, 'coefficient' => 3], // sans note : ignorée
        ]));
    }

    public function test_moyenne_annuelle_est_la_moyenne_des_trimestres(): void
    {
        $this->assertSame(12.5, BaremeClassique::moyenneAnnuelle([12, 13, null]));
    }

    public function test_mention_suit_les_bornes(): void
    {
        $this->assertSame('Très bien', BaremeClassique::mention(16));
        $this->assertSame('Passable', BaremeClassique::mention(10));
        $this->assertSame('Insuffisant', BaremeClassique::mention(9.5));
    }

    /* ------------------------------------------------------------------ */
    /* Saisie                                                              */
    /* ------------------------------------------------------------------ */

    public function test_une_note_senregistre_et_se_relit(): void
    {
        $this->actingAsBackoffice();
        $insc = $this->inscription('Bello');

        $this->putJson('/api/notes-classiques/bulk?classe_id='.$this->classe->id.'&trimestre=1&sequence=1', [
            'classe_discipline_id' => $this->maths->id,
            'notes' => [['inscription_id' => $insc->id, 'note' => 14.5, 'appreciation' => 'Bon travail']],
        ])->assertOk()->assertJsonPath('bilan.enregistrees', 1);

        $grille = $this->getJson('/api/notes-classiques?classe_id='.$this->classe->id
            .'&trimestre=1&sequence=1&classe_discipline_id='.$this->maths->id)->assertOk();
        $grille->assertJsonPath('eleves.0.note', 14.5);
        $grille->assertJsonPath('eleves.0.appreciation', 'Bon travail');
    }

    public function test_une_note_videe_est_supprimee(): void
    {
        $this->actingAsBackoffice();
        $insc = $this->inscription('Bello');
        NoteDiscipline::create([
            'inscription_id' => $insc->id, 'classe_discipline_id' => $this->maths->id,
            'trimestre' => 1, 'sequence' => 1, 'note' => 12,
        ]);

        $this->putJson('/api/notes-classiques/bulk?classe_id='.$this->classe->id.'&trimestre=1&sequence=1', [
            'classe_discipline_id' => $this->maths->id,
            'notes' => [['inscription_id' => $insc->id, 'note' => null, 'appreciation' => '']],
        ])->assertOk()->assertJsonPath('bilan.effacees', 1);

        $this->assertSame(0, NoteDiscipline::count());
    }

    public function test_une_note_au_dessus_de_vingt_est_refusee(): void
    {
        $this->actingAsBackoffice();
        $insc = $this->inscription('Bello');

        $this->putJson('/api/notes-classiques/bulk?classe_id='.$this->classe->id.'&trimestre=1&sequence=1', [
            'classe_discipline_id' => $this->maths->id,
            'notes' => [['inscription_id' => $insc->id, 'note' => 21]],
        ])->assertStatus(422)->assertJsonValidationErrors('notes.0.note');
    }

    public function test_une_sequence_hors_bornes_est_refusee(): void
    {
        $this->actingAsBackoffice();
        $this->inscription('Bello');

        // Par défaut 2 séquences : la séquence 3 n'existe pas.
        $this->getJson('/api/notes-classiques?classe_id='.$this->classe->id
            .'&trimestre=1&sequence=3&classe_discipline_id='.$this->maths->id)
            ->assertStatus(422)->assertJsonValidationErrors('sequence');
    }

    public function test_un_eleve_hors_classe_est_refuse(): void
    {
        $this->actingAsBackoffice();

        $autre = Classe::create(['nom' => '4e', 'code' => '4E', 'niveau' => 'Quatrième']);
        $eleve = Eleve::create(['matricule_national' => 'X1', 'nom' => 'Intrus', 'prenoms' => 'T', 'sexe' => Eleve::SEXE_MASCULIN]);
        $inscAutre = Inscription::create([
            'eleve_id' => $eleve->id, 'classe_id' => $autre->id, 'annee_scolaire' => $this->annee, 'actif' => true,
        ]);

        $this->putJson('/api/notes-classiques/bulk?classe_id='.$this->classe->id.'&trimestre=1&sequence=1', [
            'classe_discipline_id' => $this->maths->id,
            'notes' => [['inscription_id' => $inscAutre->id, 'note' => 12]],
        ])->assertStatus(422)->assertJsonValidationErrors('notes');
    }

    /* ------------------------------------------------------------------ */
    /* Périmètre et verrou de trimestre                                    */
    /* ------------------------------------------------------------------ */

    public function test_un_enseignant_ne_saisit_que_ses_matieres(): void
    {
        $insc = $this->inscription('Bello');
        // Matière attribuée à un autre enseignant.
        $autreProf = Enseignant::factory()->create();
        $this->maths->update(['enseignant_id' => $autreProf->id]);

        $prof = Enseignant::factory()->create();
        $this->withToken($prof->createToken('mobile')->plainTextToken);

        $this->putJson('/api/notes-classiques/bulk?classe_id='.$this->classe->id.'&trimestre=1&sequence=1', [
            'classe_discipline_id' => $this->maths->id,
            'notes' => [['inscription_id' => $insc->id, 'note' => 12]],
        ])->assertForbidden();

        $this->assertSame(0, NoteDiscipline::count());
    }

    public function test_un_enseignant_saisit_sa_matiere_dans_un_trimestre_ouvert(): void
    {
        $insc = $this->inscription('Bello');
        $prof = Enseignant::factory()->create();
        $this->maths->update(['enseignant_id' => $prof->id]);
        $this->withToken($prof->createToken('mobile')->plainTextToken);

        // Trimestre 1 est ouvert par défaut.
        $this->putJson('/api/notes-classiques/bulk?classe_id='.$this->classe->id.'&trimestre=1&sequence=1', [
            'classe_discipline_id' => $this->maths->id,
            'notes' => [['inscription_id' => $insc->id, 'note' => 12]],
        ])->assertOk();
    }

    public function test_un_enseignant_est_bloque_dans_un_trimestre_ferme(): void
    {
        $insc = $this->inscription('Bello');
        $prof = Enseignant::factory()->create();
        $this->maths->update(['enseignant_id' => $prof->id]);
        $this->withToken($prof->createToken('mobile')->plainTextToken);

        // Trimestre 2 est fermé par défaut (seul le 1 est ouvert).
        $this->putJson('/api/notes-classiques/bulk?classe_id='.$this->classe->id.'&trimestre=2&sequence=1', [
            'classe_discipline_id' => $this->maths->id,
            'notes' => [['inscription_id' => $insc->id, 'note' => 12]],
        ])->assertStatus(422)->assertJsonValidationErrors('trimestre');
    }

    public function test_la_direction_saisit_meme_trimestre_ferme(): void
    {
        $this->actingAsBackoffice();
        $insc = $this->inscription('Bello');

        $this->putJson('/api/notes-classiques/bulk?classe_id='.$this->classe->id.'&trimestre=2&sequence=1', [
            'classe_discipline_id' => $this->maths->id,
            'notes' => [['inscription_id' => $insc->id, 'note' => 12]],
        ])->assertOk();
    }

    public function test_lavancement_compte_les_sequences_remplies(): void
    {
        $this->actingAsBackoffice();
        $a = $this->inscription('Alpha');
        $b = $this->inscription('Bravo');

        // Une seule des deux séquences remplie pour les deux élèves.
        foreach ([$a, $b] as $insc) {
            NoteDiscipline::create([
                'inscription_id' => $insc->id, 'classe_discipline_id' => $this->maths->id,
                'trimestre' => 1, 'sequence' => 1, 'note' => 12,
            ]);
        }

        $reponse = $this->getJson('/api/notes-classiques/avancement?classe_id='.$this->classe->id.'&trimestre=1')
            ->assertOk();
        $reponse->assertJsonPath('effectif', 2);
        $reponse->assertJsonPath('matieres.0.saisies', 2);   // 2 notes (seq1) sur 4 attendues
        $reponse->assertJsonPath('matieres.0.attendus', 4);
        $reponse->assertJsonPath('matieres.0.complet', false);
        $reponse->assertJsonPath('matieres.0.par_sequence.0.complet', true);
        $reponse->assertJsonPath('matieres.0.par_sequence.1.complet', false);
    }
}
