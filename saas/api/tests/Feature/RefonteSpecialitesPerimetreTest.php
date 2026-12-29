<?php

namespace Tests\Feature;

use App\Http\Controllers\Traits\AccessibleEnseignants;
use App\Http\Controllers\Traits\AccessiblesDisciplines;
use App\Models\Accreditation;
use App\Models\Classe;
use App\Models\Discipline;
use App\Models\EmploiDuTemps;
use App\Models\Enseignant;
use App\Models\Specialite;
use App\Models\User;
use App\Services\PerimetreEncadrement;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Refonte « autour de la Spécialité » — périmètre structuré (phase 2).
 *
 * Mode dual : une accréditation à portée structurée (spécialités/classes) filtre
 * par ces rattachements ; sans portée structurée, l'ancien périmètre texte reste
 * en vigueur (couvert par les autres tests, non régressés).
 */
class RefonteSpecialitesPerimetreTest extends TestCase
{
    use RefreshDatabase;

    private function enseignantIdsVus(User $user): array
    {
        return (new class
        {
            use AccessibleEnseignants;

            public function ids(User $user): array
            {
                return $this->enseignantsAccessibles($user)->pluck('id')->all();
            }
        })->ids($user);
    }

    private function disciplineIdsVues(User $user): array
    {
        return (new class
        {
            use AccessiblesDisciplines;

            public function ids(User $user): array
            {
                return $this->disciplinesAccessibles($user)->pluck('id')->all();
            }
        })->ids($user);
    }

    public function test_une_accreditation_par_specialite_voit_son_perimetre(): void
    {
        $specA = Specialite::create(['code' => 'A', 'nom' => 'Spé A']);
        $specB = Specialite::create(['code' => 'B', 'nom' => 'Spé B']);
        $classeA = Classe::create(['nom' => '1A', 'code' => '1A', 'specialite_id' => $specA->id]);

        // Enseignants : eA (spécialité de base A), eB (base B), eC (enseigne en A).
        $eA = Enseignant::factory()->create(['specialite_id' => $specA->id]);
        $eB = Enseignant::factory()->create(['specialite_id' => $specB->id]);
        $eC = Enseignant::factory()->create();

        // Disciplines : dA liée à A, dB liée à B, dT transversale, maths enseignée en A.
        $dA = Discipline::create(['nom' => 'Méca', 'code' => 'MEC']);
        $dA->specialites()->attach($specA->id);
        $dB = Discipline::create(['nom' => 'Compta', 'code' => 'CPT']);
        $dB->specialites()->attach($specB->id);
        $dT = Discipline::create(['nom' => 'EPS', 'code' => 'EPS']);
        $maths = Discipline::create(['nom' => 'Maths', 'code' => 'MA']);

        EmploiDuTemps::create([
            'enseignant_id' => $eC->id,
            'classe_id' => $classeA->id,
            'discipline_id' => $maths->id,
            'jour' => 1,
            'heure_debut' => '08:00',
            'heure_fin' => '09:00',
        ]);

        $acc = Accreditation::create(['label' => 'Animateur A']);
        $acc->specialites()->attach($specA->id);
        $user = User::factory()->create(['accreditation_id' => $acc->id]);

        $enseignants = $this->enseignantIdsVus($user);
        $this->assertContains($eA->id, $enseignants); // spécialité de base A
        $this->assertContains($eC->id, $enseignants); // enseigne dans une classe de A
        $this->assertNotContains($eB->id, $enseignants); // spécialité B hors périmètre

        $disciplines = $this->disciplineIdsVues($user);
        $this->assertContains($dA->id, $disciplines);    // liée à A
        $this->assertContains($dT->id, $disciplines);    // transversale
        $this->assertContains($maths->id, $disciplines); // enseignée dans une classe de A
        $this->assertNotContains($dB->id, $disciplines); // liée à B seulement
    }

