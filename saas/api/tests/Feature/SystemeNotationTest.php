<?php

namespace Tests\Feature;

use App\Models\Classe;
use App\Models\ClasseDiscipline;
use App\Models\Discipline;
use App\Models\Enseignant;
use App\Models\Specialite;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Second système de notation (ancien / classique) : fondations.
 *
 * 1. Chaque classe porte un système de notation (`apc` par défaut, ou
 *    `classique`) que l'administration pose, classe par classe.
 * 2. Une classe classique attribue ses matières (disciplines existantes) avec,
 *    sur le couple (classe, discipline), un coefficient et un enseignant chargé
 *    — jamais sur la discipline, que deux classes partagent sans partager leurs
 *    coefficients. C'est l'équivalent classique de la maquette APC.
 */
class SystemeNotationTest extends TestCase
{
    use RefreshDatabase;

    private Specialite $specialite;

    private Classe $classe;

    protected function setUp(): void
    {
        parent::setUp();

        $this->specialite = Specialite::create(['code' => 'ELT', 'nom' => 'Électrotechnique']);
        $this->classe = Classe::create([
            'nom' => '3e année ELT',
            'code' => '3ELT',
            'niveau' => 'Troisième',
            'specialite_id' => $this->specialite->id,
            'effectif' => 40,
        ]);
    }

    private function actingAsBackoffice(): User
    {
        $user = User::factory()->create();
        $this->withToken($user->createToken('backoffice')->plainTextToken);

        return $user;
    }

    private function discipline(string $code, string $nom, int $coefficient = 1): Discipline
    {
        $discipline = Discipline::create(['code' => $code, 'nom' => $nom, 'coefficient' => $coefficient]);
        $this->specialite->disciplines()->attach($discipline->id);

        return $discipline;
    }

    /* ------------------------------------------------------------------ */
    /* Système de notation par classe                                      */
    /* ------------------------------------------------------------------ */

    public function test_une_classe_demarre_en_apc(): void
    {
        $this->assertSame(Classe::SYSTEME_APC, $this->classe->fresh()->systeme_notation);
    }

    public function test_le_systeme_se_lit_et_se_pose_en_lot(): void
    {
        $this->actingAsBackoffice();
        $autre = Classe::create(['nom' => '4e ELT', 'code' => '4ELT', 'niveau' => 'Quatrième']);

        $this->getJson('/api/classes/systemes-notation')
            ->assertOk()
            ->assertJsonFragment(['id' => $this->classe->id, 'systeme_notation' => 'apc']);

        $this->putJson('/api/classes/systemes-notation', [
            'classes' => [
                ['id' => $this->classe->id, 'systeme_notation' => 'classique'],
                ['id' => $autre->id, 'systeme_notation' => 'apc'],
            ],
        ])->assertOk()->assertJsonPath('modifies', 2);

        $this->assertSame('classique', $this->classe->fresh()->systeme_notation);
        $this->assertSame('apc', $autre->fresh()->systeme_notation);
    }

    public function test_un_systeme_inconnu_est_refuse(): void
    {
        $this->actingAsBackoffice();

        $this->putJson('/api/classes/systemes-notation', [
            'classes' => [['id' => $this->classe->id, 'systeme_notation' => 'lmd']],
        ])->assertStatus(422)->assertJsonValidationErrors('classes.0.systeme_notation');
    }

    public function test_le_systeme_sedite_avec_la_classe(): void
    {
        $this->actingAsBackoffice();

        $this->putJson("/api/classes/{$this->classe->id}", [
            'nom' => '3e année ELT',
            'code' => '3ELT',
            'systeme_notation' => 'classique',
        ])->assertOk()->assertJsonPath('systeme_notation', 'classique');
    }

    /* ------------------------------------------------------------------ */
    /* Attribution des matières (coefficient + enseignant)                 */
    /* ------------------------------------------------------------------ */

    public function test_initialiser_reprend_les_disciplines_de_la_specialite(): void
    {
        $this->actingAsBackoffice();
        $this->discipline('MATH', 'Mathématiques', 4);
        $this->discipline('FR', 'Français', 3);

        // Le coefficient par défaut est 1 (il ne vient plus de la discipline,
        // qui n'en porte plus) : 2 matières → total 2.
        $this->postJson("/api/classes/{$this->classe->id}/matieres/initialiser")
            ->assertOk()
            ->assertJsonPath('total_coefficient', 2);

        $lignes = collect(
            $this->getJson("/api/classes/{$this->classe->id}/matieres")->json('lignes')
        )->keyBy('code');

        // Coefficient par défaut = 1 pour chaque matière reprise.
        $this->assertEquals(1, $lignes['MATH']['coefficient']);
        $this->assertEquals(1, $lignes['FR']['coefficient']);
    }

    public function test_initialiser_sans_specialite_est_refuse(): void
    {
        $this->actingAsBackoffice();
        $classe = Classe::create(['nom' => 'Sans spé', 'code' => 'NOSP', 'niveau' => 'Troisième']);

        $this->postJson("/api/classes/{$classe->id}/matieres/initialiser")->assertStatus(422);
    }

