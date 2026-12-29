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
use ZipArchive;

/** Exports du palmarès des élèves (Excel/PDF/Word). */
class PalmaresExportTest extends TestCase
{
    use RefreshDatabase;

    /** Le .docx est un paquet OOXML : on relit son `word/document.xml`. */
    private function documentXml(string $contenu): string
    {
        $chemin = tempnam(sys_get_temp_dir(), 'test').'.docx';
        file_put_contents($chemin, $contenu);

        $zip = new ZipArchive;
        $this->assertTrue($zip->open($chemin) === true, 'Le fichier produit n’est pas une archive .docx lisible.');
        $xml = $zip->getFromName('word/document.xml');
        $zip->close();
        @unlink($chemin);

        $this->assertIsString($xml, 'Le document Word ne contient pas word/document.xml.');

        return $xml;
    }

    public function test_le_palmares_sexporte_en_word(): void
    {
        $annee = AnneeScolaire::courante();
        $classe = Classe::create(['nom' => '1A', 'code' => '1A', 'niveau' => '1ere Année', 'systeme_notation' => 'classique']);
        $maths = Discipline::create(['nom' => 'Maths', 'code' => 'MA']);
        $cd = ClasseDiscipline::create(['classe_id' => $classe->id, 'discipline_id' => $maths->id, 'coefficient' => 2]);

        $eleve = Eleve::create(['matricule_national' => 'E-'.uniqid(), 'nom' => 'OUMAROU', 'prenoms' => 'ROGER', 'sexe' => 'M']);
        $inscription = Inscription::create([
            'eleve_id' => $eleve->id, 'classe_id' => $classe->id,
            'annee_scolaire' => $annee, 'statut' => 'actif', 'actif' => true,
        ]);
        NoteDiscipline::create([
            'inscription_id' => $inscription->id, 'classe_discipline_id' => $cd->id,
            'trimestre' => 1, 'sequence' => 1, 'note' => 15,
        ]);

        $dir = User::factory()->create([
            'accreditation_id' => Accreditation::create(['label' => 'Direction', 'acces_total' => true])->id,
        ]);
        $this->withToken($dir->createToken('backoffice')->plainTextToken);

        $reponse = $this->get('/api/stats/palmares/export?format=docx&trimestre=1')
            ->assertOk()
            ->assertHeader('content-type', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document');

        $xml = $this->documentXml($reponse->streamedContent());

        $this->assertStringContainsString('Palmarès des élèves', $xml);
        $this->assertStringContainsString('OUMAROU ROGER', $xml);
    }

    public function test_le_palmares_sexporte_en_pdf(): void
    {
        $dir = User::factory()->create([
            'accreditation_id' => Accreditation::create(['label' => 'Direction', 'acces_total' => true])->id,
        ]);
        $this->withToken($dir->createToken('backoffice')->plainTextToken);

        $this->get('/api/stats/palmares/export?format=pdf&trimestre=1')
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');
    }

    public function test_un_format_inconnu_est_refuse(): void
    {
        $dir = User::factory()->create([
            'accreditation_id' => Accreditation::create(['label' => 'Direction', 'acces_total' => true])->id,
        ]);
        $this->withToken($dir->createToken('backoffice')->plainTextToken);

        $this->getJson('/api/stats/palmares/export?format=odt&trimestre=1')->assertStatus(422);
    }
}
