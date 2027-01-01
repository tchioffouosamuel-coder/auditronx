<?php

namespace Tests\Feature;

use App\Models\BulletinClassique;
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
 * Conseil de classe classique : gel des bulletins, verrou des notes,
 * décision du conseil, validation et réouverture.
 */
class ConseilClassiqueTest extends TestCase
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

    private function note(Inscription $i, ClasseDiscipline $m, int $seq, float $note, int $trimestre = 1): void
    {
        NoteDiscipline::create([
            'inscription_id' => $i->id, 'classe_discipline_id' => $m->id,
            'trimestre' => $trimestre, 'sequence' => $seq, 'note' => $note,
        ]);
    }

    /** Deux élèves, deux matières complètes au trimestre 1. */
    private function scenario(): array
    {
        $a = $this->eleve('Alpha');
        $b = $this->eleve('Bravo');
        foreach ([$a, $b] as $i) {
            foreach ([$this->maths, $this->francais] as $m) {
                $this->note($i, $m, 1, 14);
                $this->note($i, $m, 2, 12);
            }
        }

        return [$a, $b];
    }

    private function generer(): void
    {
        $this->postJson('/api/conseil-classique/generer', [
            'classe_id' => $this->classe->id, 'periode' => '1',
        ])->assertOk();
    }

    public function test_generer_fige_les_bulletins_en_brouillon(): void
    {
        $this->actingAsBackoffice();
        $this->scenario();

        $this->generer();

        $this->assertSame(2, BulletinClassique::count());
        $this->assertTrue(BulletinClassique::where('statut', 'brouillon')->count() === 2);
        // 2 matières × 2 bulletins = 4 lignes.
        $this->assertSame(4, \App\Models\BulletinClassiqueLigne::count());
    }

    public function test_letat_sans_obstacle_est_validable(): void
    {
        $this->actingAsBackoffice();
        $this->scenario();
        $this->generer();

        $this->getJson('/api/conseil-classique?classe_id='.$this->classe->id.'&periode=1')
            ->assertOk()
            ->assertJsonPath('statut', 'brouillon')
            ->assertJsonPath('a_jour', true)
            ->assertJsonPath('obstacles', []);
    }

    public function test_un_bulletin_incomplet_bloque_la_validation(): void
    {
        $this->actingAsBackoffice();
        $a = $this->eleve('Alpha');
        // Seulement Maths : Français non noté -> bulletin incomplet.
        $this->note($a, $this->maths, 1, 14);
        $this->note($a, $this->maths, 2, 12);
        $this->generer();

        $etat = $this->getJson('/api/conseil-classique?classe_id='.$this->classe->id.'&periode=1')->assertOk();
        $this->assertNotEmpty($etat->json('obstacles'));

        $this->postJson('/api/conseil-classique/valider', ['classe_id' => $this->classe->id, 'periode' => '1'])
            ->assertStatus(422);
    }

    public function test_valider_fige_et_verrouille_les_notes(): void
    {
        $this->actingAsBackoffice();
        $this->scenario();
        $this->generer();

        $this->postJson('/api/conseil-classique/valider', ['classe_id' => $this->classe->id, 'periode' => '1'])
            ->assertOk()
            ->assertJsonPath('statut', 'valide');

        // Toutes les notes du trimestre 1 sont verrouillées.
        $this->assertSame(0, NoteDiscipline::where('trimestre', 1)->whereNull('verrouillee_at')->count());

        // Une tentative de resaisie d'une note verrouillée est refusée.
        $insc = Inscription::first();
        $this->putJson('/api/notes-classiques/bulk?classe_id='.$this->classe->id.'&trimestre=1&sequence=1', [
            'classe_discipline_id' => $this->maths->id,
            'notes' => [['inscription_id' => $insc->id, 'note' => 8]],
        ])->assertStatus(422)->assertJsonValidationErrors('notes');
    }

    public function test_le_conseil_modifie_la_decision(): void
    {
        $this->actingAsBackoffice();
        [$a] = $this->scenario();
        $this->generer();

        $bulletin = BulletinClassique::where('inscription_id', $a->id)->firstOrFail();
        // 13/20 -> décision proposée « admis » ; le conseil tranche « insuffisant ».
        $this->putJson('/api/bulletins-classiques/'.$bulletin->id, ['decision' => 'insuffisant'])
            ->assertOk()
            ->assertJsonPath('decision_conseil', 'insuffisant')
            ->assertJsonPath('decision', 'insuffisant');
    }

    public function test_regenerer_un_conseil_valide_est_refuse(): void
    {
        $this->actingAsBackoffice();
        $this->scenario();
        $this->generer();
        $this->postJson('/api/conseil-classique/valider', ['classe_id' => $this->classe->id, 'periode' => '1'])->assertOk();

        $this->postJson('/api/conseil-classique/generer', ['classe_id' => $this->classe->id, 'periode' => '1'])
            ->assertStatus(422);
    }

    public function test_rouvrir_deverrouille_et_permet_une_nouvelle_version(): void
    {
        $this->actingAsBackoffice();
        $this->scenario();
        $this->generer();
        $this->postJson('/api/conseil-classique/valider', ['classe_id' => $this->classe->id, 'periode' => '1'])->assertOk();

        $this->postJson('/api/conseil-classique/rouvrir', [
            'classe_id' => $this->classe->id, 'periode' => '1', 'motif' => 'Correction de note',
        ])->assertOk();

        // Notes déverrouillées.
        $this->assertSame(0, NoteDiscipline::whereNotNull('verrouillee_at')->count());

        // Régénération possible -> version 2 pour chaque élève.
        $this->generer();
        $this->assertSame(2, BulletinClassique::max('version'));
        // L'ancienne version est conservée (remplacée), pas effacée.
        $this->assertSame(2, BulletinClassique::whereNotNull('remplace_at')->count());
    }

    public function test_une_note_modifiee_est_reprise_automatiquement(): void
    {
        $this->actingAsBackoffice();
        [$a] = $this->scenario();
        $this->generer();

        // Une note change après le calcul : l'empreinte ne correspond plus.
        NoteDiscipline::where('inscription_id', $a->id)->where('classe_discipline_id', $this->maths->id)
            ->where('sequence', 1)->update(['note' => 5]);

        // Calcul automatique : la simple lecture régénère le brouillon, donc le
        // conseil est de nouveau à jour sans action manuelle (plus de bouton).
        $this->getJson('/api/conseil-classique?classe_id='.$this->classe->id.'&periode=1')
            ->assertOk()
            ->assertJsonPath('a_jour', true);
    }

    public function test_le_pdf_fige_se_genere(): void
    {
        $this->actingAsBackoffice();
        $this->scenario();
        $this->generer();

        $ligne = BulletinClassique::with('lignes')->firstOrFail()->lignes->firstOrFail();
        $this->assertSame([14, 12], $ligne->notes_sequences['evaluations']);

        NoteDiscipline::query()->update(['note' => 5]);
        $this->getJson('/api/conseil-classique/donnees?classe_id='.$this->classe->id.'&periode=1')
            ->assertOk()
            ->assertJsonCount(2, 'bulletins')
            ->assertJsonPath('bulletins.0.lignes.0.evaluations', [14, 12])
            ->assertJsonPath('bulletins.0.lignes.0.moyenne', 13);

        $reponse = $this->get('/api/conseil-classique/pdf?classe_id='.$this->classe->id.'&periode=1');
        $reponse->assertOk();
        $this->assertSame('application/pdf', $reponse->headers->get('content-type'));
    }

    public function test_les_donnees_de_t2_incluent_le_snapshot_fige_de_t1(): void
    {
        $this->actingAsBackoffice();
        [$alpha, $bravo] = $this->scenario();
        $this->generer();

        foreach ([$alpha, $bravo] as $inscription) {
            foreach ([$this->maths, $this->francais] as $matiere) {
                $this->note($inscription, $matiere, 1, 16, 2);
                $this->note($inscription, $matiere, 2, 14, 2);
            }
        }
        $this->postJson('/api/conseil-classique/generer', [
            'classe_id' => $this->classe->id, 'periode' => '2',
        ])->assertOk();

        $this->getJson('/api/conseil-classique/donnees?classe_id='.$this->classe->id.'&periode=2')
            ->assertOk()
            ->assertJsonPath('historique.1.0.lignes.0.moyenne', 13)
            ->assertJsonPath('bulletins.0.lignes.0.moyenne', 15);
    }
}