    public function test_surveillant_general_voit_son_groupe_de_classes(): void
    {
        $specA = Specialite::create(['code' => 'A', 'nom' => 'Spé A']);
        $c1 = Classe::create(['nom' => '1', 'code' => 'C1', 'specialite_id' => $specA->id]);
        $c2 = Classe::create(['nom' => '2', 'code' => 'C2', 'specialite_id' => $specA->id]);

        $sg = Accreditation::create(['label' => 'Surveillant général']);
        $sg->classes()->attach($c1->id);
        $user = User::factory()->create(['accreditation_id' => $sg->id]);

        $this->assertSame([$c1->id], PerimetreEncadrement::classeIds($user));
        $this->assertNotContains($c2->id, PerimetreEncadrement::classeIds($user));
    }

    public function test_groupe_etoile_herite_ne_prime_pas_sur_la_portee_structuree(): void
    {
        // Cas réel « Censeur STT » : une accréditation d'avant la refonte garde
        // `groupe = '*'` en base, mais on lui a confié une spécialité. La portée
        // structurée doit primer — sans quoi `estAccesTotal()` renvoie `true` et
        // le censeur voit tout l'établissement.
        $specA = Specialite::create(['code' => 'A', 'nom' => 'Spé A']);
        $specB = Specialite::create(['code' => 'B', 'nom' => 'Spé B']);
        $classeA = Classe::create(['nom' => '1A', 'code' => '1A', 'specialite_id' => $specA->id]);
        $classeB = Classe::create(['nom' => '1B', 'code' => '1B', 'specialite_id' => $specB->id]);

        $acc = Accreditation::create(['label' => 'Censeur STT', 'groupe' => '*']);
        $acc->specialites()->attach($specA->id);
        $user = User::factory()->create(['accreditation_id' => $acc->id]);

        $this->assertFalse($acc->estAccesTotal());
        $this->assertTrue(PerimetreEncadrement::aPorteeStructuree($acc));
        $this->assertSame([$classeA->id], PerimetreEncadrement::classeIds($user));
        $this->assertNotContains($classeB->id, PerimetreEncadrement::classeIds($user));
    }

    public function test_acces_total_voit_tout(): void
    {
        $dir = Accreditation::create(['label' => 'Direction', 'acces_total' => true]);
        $user = User::factory()->create(['accreditation_id' => $dir->id]);

        $this->assertNull(PerimetreEncadrement::classeIds($user));
        $this->assertNull(PerimetreEncadrement::enseignantIds($user));
        $this->assertFalse(PerimetreEncadrement::aPorteeStructuree($dir));
    }

    public function test_perimetre_classe_restreint_classes_et_absences(): void
    {
        $spec = Specialite::create(['code' => 'A', 'nom' => 'Spé A']);
        $c1 = Classe::create(['nom' => '1', 'code' => 'C1', 'specialite_id' => $spec->id]);
        $c2 = Classe::create(['nom' => '2', 'code' => 'C2', 'specialite_id' => $spec->id]);

        $acc = Accreditation::create(['label' => 'Surveillant général']);
        $acc->classes()->attach($c1->id);
        $user = User::factory()->create(['accreditation_id' => $acc->id]);
        $this->withToken($user->createToken('backoffice')->plainTextToken);

        // La liste des classes ne montre que celles du périmètre.
        $codes = collect($this->getJson('/api/classes')->assertOk()->json('data'))
            ->pluck('code')->all();
        $this->assertContains('C1', $codes);
        $this->assertNotContains('C2', $codes);

        // Les absences : sa classe OK, une autre refusée (403).
        $this->getJson("/api/absences-eleves?classe_id={$c1->id}&trimestre=1")->assertOk();
        $this->getJson("/api/absences-eleves?classe_id={$c2->id}&trimestre=1")->assertForbidden();
    }

