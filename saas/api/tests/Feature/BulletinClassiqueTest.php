<?php

namespace Tests\Feature;

use App\Models\Classe;
use App\Models\ClasseDiscipline;
use App\Models\Discipline;
use App\Models\Eleve;
use App\Models\Inscription;
use App\Models\NoteDiscipline;
use App\Models\Specialite;
use App\Models\User;
use App\Services\AnneeScolaire;
use App\Services\BaremeClassique;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Bulletin de l'ancien système (classique) : moyennes de matière (moyenne des
 * séquences), moyenne générale pondérée par coefficient, rangs, statistiques de
 * classe, et rendu PDF.
 */
class BulletinClassiqueTest extends TestCase
{
    use RefreshDatabase;

    private Classe $classe;

    private ClasseDiscipline $maths;

    private ClasseDiscipline $francais;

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

        $m = Discipline::create(['code' => 'MATH', 'nom' => 'Mathématiques']);
        $f = Discipline::create(['code' => 'FR', 'nom' => 'Français']);
        $this->maths = ClasseDiscipline::create(['classe_id' => $this->classe->id, 'discipline_id' => $m->id, 'coefficient' => 4, 'ordre' => 1]);
        $this->francais = ClasseDiscipline::create(['classe_id' => $this->classe->id, 'discipline_id' => $f->id, 'coefficient' => 2, 'ordre' => 2]);
    }

    private function actingAsBackoffice(): void
    {
        $user = User::factory()->create();
        $this->withToken($user->createToken('backoffice')->plainTextToken);
    }

    private function eleve(string $nom): Inscription
    {
        $eleve = Eleve::create([
            'matricule_national' => 'M'.fake()->unique()->numberBetween(1000, 999999),
            'nom' => $nom, 'prenoms' => 'T', 'sexe' => Eleve::SEXE_MASCULIN,
        ]);

        return Inscription::create([
            'eleve_id' => $eleve->id, 'classe_id' => $this->classe->id,
            'annee_scolaire' => $this->annee, 'actif' => true,
        ]);
    }

    private function note(Inscription $insc, ClasseDiscipline $matiere, int $trimestre, int $sequence, float $note): void
    {
        NoteDiscipline::create([
            'inscription_id' => $insc->id, 'classe_discipline_id' => $matiere->id,
            'trimestre' => $trimestre, 'sequence' => $sequence, 'note' => $note,
        ]);
    }

    /** Deux élèves, deux matières, deux séquences au trimestre 1. */
    private function scenario(): array
    {
        $a = $this->eleve('Alpha');
        $b = $this->eleve('Bravo');
        // A : Maths 16/14 -> 15 ; Français 12/10 -> 11
        $this->note($a, $this->maths, 1, 1, 16);
        $this->note($a, $this->maths, 1, 2, 14);
        $this->note($a, $this->francais, 1, 1, 12);
        $this->note($a, $this->francais, 1, 2, 10);
        // B : Maths 10/10 -> 10 ; Français 14/14 -> 14
        $this->note($b, $this->maths, 1, 1, 10);
        $this->note($b, $this->maths, 1, 2, 10);
        $this->note($b, $this->francais, 1, 1, 14);
        $this->note($b, $this->francais, 1, 2, 14);

        return [$a, $b];
    }

    public function test_lapercu_calcule_moyennes_rangs_et_stats(): void
    {
        $this->actingAsBackoffice();
        [$alpha] = $this->scenario();
        $alpha->eleve->update(['date_naissance' => '2010-05-23', 'lieu_naissance' => 'Bertoua']);

        $reponse = $this->getJson('/api/bulletins-classiques/classe/'.$this->classe->id.'/apercu?periode=1')
            ->assertOk();

        // Trié par rang : Alpha (13.67) devant Bravo (11.33).
        $reponse->assertJsonPath('bulletins.0.eleve.nom_complet', 'Alpha T');
        $reponse->assertJsonPath('bulletins.0.eleve.date_naissance', '2010-05-23');
        $reponse->assertJsonPath('bulletins.0.eleve.lieu_naissance', 'Bertoua');
        $reponse->assertJsonPath('bulletins.0.rang', 1);
        $reponse->assertJsonPath('bulletins.0.moyenne_generale', 13.67);
        $reponse->assertJsonPath('bulletins.1.rang', 2);
        $reponse->assertJsonPath('bulletins.1.moyenne_generale', 11.33);

        // Ligne Maths (ordre 1) d'Alpha : moyenne 15, total 60, rang matière 1.
        $reponse->assertJsonPath('bulletins.0.lignes.0.code', 'MATH');
        $reponse->assertJsonPath('bulletins.0.lignes.0.evaluations', [16, 14]);
        $reponse->assertJsonPath('bulletins.0.lignes.0.moyennes_trimestres.1', 15);
        // Entiers après round-trip JSON (15.0 -> 15) : comparaison lâche.
        $this->assertEquals(15, $reponse->json('bulletins.0.lignes.0.moyenne'));
        $this->assertEquals(60, $reponse->json('bulletins.0.lignes.0.total'));
        $reponse->assertJsonPath('bulletins.0.lignes.0.rang_matiere', 1);
        $this->assertEquals(10, $reponse->json('bulletins.0.lignes.0.min'));
        $this->assertEquals(15, $reponse->json('bulletins.0.lignes.0.max'));

        // En Français, Bravo (14) devance Alpha (11).
        $reponse->assertJsonPath('bulletins.0.lignes.1.code', 'FR');
        $reponse->assertJsonPath('bulletins.0.lignes.1.rang_matiere', 2);

        // Stats de classe.
        $reponse->assertJsonPath('bulletins.0.moyenne_classe', 12.5);
        $reponse->assertJsonPath('bulletins.0.moyenne_max', 13.67);
        $reponse->assertJsonPath('bulletins.0.effectif_reussite', 2);
    }

    public function test_une_matiere_sans_note_est_exclue_de_la_moyenne(): void
    {
        $this->actingAsBackoffice();
        $a = $this->eleve('Alpha');
        // Seulement Maths : Français non noté -> exclu, pas compté zéro.
        $this->note($a, $this->maths, 1, 1, 12);
        $this->note($a, $this->maths, 1, 2, 12);

        $reponse = $this->getJson('/api/bulletins-classiques/classe/'.$this->classe->id.'/apercu?periode=1')
            ->assertOk()
            ->assertJsonPath('bulletins.0.lignes.1.moyenne', null);
        $this->assertEquals(12, $reponse->json('bulletins.0.moyenne_generale')); // = 12, pas (12*4)/(4+2)
    }

    public function test_le_bulletin_annuel_reprend_le_trimestre_rempli(): void
    {
        $this->actingAsBackoffice();
        $this->scenario(); // uniquement trimestre 1

        // Annuel = moyenne des trimestres renseignés ; seul T1 l'est.
        $this->getJson('/api/bulletins-classiques/classe/'.$this->classe->id.'/apercu?periode=annuel')
            ->assertOk()
            ->assertJsonPath('bulletins.0.moyenne_generale', 13.67);
    }

    public function test_le_pdf_de_classe_se_genere(): void
    {
        $this->actingAsBackoffice();
        $this->scenario();

        $reponse = $this->get('/api/bulletins-classiques/classe/'.$this->classe->id.'/pdf?periode=1');
        $reponse->assertOk();
        $this->assertSame('application/pdf', $reponse->headers->get('content-type'));
    }

    public function test_un_bulletin_classique_refuse_une_classe_apc(): void
    {
        $this->actingAsBackoffice();
        $this->classe->update(['systeme_notation' => 'apc']);

        $this->getJson('/api/bulletins-classiques/classe/'.$this->classe->id.'/apercu?periode=1')
            ->assertStatus(422);
    }

    public function test_une_periode_invalide_est_refusee(): void
    {
        $this->actingAsBackoffice();

        $this->getJson('/api/bulletins-classiques/classe/'.$this->classe->id.'/apercu?periode=9')
            ->assertStatus(422)->assertJsonValidationErrors('periode');
    }
}
