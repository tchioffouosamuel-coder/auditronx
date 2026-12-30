<?php

namespace Tests\Feature;

use App\Http\Controllers\Traits\AccessiblesDisciplines;
use App\Models\Accreditation;
use App\Models\Classe;
use App\Models\Departement;
use App\Models\Discipline;
use App\Models\Section;
use App\Models\Specialite;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Départements : groupes de matières transversales, parallèles aux spécialités.
 * Périmètre d'accréditation, visibilité des disciplines, et conversion d'entité.
 */
class DepartementTest extends TestCase
{
    use RefreshDatabase;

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

    private function admin(): User
    {
        $admin = User::factory()->create([
            'accreditation_id' => Accreditation::create(['label' => 'Direction', 'acces_total' => true])->id,
        ]);
        $this->withToken($admin->createToken('backoffice')->plainTextToken);

        return $admin;
    }

    public function test_le_perimetre_departement_voit_ses_matieres_mais_pas_les_autres(): void
    {
        $specB = Specialite::create(['code' => 'B', 'nom' => 'Spé B']);
        $dept = Departement::create(['code' => 'GEN', 'nom' => 'Enseignement général']);

        $dDept = Discipline::create(['nom' => 'Français', 'code' => 'FR']);
        $dDept->departements()->attach($dept->id);
        $dAutre = Discipline::create(['nom' => 'Compta', 'code' => 'CPT']);
        $dAutre->specialites()->attach($specB->id);
        $dTrans = Discipline::create(['nom' => 'EPS', 'code' => 'EPS']); // ni spé ni dépt

        // Accréditation responsable du département « Enseignement général ».
        $acc = Accreditation::create(['label' => 'Animateur Général']);
        $acc->departements()->attach($dept->id);
        $user = User::factory()->create(['accreditation_id' => $acc->id]);

        $vues = $this->disciplineIdsVues($user);
        $this->assertContains($dDept->id, $vues);   // sa matière de département
        $this->assertContains($dTrans->id, $vues);  // vraiment transversale (ni spé ni dépt)
        $this->assertNotContains($dAutre->id, $vues); // relève d'une spécialité non suivie
    }

    public function test_une_matiere_de_departement_nest_plus_transversale_pour_les_autres(): void
    {
        $specB = Specialite::create(['code' => 'B', 'nom' => 'Spé B']);
        $dept = Departement::create(['code' => 'GEN', 'nom' => 'Enseignement général']);
        $dDept = Discipline::create(['nom' => 'Français', 'code' => 'FR']);
        $dDept->departements()->attach($dept->id);

        // Accréditation d'une spécialité B (ne gère pas le département).
        $acc = Accreditation::create(['label' => 'Censeur B']);
        $acc->specialites()->attach($specB->id);
        $user = User::factory()->create(['accreditation_id' => $acc->id]);

        $this->assertNotContains($dDept->id, $this->disciplineIdsVues($user));
    }

    public function test_crud_departement_et_rattachement_matieres(): void
    {
        $this->admin();
        $section = Section::create(['systeme_id' => $this->systemeId(), 'code' => 'TECH', 'nom' => 'Technique']);

        $id = $this->postJson('/api/departements', ['code' => 'GEN', 'nom' => 'Général', 'section_id' => $section->id])
            ->assertCreated()->json('id');

        $discipline = Discipline::create(['nom' => 'Maths', 'code' => 'MA']);
        $this->putJson("/api/disciplines/{$discipline->id}", ['departements' => [$id]])->assertOk();

        $this->assertDatabaseHas('departement_discipline', ['departement_id' => $id, 'discipline_id' => $discipline->id]);
    }

    public function test_transformer_une_specialite_sans_classe_en_departement(): void
    {
        $this->admin();
        $spec = Specialite::create(['code' => 'GEN', 'nom' => 'Enseignement général']);
        $discipline = Discipline::create(['nom' => 'Français', 'code' => 'FR']);
        $discipline->specialites()->attach($spec->id);

        $deptId = $this->postJson("/api/specialites/{$spec->id}/transformer-en-departement")
            ->assertCreated()->json('id');

        $this->assertDatabaseMissing('specialites', ['id' => $spec->id]);
        $this->assertDatabaseHas('departements', ['id' => $deptId, 'code' => 'GEN']);
        $this->assertDatabaseHas('departement_discipline', ['departement_id' => $deptId, 'discipline_id' => $discipline->id]);
    }

    public function test_transformer_une_specialite_avec_classe_est_refuse(): void
    {
        $this->admin();
        $spec = Specialite::create(['code' => 'STT', 'nom' => 'STT']);
        Classe::create(['nom' => '1A', 'code' => 'C1', 'specialite_id' => $spec->id]);

        $this->postJson("/api/specialites/{$spec->id}/transformer-en-departement")->assertStatus(422);
        $this->assertDatabaseHas('specialites', ['id' => $spec->id]);
    }

    public function test_transformer_un_departement_en_specialite(): void
    {
        $this->admin();
        $dept = Departement::create(['code' => 'GEN', 'nom' => 'Général']);
        $discipline = Discipline::create(['nom' => 'Maths', 'code' => 'MA']);
        $discipline->departements()->attach($dept->id);

        $specId = $this->postJson("/api/departements/{$dept->id}/transformer-en-specialite")
            ->assertCreated()->json('id');

        $this->assertDatabaseMissing('departements', ['id' => $dept->id]);
        $this->assertDatabaseHas('discipline_specialite', ['specialite_id' => $specId, 'discipline_id' => $discipline->id]);
    }

    public function test_laccreditation_porte_un_groupe_de_departements(): void
    {
        $this->admin();
        $dept = Departement::create(['code' => 'GEN', 'nom' => 'Général']);

        $this->postJson('/api/accreditations', ['label' => 'Animateur Général', 'departements' => [$dept->id]])
            ->assertCreated()
            ->assertJsonPath('departements.0.id', $dept->id);

        $this->assertDatabaseHas('accreditation_departement', ['departement_id' => $dept->id]);
    }

    private function systemeId(): int
    {
        return \App\Models\Systeme::query()->value('id')
            ?? \App\Models\Systeme::create(['code' => 'SYS', 'nom' => 'Système', 'abbreviation' => 'SYS'])->id;
    }
}
