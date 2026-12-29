<?php

namespace Tests\Feature;

use App\Exports\ArrayExport;
use App\Models\Accreditation;
use App\Models\Enseignant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Maatwebsite\Excel\Excel as ExcelWriterType;
use Maatwebsite\Excel\Facades\Excel;
use Tests\TestCase;

/** Heures dues, abattement et prise de service sur la fiche du personnel. */
class ServicePersonnelTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $accreditation = Accreditation::create(['label' => 'Direction', 'groupe' => '*']);
        $user = User::factory()->create(['accreditation_id' => $accreditation->id]);
        $this->withToken($user->createToken('backoffice')->plainTextToken);
    }

    private function importer(array $entetes, array $ligne)
    {
        $binaire = Excel::raw(new ArrayExport($entetes, [$ligne]), ExcelWriterType::XLSX);

        return $this->post('/api/spreadsheet/personnel/import', [
            'file' => UploadedFile::fake()->createWithContent('personnel.xlsx', $binaire),
        ])->assertOk();
    }

    public function test_la_fiche_enregistre_et_efface_le_service(): void
    {
        $id = $this->postJson('/api/personnel', [
            'nom' => 'KAMGA', 'matricule' => 'M1',
            'heures_dues' => '22', 'abattement' => '2', 'date_prise_service' => '2021-09-05',
        ])->assertCreated()->json('id');

        $this->getJson("/api/personnel/{$id}")->assertOk()
            ->assertJsonPath('heures_dues', 22)
            ->assertJsonPath('abattement', 2)
            ->assertJsonPath('date_prise_service', '2021-09-05');

        $this->putJson("/api/personnel/{$id}", ['heures_dues' => ''])->assertOk()->assertJsonPath('heures_dues', null);
        $this->putJson("/api/personnel/{$id}", ['date_prise_service' => now()->addYear()->toDateString()])->assertStatus(422);
        $this->putJson("/api/personnel/{$id}", ['heures_dues' => -1])->assertStatus(422);
    }

    public function test_les_heures_dues_se_posent_en_lot(): void
    {
        $a = Enseignant::factory()->create();
        $b = Enseignant::factory()->create();

        $this->postJson('/api/personnel/bulk-update', ['ids' => [$a->id, $b->id], 'champ' => 'heures_dues', 'valeur' => '18'])
            ->assertOk()->assertJsonPath('modifies', 2);

        $this->assertSame(18, $b->fresh()->heures_dues);
    }

    public function test_limport_lit_le_service_sans_effacer_celui_quun_ancien_fichier_ignore(): void
    {
        $entetes = ['nom', 'matricule', 'heures dues', 'abattement', 'date de prise de service'];
        $this->importer($entetes, ['KAMGA', 'M1', 22, 2, '05/09/2021'])->assertJson(['importes' => 1]);
        $fiche = fn () => Enseignant::where('matricule', 'M1')->first();
        $this->assertSame([22, 2, '2021-09-05'], [$fiche()->heures_dues, $fiche()->abattement, $fiche()->date_prise_service->toDateString()]);

        $this->importer(['nom', 'matricule', 'grade'], ['KAMGA', 'M1', 'PLET']);
        $this->assertSame(22, $fiche()->heures_dues);

        // Une vraie date Excel arrive sous forme de numéro de jour.
        $this->importer($entetes, ['KAMGA', 'M1', 22, '', 44444])->assertJson(['importes' => 1]);
        $this->assertSame('2021-09-05', $fiche()->date_prise_service->toDateString());

        $this->importer($entetes, ['KAMGA', 'M1', 'beaucoup', '', ''])->assertJson(['importes' => 0]);
        $this->assertSame(22, $fiche()->heures_dues);
    }
}
