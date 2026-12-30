<?php

namespace Tests\Feature;

use App\Models\Accreditation;
use App\Models\Classe;
use App\Models\ClasseDiscipline;
use App\Models\Discipline;
use App\Models\Eleve;
use App\Models\EmploiDuTemps;
use App\Models\Enseignant;
use App\Models\Inscription;
use App\Models\LeconRealisee;
use App\Models\NoteDiscipline;
use App\Models\Programme;
use App\Models\ProgrammeOfficiel;
use App\Models\ProgressionLecon;
use App\Models\Specialite;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Fusion de deux matières saisies en double : rien de rattaché ne doit se perdre. */
class FusionDisciplinesTest extends TestCase
{
    use RefreshDatabase;

    private const ANNEE = '2026/2027';

    private Discipline $eps;

    private Discipline $sport;

    protected function setUp(): void
    {
        parent::setUp();
        $this->eps = Discipline::create(['code' => 'EPS', 'nom' => 'E.P.S']);
        $this->sport = Discipline::create(['code' => 'SPORT', 'nom' => 'E.P.S (Sport)']);
        $this->connecter(null);
    }

    private function connecter(?Accreditation $accreditation): void
    {
        $user = User::factory()->create(['accreditation_id' => $accreditation?->id]);
        $this->withToken($user->createToken('backoffice')->plainTextToken);
    }

    private function classe(string $code): Classe
    {
        return Classe::create(['nom' => $code, 'code' => $code, 'niveau' => 'Seconde', 'systeme_notation' => 'classique']);
    }

    private function suit(Classe $classe, Discipline $d, float $coef, ?int $enseignantId = null): ClasseDiscipline
    {
        return ClasseDiscipline::create([
            'classe_id' => $classe->id, 'discipline_id' => $d->id, 'coefficient' => $coef, 'enseignant_id' => $enseignantId,
        ]);
    }

    private function eleve(Classe $classe): Inscription
    {
        $eleve = Eleve::create([
            'matricule_national' => 'M'.fake()->unique()->numberBetween(1000, 999999),
            'nom' => 'ELEVE', 'prenoms' => 'Test', 'sexe' => Eleve::SEXE_MASCULIN,
        ]);

        return Inscription::create(['eleve_id' => $eleve->id, 'classe_id' => $classe->id, 'annee_scolaire' => self::ANNEE, 'actif' => true]);
    }

    private function note(Inscription $i, ClasseDiscipline $cd, int $sequence, ?float $note): NoteDiscipline
    {
        return NoteDiscipline::create([
            'inscription_id' => $i->id, 'classe_discipline_id' => $cd->id, 'trimestre' => 1, 'sequence' => $sequence, 'note' => $note,
        ]);
    }

    private function cours(Classe $classe, Discipline $d, int $jour = 1): EmploiDuTemps
    {
        return EmploiDuTemps::create([
            'enseignant_id' => Enseignant::factory()->create()->id, 'classe_id' => $classe->id, 'discipline_id' => $d->id,
            'jour' => $jour, 'heure_debut' => '08:00', 'heure_fin' => '09:00',
        ]);
    }

    private function lecon(Programme $p, int $ordre, string $titre): ProgressionLecon
    {
        return ProgressionLecon::create(['programme_id' => $p->id, 'trimestre' => 1, 'ordre' => $ordre, 'unite_enseignement' => $titre]);
    }

    private function fusionner()
    {
        return $this->postJson('/api/disciplines/fusion', ['conservee_id' => $this->eps->id, 'absorbee_id' => $this->sport->id]);
    }

    private function apercu()
    {
        return $this->getJson("/api/disciplines/fusion?conservee_id={$this->eps->id}&absorbee_id={$this->sport->id}");
    }

    public function test_tout_passe_a_la_matiere_gardee(): void
    {
        $classe = $this->classe('2ESF');
        $cd = $this->suit($classe, $this->sport, 2);
        $note = $this->note($this->eleve($classe), $cd, 1, 14);
        $cours = $this->cours($classe, $this->sport);
        $programme = Programme::create(['discipline_id' => $this->sport->id, 'classe_id' => $classe->id, 'annee_scolaire' => self::ANNEE, 'nb_seances_prevues' => 20]);
        $spe = Specialite::create(['code' => 'ESF', 'nom' => 'ESF']);
        $this->sport->specialites()->attach($spe);

        $this->apercu()->assertOk()->assertJson(['cours' => 1, 'classes' => 1, 'notes' => 1, 'programmes' => 1, 'conflits' => []]);
        $this->assertNotNull($this->sport->fresh());

        $this->fusionner()->assertOk()->assertJsonPath('specialites.0.id', $spe->id);

        $this->assertNull($this->sport->fresh());
        $this->assertSame($this->eps->id, $cd->fresh()->discipline_id);
        $this->assertSame($cd->id, $note->fresh()->classe_discipline_id);
        $this->assertSame($this->eps->id, $cours->fresh()->discipline_id);
        $this->assertSame($this->eps->id, $programme->fresh()->discipline_id);
    }

