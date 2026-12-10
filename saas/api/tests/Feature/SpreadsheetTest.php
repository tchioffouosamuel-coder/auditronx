<?php

namespace Tests\Feature;

use App\Exports\ArrayExport;
use App\Models\Classe;
use App\Models\Discipline;
use App\Models\EmploiDuTemps;
use App\Models\Enseignant;
use App\Models\PeriodeCours;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Testing\TestResponse;
use Maatwebsite\Excel\Excel as ExcelWriterType;
use Maatwebsite\Excel\Facades\Excel;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Tests\TestCase;

class SpreadsheetTest extends TestCase
{
    use RefreshDatabase;

    private function actingAsBackoffice(): User
    {
        $user = User::factory()->create();
        $this->withToken($user->createToken('backoffice')->plainTextToken);

        return $user;
    }

    public function test_telechargement_du_modele_et_export_pour_chaque_entite(): void
    {
        $this->actingAsBackoffice();
        Classe::factory()->create(['nom' => 'Terminale D', 'code' => 'TD1']);
        Discipline::factory()->create(['nom' => 'Maths', 'code' => 'MATH']);
        Enseignant::factory()->create(['nom' => 'Jean Test', 'matricule' => 'MAT-001']);

        foreach (['personnel', 'classes', 'disciplines', 'emplois'] as $entity) {
            $this->get("/api/spreadsheet/{$entity}/template")
                ->assertOk()
                ->assertHeader('content-type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');

            $this->get("/api/spreadsheet/{$entity}/export")
                ->assertOk()
                ->assertHeader('content-type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        }
    }

    public function test_fichier_personnel_affiche_le_numero_de_telephone_et_accepte_les_anciens_entetes(): void
    {
        $this->actingAsBackoffice();

        $template = $this->readWorkbook($this->downloadedFileContents(
            $this->get('/api/spreadsheet/personnel/template')->assertOk()
        ));
        $this->assertSame('Numéro de téléphone', $template->getActiveSheet()->getCell('G1')->getValue());

        foreach ([
            ['nom', 'matricule', 'Numéro de téléphone'],
            ['nom', 'matricule', 'tel'],
        ] as $index => $headings) {
            $binary = Excel::raw(
                new ArrayExport($headings, [[
                    'Personnel ' . $index,
                    'MAT-PHONE-' . $index,
                    '60000000' . $index,
                ]]),
                ExcelWriterType::XLSX,
            );

            $this->post('/api/spreadsheet/personnel/import', [
                'file' => UploadedFile::fake()->createWithContent('personnel.xlsx', $binary),
            ])->assertOk()->assertJson(['importes' => 1, 'erreurs' => []]);
        }

        $this->assertDatabaseHas('enseignants', ['matricule' => 'MAT-PHONE-0', 'tel' => '600000000']);
        $this->assertDatabaseHas('enseignants', ['matricule' => 'MAT-PHONE-1', 'tel' => '600000001']);
    }

    public function test_import_xlsx_cree_et_met_a_jour_les_classes(): void
    {
        $this->actingAsBackoffice();

        $binary = Excel::raw(
            new ArrayExport(['nom', 'code', 'niveau', 'option', 'specialite', 'effectif'], [
                ['Terminale C', 'TC1', 'Terminale', 'Bâtiment', 'Sciences', 40],
                ['Première D', 'PD1', 'Première', '', 'Sciences', 35],
            ]),
            ExcelWriterType::XLSX
        );

        $file = UploadedFile::fake()->createWithContent('classes.xlsx', $binary);

        $response = $this->post('/api/spreadsheet/classes/import', ['file' => $file])->assertOk();

        $response->assertJson(['importes' => 2, 'erreurs' => []]);
        $this->assertDatabaseHas('classes', ['code' => 'TC1', 'effectif' => 40, 'option' => 'Bâtiment']);
        $this->assertDatabaseHas('classes', ['code' => 'PD1', 'option' => null]);

        // Rejouer le même import ne duplique pas (upsert par code) et met à jour l'effectif.
        $binary2 = Excel::raw(
            new ArrayExport(['nom', 'code', 'niveau', 'specialite', 'effectif'], [
                ['Terminale C', 'TC1', 'Terminale', 'Sciences', 42],
            ]),
            ExcelWriterType::XLSX
        );
        $this->post('/api/spreadsheet/classes/import', [
            'file' => UploadedFile::fake()->createWithContent('classes2.xlsx', $binary2),
        ])->assertOk()->assertJson(['importes' => 1]);

        $this->assertSame(1, Classe::where('code', 'TC1')->count());
        $this->assertDatabaseHas('classes', ['code' => 'TC1', 'effectif' => 42]);
    }

    public function test_le_modele_classes_porte_la_colonne_option(): void
    {
        $this->actingAsBackoffice();

        $feuille = $this->readWorkbook($this->downloadedFileContents(
            $this->get('/api/spreadsheet/classes/template')->assertOk()
        ))->getActiveSheet();

        $this->assertSame('niveau', $feuille->getCell('C1')->getValue());
        $this->assertSame('option', $feuille->getCell('D1')->getValue());
    }

    public function test_import_xlsx_rapporte_les_lignes_invalides(): void
    {
        $this->actingAsBackoffice();

        $binary = Excel::raw(
            new ArrayExport(['nom', 'code', 'niveau', 'specialite', 'effectif'], [
                ['Classe sans code', '', null, null, null],
                ['Seconde A', 'SA1', null, null, 30],
            ]),
            ExcelWriterType::XLSX
        );

        $response = $this->post('/api/spreadsheet/classes/import', [
            'file' => UploadedFile::fake()->createWithContent('classes.xlsx', $binary),
        ])->assertOk();

        $response->assertJsonPath('importes', 1);
        $response->assertJsonPath('erreurs.0.erreur', 'nom et code requis');
    }

    public function test_emplois_exporte_et_importe_un_onglet_par_classe_avec_listes_predefinies(): void
    {
        $this->actingAsBackoffice();

        $classeA = Classe::factory()->create(['nom' => 'Terminale A', 'code' => 'TA1']);
        $classeB = Classe::factory()->create(['nom' => 'Terminale B', 'code' => 'TB1']);
        $enseignant = Enseignant::factory()->create(['nom' => 'Ada Lovelace', 'matricule' => 'MAT-001']);
        $discipline = Discipline::factory()->create(['code' => 'MATH']);

        foreach ([$classeA, $classeB] as $index => $classe) {
            EmploiDuTemps::create([
                'enseignant_id' => $enseignant->id,
                'classe_id' => $classe->id,
                'discipline_id' => $discipline->id,
                'jour' => $index + 1,
                'heure_debut' => '07:30',
                'heure_fin' => '08:10',
            ]);
        }

        $template = $this->get('/api/spreadsheet/emplois/template')->assertOk();
        $templateWorkbook = $this->readWorkbook($this->downloadedFileContents($template));
        $this->assertSame(['TA1', 'TB1', '_listes'], $templateWorkbook->getSheetNames());
        $this->assertSame('=NomsEnseignants', $templateWorkbook->getSheet(0)->getCell('A2')->getDataValidation()->getFormula1());
        $this->assertSame('Ada Lovelace', $templateWorkbook->getSheetByName('_listes')->getCell('A2')->getValue());
        $this->assertSame('=CodesDisciplines', $templateWorkbook->getSheet(0)->getCell('C2')->getDataValidation()->getFormula1());
        $this->assertSame('=Jours', $templateWorkbook->getSheet(0)->getCell('D2')->getDataValidation()->getFormula1());
        $this->assertSame('=HeuresDebut', $templateWorkbook->getSheet(0)->getCell('E2')->getDataValidation()->getFormula1());
        $this->assertSame('=HeuresFin', $templateWorkbook->getSheet(0)->getCell('F2')->getDataValidation()->getFormula1());
        $this->assertSame('=TypesCours', $templateWorkbook->getSheet(0)->getCell('H2')->getDataValidation()->getFormula1());

        // Le jour se choisit en clair, et les heures proposées sont celles des
        // périodes de l'établissement — pas la grille figée du modèle.
        $this->assertSame('Lundi', $templateWorkbook->getSheetByName('_listes')->getCell('F2')->getValue());
        $this->assertSame('Dimanche', $templateWorkbook->getSheetByName('_listes')->getCell('F8')->getValue());
        $this->assertSame('07:30', $templateWorkbook->getSheetByName('_listes')->getCell('C2')->getValue());
        $this->assertSame('08:10', $templateWorkbook->getSheetByName('_listes')->getCell('D2')->getValue());
        $this->assertFalse($templateWorkbook->getSheet(0)->getCell('A2')->getDataValidation()->getShowInputMessage());
        $this->assertTrue($templateWorkbook->getSheet(0)->getCell('A2')->getDataValidation()->getShowDropDown());
        $this->assertSame('Théorique', $templateWorkbook->getSheetByName('_listes')->getCell('E2')->getValue());
        $this->assertSame('Pratique', $templateWorkbook->getSheetByName('_listes')->getCell('E3')->getValue());
        $this->assertSame('veryHidden', $templateWorkbook->getSheetByName('_listes')->getSheetState());

        $export = $this->get('/api/spreadsheet/emplois/export')->assertOk();
        $exportBinary = $this->downloadedFileContents($export);
        $exportWorkbook = $this->readWorkbook($exportBinary);
        $this->assertSame(['TA1', 'TB1', '_listes'], $exportWorkbook->getSheetNames());
        $this->assertSame('Ada Lovelace', $exportWorkbook->getSheet(0)->getCell('A2')->getValue());
        $this->assertSame('Lundi', $exportWorkbook->getSheet(0)->getCell('D2')->getValue());
        $this->assertSame('list', $exportWorkbook->getSheet(0)->getCell('A2')->getDataValidation()->getType());

        $response = $this->post('/api/spreadsheet/emplois/import', [
            'file' => UploadedFile::fake()->createWithContent('emplois.xlsx', $exportBinary),
        ])->assertOk();

        $response->assertJson(['importes' => 2, 'erreurs' => []]);
        $this->assertSame(2, EmploiDuTemps::count());
    }

    public function test_import_emplois_refuse_un_nom_enseignant_ambigu(): void
    {
        $this->actingAsBackoffice();
        Enseignant::factory()->create(['nom' => 'Ada Lovelace', 'matricule' => 'MAT-001']);
        Enseignant::factory()->create(['nom' => 'Ada Lovelace', 'matricule' => 'MAT-002']);
        Classe::factory()->create(['code' => 'TA1']);
        Discipline::factory()->create(['code' => 'MATH']);
        $binary = Excel::raw(
            new ArrayExport(
                ['nom_enseignant', 'code_classe', 'code_discipline', 'jour', 'heure_debut', 'heure_fin', 'salle', 'type_cours'],
                [['ADA   LOVELACE', 'TA1', 'MATH', 1, '07:30', '08:10', null, null]],
            ),
            ExcelWriterType::XLSX,
        );

        $response = $this->post('/api/spreadsheet/emplois/import', [
            'file' => UploadedFile::fake()->createWithContent('emplois.xlsx', $binary),
        ])->assertOk();

        $response->assertJsonPath('importes', 0);
        $response->assertJsonPath('erreurs.0.erreur', 'nom_enseignant « ADA   LOVELACE » ambigu : plusieurs enseignants portent ce nom (matricules : MAT-001, MAT-002) — renommez-les ou utilisez la colonne matricule_enseignant');
        $response->assertJsonPath('erreurs.0.valeurs.code_classe', 'TA1');
        $this->assertSame(0, EmploiDuTemps::count());
    }

    public function test_import_emplois_refuse_les_matieres_et_horaires_hors_liste(): void
    {
        $this->actingAsBackoffice();
        Classe::factory()->create(['code' => 'TA1']);
        Enseignant::factory()->create(['matricule' => 'MAT-001']);
        Discipline::factory()->create(['code' => 'MATH']);
        $binary = Excel::raw(
            new ArrayExport(
                ['matricule_enseignant', 'code_classe', 'code_discipline', 'jour', 'heure_debut', 'heure_fin', 'salle', 'type_cours'],
                [
                    ['MAT-001', 'TA1', 'MATH', 1, '08:00', '08:50', null, null],
                    ['MAT-001', 'TA1', 'UNKNOWN', 2, '08:10', '08:50', null, null],
                ],
            ),
            ExcelWriterType::XLSX,
        );

        $response = $this->post('/api/spreadsheet/emplois/import', [
            'file' => UploadedFile::fake()->createWithContent('emplois.xlsx', $binary),
        ])->assertOk();

        $response->assertJsonPath('importes', 0);
        $response->assertJsonPath('erreurs.0.erreur', "heure_debut doit être le début d'une période de l'établissement (valeur reçue : « 08:00 »)");
        $response->assertJsonPath('erreurs.1.erreur', 'discipline « UNKNOWN » introuvable');
        $response->assertJsonPath('erreurs.1.feuille_nom', 'Worksheet');
        $this->assertSame(0, EmploiDuTemps::count());
    }

    public function test_import_emplois_accepte_les_jours_en_clair(): void
    {
        $this->actingAsBackoffice();
        Classe::factory()->create(['code' => 'TA1']);
        Enseignant::factory()->create(['matricule' => 'MAT-001']);
        Discipline::factory()->create(['code' => 'MATH']);

        // Casse, abréviation pointée et ancien numéro : les trois écritures
        // qu'un classeur déjà rempli peut porter.
        $binary = Excel::raw(
            new ArrayExport(
                ['matricule_enseignant', 'code_classe', 'code_discipline', 'jour', 'heure_debut', 'heure_fin', 'salle', 'type_cours'],
                [
                    ['MAT-001', 'TA1', 'MATH', 'Lundi', '07:30', '08:10', null, null],
                    ['MAT-001', 'TA1', 'MATH', 'MARDI', '07:30', '08:10', null, null],
                    ['MAT-001', 'TA1', 'MATH', 'mer.', '07:30', '08:10', null, null],
                    ['MAT-001', 'TA1', 'MATH', 7, '07:30', '08:10', null, null],
                ],
            ),
            ExcelWriterType::XLSX,
        );

        $this->post('/api/spreadsheet/emplois/import', [
            'file' => UploadedFile::fake()->createWithContent('emplois.xlsx', $binary),
        ])->assertOk()->assertJson(['importes' => 4, 'erreurs' => []]);

        $this->assertSame([1, 2, 3, 7], EmploiDuTemps::orderBy('jour')->pluck('jour')->all());
    }

    public function test_import_emplois_refuse_un_jour_qui_ne_designe_aucun_jour_de_la_semaine(): void
    {
        $this->actingAsBackoffice();
        Classe::factory()->create(['code' => 'TA1']);
        Enseignant::factory()->create(['matricule' => 'MAT-001']);
        Discipline::factory()->create(['code' => 'MATH']);

        $binary = Excel::raw(
            new ArrayExport(
                ['matricule_enseignant', 'code_classe', 'code_discipline', 'jour', 'heure_debut', 'heure_fin', 'salle', 'type_cours'],
                [
                    ['MAT-001', 'TA1', 'MATH', 'Lunddi', '07:30', '08:10', null, null],
                    ['MAT-001', 'TA1', 'MATH', 8, '07:30', '08:10', null, null],
                ],
            ),
            ExcelWriterType::XLSX,
        );

        $response = $this->post('/api/spreadsheet/emplois/import', [
            'file' => UploadedFile::fake()->createWithContent('emplois.xlsx', $binary),
        ])->assertOk();

        $response->assertJsonPath('importes', 0);
        $response->assertJsonPath(
            'erreurs.0.erreur',
            'jour doit être un jour de la semaine (Lundi, Mardi, Mercredi, Jeudi, Vendredi, Samedi, Dimanche) (valeur reçue : « Lunddi »)',
        );
        $response->assertJsonPath(
            'erreurs.1.erreur',
            'jour doit être un jour de la semaine (Lundi, Mardi, Mercredi, Jeudi, Vendredi, Samedi, Dimanche) (valeur reçue : « 8 »)',
        );
        $this->assertSame(0, EmploiDuTemps::count());
    }

    public function test_import_emplois_suit_les_periodes_de_l_etablissement(): void
    {
        $this->actingAsBackoffice();
        Classe::factory()->create(['code' => 'TA1']);
        Enseignant::factory()->create(['matricule' => 'MAT-001']);
        Discipline::factory()->create(['code' => 'MATH']);

        // L'établissement redécoupe sa journée : l'horaire qu'il vient de
        // définir doit être accepté, et l'ancienne grille du code refusée.
        PeriodeCours::query()->delete();
        PeriodeCours::create(['ordre' => 1, 'libelle' => 'P1', 'heure_debut' => '06:00', 'heure_fin' => '06:55']);

        $binary = Excel::raw(
            new ArrayExport(
                ['matricule_enseignant', 'code_classe', 'code_discipline', 'jour', 'heure_debut', 'heure_fin', 'salle', 'type_cours'],
                [
                    ['MAT-001', 'TA1', 'MATH', 'Lundi', '06h00', '06h55', null, null],
                    ['MAT-001', 'TA1', 'MATH', 'Mardi', '07:30', '08:10', null, null],
                ],
            ),
            ExcelWriterType::XLSX,
        );

        $response = $this->post('/api/spreadsheet/emplois/import', [
            'file' => UploadedFile::fake()->createWithContent('emplois.xlsx', $binary),
        ])->assertOk();

        $response->assertJsonPath('importes', 1);
        $response->assertJsonPath(
            'erreurs.0.erreur',
            "heure_debut doit être le début d'une période de l'établissement (valeur reçue : « 07:30 »)",
        );
        $this->assertDatabaseHas('emploi_du_temps', ['jour' => 1, 'heure_debut' => '06:00', 'heure_fin' => '06:55']);

        // Le modèle ne propose plus que la nouvelle période.
        $template = $this->readWorkbook($this->downloadedFileContents(
            $this->get('/api/spreadsheet/emplois/template')->assertOk()
        ));
        $this->assertSame('06:00', $template->getSheetByName('_listes')->getCell('C2')->getValue());
        $this->assertNull($template->getSheetByName('_listes')->getCell('C3')->getValue());
    }

    private function readWorkbook(string $binary): Spreadsheet
    {
        $path = tempnam(sys_get_temp_dir(), 'emplois-');
        file_put_contents($path, $binary);

        try {
            return IOFactory::load($path);
        } finally {
            unlink($path);
        }
    }

    private function downloadedFileContents(TestResponse $response): string
    {
        /** @var BinaryFileResponse $fileResponse */
        $fileResponse = $response->baseResponse;

        return file_get_contents($fileResponse->getFile()->getPathname());
    }
}