    public function test_les_matieres_senregistrent_avec_coefficient_et_enseignant(): void
    {
        $this->actingAsBackoffice();
        $math = $this->discipline('MATH', 'Mathématiques');
        $fr = $this->discipline('FR', 'Français');
        $prof = Enseignant::factory()->create(['nom' => 'M. NKODO']);

        $this->putJson("/api/classes/{$this->classe->id}/matieres", [
            'lignes' => [
                ['discipline_id' => $math->id, 'coefficient' => 4.5, 'enseignant_id' => $prof->id, 'ordre' => 0],
                ['discipline_id' => $fr->id, 'coefficient' => 3, 'ordre' => 1],
            ],
        ])->assertOk();

        $lignes = collect($this->getJson("/api/classes/{$this->classe->id}/matieres")->json('lignes'))->keyBy('code');

        $this->assertSame(4.5, $lignes['MATH']['coefficient']);
        $this->assertSame('M. NKODO', $lignes['MATH']['enseignant']);
        $this->assertNull($lignes['FR']['enseignant_id']);
    }

    /** L'envoi remplace la liste : une matière retirée disparaît. */
    public function test_une_matiere_retiree_de_lenvoi_disparait(): void
    {
        $this->actingAsBackoffice();
        $math = $this->discipline('MATH', 'Mathématiques');
        $fr = $this->discipline('FR', 'Français');

        $this->putJson("/api/classes/{$this->classe->id}/matieres", [
            'lignes' => [
                ['discipline_id' => $math->id, 'coefficient' => 4],
                ['discipline_id' => $fr->id, 'coefficient' => 3],
            ],
        ])->assertOk();

        $this->putJson("/api/classes/{$this->classe->id}/matieres", [
            'lignes' => [['discipline_id' => $math->id, 'coefficient' => 4]],
        ])->assertOk();

        $this->assertSame(1, ClasseDiscipline::where('classe_id', $this->classe->id)->count());
    }

    /** Une liste vide vide la classe (toutes retirées). */
    public function test_une_liste_vide_retire_toutes_les_matieres(): void
    {
        $this->actingAsBackoffice();
        $math = $this->discipline('MATH', 'Mathématiques');
        $this->putJson("/api/classes/{$this->classe->id}/matieres", [
            'lignes' => [['discipline_id' => $math->id, 'coefficient' => 4]],
        ])->assertOk();

        $this->putJson("/api/classes/{$this->classe->id}/matieres", ['lignes' => []])->assertOk();

        $this->assertSame(0, ClasseDiscipline::where('classe_id', $this->classe->id)->count());
    }

    public function test_un_coefficient_hors_bornes_est_refuse(): void
    {
        $this->actingAsBackoffice();
        $math = $this->discipline('MATH', 'Mathématiques');

        $this->putJson("/api/classes/{$this->classe->id}/matieres", [
            'lignes' => [['discipline_id' => $math->id, 'coefficient' => 0]],
        ])->assertStatus(422)->assertJsonValidationErrors('lignes.0.coefficient');

        $this->putJson("/api/classes/{$this->classe->id}/matieres", [
            'lignes' => [['discipline_id' => $math->id, 'coefficient' => 25]],
        ])->assertStatus(422)->assertJsonValidationErrors('lignes.0.coefficient');
    }

    public function test_une_discipline_en_double_est_refusee(): void
    {
        $this->actingAsBackoffice();
        $math = $this->discipline('MATH', 'Mathématiques');

        $this->putJson("/api/classes/{$this->classe->id}/matieres", [
            'lignes' => [
                ['discipline_id' => $math->id, 'coefficient' => 4],
                ['discipline_id' => $math->id, 'coefficient' => 3],
            ],
        ])->assertStatus(422)->assertJsonValidationErrors('lignes.1.discipline_id');
    }

    public function test_supprimer_une_classe_emporte_ses_matieres(): void
    {
        $this->actingAsBackoffice();
        $math = $this->discipline('MATH', 'Mathématiques');
        $this->putJson("/api/classes/{$this->classe->id}/matieres", [
            'lignes' => [['discipline_id' => $math->id, 'coefficient' => 4]],
        ])->assertOk();

        $this->deleteJson("/api/classes/{$this->classe->id}")->assertNoContent();

        $this->assertSame(0, ClasseDiscipline::count());
        $this->assertSame(1, Discipline::count());
    }

    public function test_un_enseignant_lit_les_matieres_mais_ne_les_modifie_pas(): void
    {
        $math = $this->discipline('MATH', 'Mathématiques');
        ClasseDiscipline::create(['classe_id' => $this->classe->id, 'discipline_id' => $math->id, 'coefficient' => 4]);

        $enseignant = Enseignant::factory()->create();
        $this->withToken($enseignant->createToken('mobile')->plainTextToken);

        $this->getJson("/api/classes/{$this->classe->id}/matieres")
            ->assertOk()
            ->assertJsonPath('total_coefficient', 4);

        $this->postJson("/api/classes/{$this->classe->id}/matieres/initialiser")->assertForbidden();
        $this->putJson("/api/classes/{$this->classe->id}/matieres", ['lignes' => []])->assertForbidden();
        $this->putJson('/api/classes/systemes-notation', [
            'classes' => [['id' => $this->classe->id, 'systeme_notation' => 'classique']],
        ])->assertForbidden();

        $this->assertSame(1, ClasseDiscipline::count());
    }
}
