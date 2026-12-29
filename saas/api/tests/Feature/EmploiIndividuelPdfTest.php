<?php

namespace Tests\Feature;

use App\Models\Accreditation;
use App\Models\Classe;
use App\Models\Discipline;
use App\Models\EmploiDuTemps;
use App\Models\Enseignant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Export PDF de l'emploi du temps individuel d'un enseignant.
 */
class EmploiIndividuelPdfTest extends TestCase
{
    use RefreshDatabase;

    private function accesTotal(): void
    {
        $accreditation = Accreditation::create(['label' => 'Direction', 'groupe' => '*']);
        $user = User::factory()->create(['accreditation_id' => $accreditation->id]);
        $this->withToken($user->createToken('backoffice')->plainTextToken);
    }

    private function cours(Enseignant $enseignant, int $jour, string $debut, string $fin): void
    {
        EmploiDuTemps::create([
            'enseignant_id' => $enseignant->id,
            'classe_id' => Classe::create(['nom' => 'Classe', 'code' => 'C'.$jour.$debut, 'niveau' => 'Seconde'])->id,
            'discipline_id' => Discipline::create(['nom' => 'Maths', 'code' => 'MA'.$jour.$debut])->id,
            'jour' => $jour,
            'heure_debut' => $debut,
            'heure_fin' => $fin,
        ]);
    }

    public function test_exporte_lemploi_du_temps_en_pdf(): void
    {
        $this->accesTotal();
        $enseignant = Enseignant::factory()->create(['nom' => 'KAMGA', 'section' => 'Industrielle']);
        $this->cours($enseignant, 1, '08:00', '10:00');
        $this->cours($enseignant, 3, '10:00', '12:00');

        $reponse = $this->get("/api/emplois/enseignant/{$enseignant->id}/pdf");

        $reponse->assertOk();
        $this->assertStringContainsString('application/pdf', $reponse->headers->get('content-type'));
    }

    public function test_le_pdf_individuel_porte_le_matricule_de_lenseignant(): void
    {
        $this->accesTotal();
        $enseignant = Enseignant::factory()->create(['nom' => 'KAMGA', 'matricule' => 'MAT-042', 'section' => 'Industrielle']);
        $this->cours($enseignant, 1, '08:00', '10:00');

        $reponse = $this->get("/api/emplois/enseignant/{$enseignant->id}/pdf")->assertOk();

        // Le PDF compressé n'est pas fouillé en texte : on vérifie que le
        // matricule nourrit au moins le nom du fichier téléchargé.
        $this->assertStringContainsString('emploi-du-temps-MAT-042', $reponse->headers->get('content-disposition'));
    }

    public function test_un_enseignant_sans_cours_donne_un_pdf_vide_mais_valide(): void
    {
        $this->accesTotal();
        $enseignant = Enseignant::factory()->create(['section' => 'Industrielle']);

        $this->get("/api/emplois/enseignant/{$enseignant->id}/pdf")->assertOk();
    }

    public function test_exporte_lemploi_du_temps_dune_classe_en_pdf(): void
    {
        $this->accesTotal();
        $enseignant = Enseignant::factory()->create(['nom' => 'KAMGA', 'section' => 'Industrielle']);
        $classe = Classe::create(['nom' => '2nde F4', 'code' => '2F4', 'niveau' => 'Seconde']);
        EmploiDuTemps::create([
            'enseignant_id' => $enseignant->id, 'classe_id' => $classe->id,
            'discipline_id' => Discipline::create(['nom' => 'Maths', 'code' => 'MA'])->id,
            'jour' => 1, 'heure_debut' => '08:00', 'heure_fin' => '10:00',
        ]);

        $reponse = $this->get("/api/emplois/classe/{$classe->id}/pdf");

        $reponse->assertOk();
        $this->assertStringContainsString('application/pdf', $reponse->headers->get('content-type'));
    }

    public function test_des_cours_en_parallele_figurent_tous_dans_la_case(): void
    {
        $this->accesTotal();
        $classe = Classe::create(['nom' => '2nde A4', 'code' => '2A4', 'niveau' => 'Seconde']);
        foreach (['Allemand', 'Chinois'] as $langue) {
            EmploiDuTemps::create([
                'enseignant_id' => Enseignant::factory()->create()->id, 'classe_id' => $classe->id,
                'discipline_id' => Discipline::create(['nom' => $langue, 'code' => $langue])->id,
                'jour' => 3, 'heure_debut' => '08:00', 'heure_fin' => '09:40',
            ]);
        }

        $grille = null;
        \Illuminate\Support\Facades\View::composer('pdf.emploi-du-temps', function ($vue) use (&$grille) {
            $grille ??= $vue->getData()['grille'];
        });
        $this->get("/api/emplois/classe/{$classe->id}/pdf")->assertOk();

        $this->assertSame(['Allemand', 'Chinois'], array_column(array_values($grille[3])[0], 'ligne1'));
    }

    public function test_un_censeur_nexporte_pas_hors_de_son_perimetre(): void
    {
        $accreditation = Accreditation::create(['label' => 'Censeur Industrielle', 'groupe' => 'Industrielle']);
        $user = User::factory()->create(['accreditation_id' => $accreditation->id]);
        $this->withToken($user->createToken('backoffice')->plainTextToken);

        $autreSection = Enseignant::factory()->create(['section' => 'Générale']);

        $this->get("/api/emplois/enseignant/{$autreSection->id}/pdf")->assertForbidden();
    }
}