    public function test_dans_une_classe_commune_le_rattachement_note_est_garde(): void
    {
        $classe = $this->classe('2STT');
        $prof = Enseignant::factory()->create();
        $vide = $this->suit($classe, $this->eps, 1, $prof->id);
        $notee = $this->suit($classe, $this->sport, 2);
        $note = $this->note($this->eleve($classe), $notee, 1, 12);

        $this->apercu()->assertJsonPath('classes_communes.0.coefficient', 2)
            ->assertJsonPath('classes_communes.0.coefficient_retire', 1);
        $this->fusionner()->assertOk();

        $this->assertNull($vide->fresh());
        $this->assertSame($this->eps->id, $notee->fresh()->discipline_id);
        $this->assertSame($prof->id, $notee->fresh()->enseignant_id);
        $this->assertSame($notee->id, $note->fresh()->classe_discipline_id);
    }

    public function test_des_notes_complementaires_se_reunissent(): void
    {
        $classe = $this->classe('2STT');
        $a = $this->suit($classe, $this->eps, 2);
        $b = $this->suit($classe, $this->sport, 2);
        $eleve = $this->eleve($classe);
        $this->note($eleve, $a, 1, 10);
        $this->note($eleve, $a, 2, null);
        $this->note($eleve, $b, 1, 10);
        $this->note($eleve, $b, 2, 15);

        $this->fusionner()->assertOk();

        $notes = NoteDiscipline::where('classe_discipline_id', $a->id)->orderBy('sequence')->pluck('note', 'sequence');
        $this->assertSame([1 => 10.0, 2 => 15.0], $notes->map(fn ($n) => (float) $n)->all());
        $this->assertSame(2, NoteDiscipline::count());
    }

    public function test_deux_notes_differentes_bloquent_la_fusion_sans_rien_changer(): void
    {
        $classe = $this->classe('2STT');
        $eleve = $this->eleve($classe);
        $this->note($eleve, $this->suit($classe, $this->eps, 2), 1, 10);
        $this->note($eleve, $this->suit($classe, $this->sport, 2), 1, 13);
        $cours = $this->cours($classe, $this->sport);

        $this->apercu()->assertJsonPath('conflits.0.classe', '2STT')->assertJsonPath('conflits.0.notes', 1);
        $this->fusionner()->assertStatus(422);

        $this->assertNotNull($this->sport->fresh());
        $this->assertSame($this->sport->id, $cours->fresh()->discipline_id);
        $this->assertSame(2, NoteDiscipline::count());
    }

    public function test_les_lecons_de_deux_programmes_se_reunissent(): void
    {
        $classe = $this->classe('2STT');
        $programme = fn (Discipline $d, int $n) => Programme::create(['discipline_id' => $d->id, 'classe_id' => $classe->id, 'annee_scolaire' => self::ANNEE, 'nb_seances_prevues' => $n]);
        $garde = $programme($this->eps, 10);
        $retire = $programme($this->sport, 12);
        $course = $this->lecon($garde, 1, 'Course');
        $eval = $this->lecon($garde, 2, 'Évaluation');
        $course2 = $this->lecon($retire, 1, 'course ');
        $eval1 = $this->lecon($retire, 2, 'Évaluation');
        $eval2 = $this->lecon($retire, 3, 'Évaluation');

        $cours = $this->cours($classe, $this->sport);
        $faire = fn (ProgressionLecon $l, bool $achevee) => LeconRealisee::create(['enseignant_id' => $cours->enseignant_id, 'emploi_du_temps_id' => $cours->id, 'progression_lecon_id' => $l->id, 'date' => '2026-10-05', 'achevee' => $achevee]);
        $faire($course, false);
        $faire($course2, true);
        $faire($eval1, false);

        $this->fusionner()->assertOk();

        $this->assertSame([12, 1], [$garde->fresh()->nb_seances_prevues, Programme::count()]);
        $this->assertSame([$course->id, $eval->id, $eval2->id], $garde->lecons()->orderBy('ordre')->pluck('id')->all());
        $this->assertTrue(LeconRealisee::where('progression_lecon_id', $course->id)->sole()->achevee);
        $this->assertSame(1, LeconRealisee::where('progression_lecon_id', $eval->id)->count());
    }

    public function test_les_referentiels_transversaux_de_meme_niveau_se_reunissent(): void
    {
        $officiel = fn (Discipline $d) => ProgrammeOfficiel::create(['discipline_id' => $d->id, 'niveau' => 'Seconde', 'annee_scolaire' => self::ANNEE, 'nb_seances_prevues' => 5]);
        $garde = $officiel($this->eps);
        $retire = $officiel($this->sport);
        $programme = Programme::create(['discipline_id' => $this->sport->id, 'classe_id' => $this->classe('2A')->id, 'annee_scolaire' => self::ANNEE, 'nb_seances_prevues' => 5, 'programme_officiel_id' => $retire->id]);

        $this->fusionner()->assertOk();

        $this->assertSame(1, ProgrammeOfficiel::count());
        $this->assertSame($garde->id, (int) $programme->fresh()->programme_officiel_id);
    }

    public function test_refuse_de_fusionner_une_matiere_avec_elle_meme(): void
    {
        $this->postJson('/api/disciplines/fusion', ['conservee_id' => $this->eps->id, 'absorbee_id' => $this->eps->id])->assertStatus(422);
    }

    public function test_refuse_un_perimetre_etranger(): void
    {
        $this->connecter(Accreditation::create(['label' => 'Chef', 'groupe' => 'Sciences']));
        $this->fusionner()->assertForbidden();
        $this->apercu()->assertForbidden();
        $this->assertNotNull($this->sport->fresh());
    }
}