    /**
     * L'emploi du temps (vue « Par classe ») laissait fuiter des classes hors
     * périmètre : un enseignant qui touche une classe du périmètre devenait
     * « accessible », et toutes ses séances — y compris dans d'autres classes,
     * sur une matière transversale visible par tous — remontaient alors.
     */
    public function test_emplois_du_temps_restreints_au_perimetre_classe(): void
    {
        $specA = Specialite::create(['code' => 'A', 'nom' => 'Spé A']);
        $specB = Specialite::create(['code' => 'B', 'nom' => 'Spé B']);
        $classeA = Classe::create(['nom' => '1A', 'code' => 'C_A', 'specialite_id' => $specA->id]);
        $classeB = Classe::create(['nom' => '1B', 'code' => 'C_B', 'specialite_id' => $specB->id]);

        // Un enseignant qui donne de l'EPS (matière transversale) dans les deux
        // classes : c'est le vecteur exact de la fuite.
        $eps = Discipline::create(['nom' => 'EPS', 'code' => 'EPS']);
        $prof = Enseignant::factory()->create();

        foreach ([$classeA, $classeB] as $i => $classe) {
            EmploiDuTemps::create([
                'enseignant_id' => $prof->id,
                'classe_id' => $classe->id,
                'discipline_id' => $eps->id,
                'jour' => 1,
                'heure_debut' => sprintf('%02d:00', 8 + $i),
                'heure_fin' => sprintf('%02d:00', 9 + $i),
            ]);
        }

        $acc = Accreditation::create(['label' => 'Censeur A']);
        $acc->specialites()->attach($specA->id);
        $user = User::factory()->create(['accreditation_id' => $acc->id]);
        $this->withToken($user->createToken('backoffice')->plainTextToken);

        $classesVues = collect($this->getJson('/api/emplois?per_page=500')->assertOk()->json('data'))
            ->pluck('classe_id')->unique()->all();

        $this->assertContains($classeA->id, $classesVues);
        $this->assertNotContains($classeB->id, $classesVues);
    }

    public function test_fiche_progression_restreinte_au_perimetre_classe(): void
    {
        $annee = \App\Services\AnneeScolaire::courante();
        $specA = Specialite::create(['code' => 'A', 'nom' => 'Spé A']);
        $specB = Specialite::create(['code' => 'B', 'nom' => 'Spé B']);
        $classeA = Classe::create(['nom' => '1A', 'code' => 'C_A', 'specialite_id' => $specA->id]);
        $classeB = Classe::create(['nom' => '1B', 'code' => 'C_B', 'specialite_id' => $specB->id]);
        $maths = Discipline::create(['nom' => 'Maths', 'code' => 'MA']);

        foreach ([$classeA, $classeB] as $classe) {
            \App\Models\Programme::create([
                'discipline_id' => $maths->id,
                'classe_id' => $classe->id,
                'annee_scolaire' => $annee,
                'nb_seances_prevues' => 10,
            ]);
        }

        $acc = Accreditation::create(['label' => 'Censeur A']);
        $acc->specialites()->attach($specA->id);
        $user = User::factory()->create(['accreditation_id' => $acc->id]);
        $this->withToken($user->createToken('backoffice')->plainTextToken);

        $classesVues = collect($this->getJson('/api/fiche-progression')->assertOk()->json())
            ->pluck('classe_id')->unique()->all();
        $this->assertEqualsCanonicalizing([$classeA->id], $classesVues);

        // Le détail d'une classe hors périmètre est refusé.
        $this->getJson("/api/fiche-progression/lecons?classe_id={$classeB->id}&discipline_id={$maths->id}")
            ->assertForbidden();
    }

    public function test_editeur_accreditation_rattache_specialites_et_classes(): void
    {
        $spec = Specialite::create(['code' => 'A', 'nom' => 'Spé A']);
        $classe = Classe::create(['nom' => '1', 'code' => 'C1', 'specialite_id' => $spec->id]);

        $admin = User::factory()->create([
            'accreditation_id' => Accreditation::create(['label' => 'Direction', 'acces_total' => true])->id,
        ]);
        $this->withToken($admin->createToken('backoffice')->plainTextToken);

        $this->postJson('/api/accreditations', [
            'label' => 'Animateur A',
            'specialites' => [$spec->id],
            'classes' => [$classe->id],
        ])
            ->assertCreated()
            ->assertJsonPath('specialites.0.id', $spec->id)
            ->assertJsonPath('classes.0.id', $classe->id);

        $this->assertDatabaseHas('accreditation_specialite', ['specialite_id' => $spec->id]);
        $this->assertDatabaseHas('accreditation_classe', ['classe_id' => $classe->id]);
    }
}
