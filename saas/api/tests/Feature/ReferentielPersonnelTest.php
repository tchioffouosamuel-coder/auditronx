<?php

namespace Tests\Feature;

use App\Exports\ArrayExport;
use App\Models\Accreditation;
use App\Models\Enseignant;
use App\Models\Fonction;
use App\Models\Section;
use App\Models\Systeme;
use App\Models\User;
use App\Services\HoraireAttendu;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Maatwebsite\Excel\Excel as ExcelWriterType;
use Maatwebsite\Excel\Facades\Excel;
use Tests\TestCase;

/** Le personnel relié aux modèles Section et Fonction. */
class ReferentielPersonnelTest extends TestCase
{
    use RefreshDatabase;

    private Section $industrielle;

    private Section $stt;

    protected function setUp(): void
    {
        parent::setUp();
        $anglais = Systeme::updateOrCreate(['code' => 'ESTP-ANGL'], ['abbreviation' => 'ETA', 'nom' => 'Technique anglophone', 'actif' => false]);
        $francais = Systeme::updateOrCreate(['code' => 'ESTP-FRANC'], ['abbreviation' => 'ETF', 'nom' => 'Technique francophone', 'actif' => true]);
        Section::create(['systeme_id' => $anglais->id, 'code' => 'IND', 'nom' => 'Industrial Sector', 'actif' => true]);
        $this->industrielle = Section::create(['systeme_id' => $francais->id, 'code' => 'IND', 'nom' => 'Section Industrielle', 'actif' => true]);
        $this->stt = Section::create(['systeme_id' => $francais->id, 'code' => 'COM', 'nom' => 'Section STT', 'actif' => true]);
    }

    private function connecter(array $accreditation = ['label' => 'Direction', 'groupe' => '*']): void
    {
        $user = User::factory()->create(['accreditation_id' => Accreditation::create($accreditation)->id]);
        $this->withToken($user->createToken('backoffice')->plainTextToken);
    }

    public function test_les_variantes_de_texte_se_rattachent_a_la_meme_section(): void
    {
        foreach (['Industrielle', 'industrelle', 'INDUSTRIELLE', 'ind'] as $texte) {
            $e = Enseignant::factory()->create(['section' => $texte]);
            $this->assertSame($this->industrielle->id, $e->section_id, $texte);
            $this->assertSame('Section Industrielle', $e->section);
        }
        $this->assertSame($this->stt->id, Enseignant::factory()->create(['section' => 'STT'])->section_id);
        $this->assertNull(Section::find(Enseignant::factory()->create(['section' => 'administration'])->section_id)->systeme_id);

        $inconnue = Enseignant::factory()->create(['section' => 'SOS']);
        $this->assertNull($inconnue->section_id);
        $this->assertSame('SOS', $inconnue->section);
    }

    public function test_la_fiche_se_relie_par_identifiant_et_refuse_une_section_inconnue(): void
    {
        $this->connecter();
        $censeur = Fonction::firstWhere('nom', 'Censeur');
        $id = $this->postJson('/api/personnel', [
            'nom' => 'KAMGA', 'matricule' => 'M1', 'section_id' => (string) $this->stt->id, 'fonction_id' => $censeur->id,
        ])->assertCreated()->assertJsonPath('section', 'Section STT')->assertJsonPath('fonction', 'Censeur')->json('id');

        // Le formulaire renvoie la ligne entière : l'identifiant changé prime sur l'ancien texte.
        $this->putJson("/api/personnel/{$id}", ['section' => 'Section STT', 'section_id' => $this->industrielle->id])
            ->assertOk()->assertJsonPath('section', 'Section Industrielle');
        // Une ancienne version de l'application n'envoie que le texte.
        $this->putJson("/api/personnel/{$id}", ['section' => 'STT', 'section_id' => $this->industrielle->id])
            ->assertOk()->assertJsonPath('section_id', $this->stt->id);
        $this->putJson("/api/personnel/{$id}", ['section' => 'Nawak'])->assertStatus(422);
        $this->putJson("/api/personnel/{$id}", ['section_id' => ''])->assertOk()->assertJsonPath('section', null);
    }

    public function test_les_actions_groupees_posent_le_lien_et_sa_copie(): void
    {
        $this->connecter();
        $ids = Enseignant::factory()->count(2)->create()->pluck('id')->all();
        $fonction = Fonction::firstWhere('nom', 'Intendant');
        foreach (['section_id' => $this->stt->id, 'fonction_id' => $fonction->id] as $champ => $valeur) {
            $this->postJson('/api/personnel/bulk-update', compact('ids', 'champ', 'valeur'))->assertOk();
        }
        foreach (Enseignant::findMany($ids) as $e) {
            $this->assertSame(['Section STT', 'Intendant'], [$e->section, $e->fonction]);
        }
        $this->postJson('/api/personnel/bulk-update', ['ids' => $ids, 'champ' => 'section_id', 'valeur' => null])->assertOk();
        $this->assertNull(Enseignant::find($ids[0])->section);
    }

    public function test_un_censeur_garde_son_perimetre_apres_renommage_de_la_section(): void
    {
        Enseignant::factory()->create(['nom' => 'INDUS', 'section' => 'Industrielle']);
        Enseignant::factory()->create(['nom' => 'COM', 'section' => 'STT']);
        $this->connecter(['label' => 'Censeur', 'groupe' => 'STT']);
        $this->stt->update(['nom' => 'Pôle B']);

        $this->assertSame(['COM'], collect($this->getJson('/api/personnel')->assertOk()->json('data'))->pluck('nom')->all());
        $this->assertDatabaseHas('enseignants', ['nom' => 'COM', 'section' => 'Pôle B']);
    }

    public function test_sans_droit_sur_l_administration_l_identifiant_est_refuse_aussi(): void
    {
        $this->connecter(['label' => 'SG', 'groupe' => '*', 'exclut_administration' => true]);
        $admin = Section::whereNull('systeme_id')->value('id');
        $prof = Enseignant::factory()->create(['section' => 'STT']);

        $this->postJson('/api/personnel', ['nom' => 'X', 'matricule' => 'X1', 'section_id' => $admin])->assertForbidden();
        $this->putJson("/api/personnel/{$prof->id}", ['section_id' => $admin])->assertForbidden();
        $this->postJson('/api/personnel/bulk-update', ['ids' => [$prof->id], 'champ' => 'section_id', 'valeur' => $admin])->assertForbidden();
    }

    public function test_sections_proposees_et_protections(): void
    {
        $this->connecter();
        $noms = collect($this->getJson('/api/personnel/sections')->assertOk()->json())->pluck('nom')->all();
        $this->assertSame(['Administration', 'Section Industrielle', 'Section STT'], collect($noms)->sort()->values()->all());
        $this->assertNotContains('Administration', collect($this->getJson('/api/sections')->json('data'))->pluck('nom'));

        Enseignant::factory()->create(['section' => 'STT']);
        $this->deleteJson("/api/sections/{$this->stt->id}")->assertStatus(422);
        $this->deleteJson('/api/sections/'.Section::whereNull('systeme_id')->value('id'))->assertStatus(422);
        $this->deleteJson("/api/sections/{$this->industrielle->id}")->assertNoContent();
    }

    public function test_les_fonctions_se_gerent_et_se_relient(): void
    {
        $this->connecter();
        $variantes = collect(['ENSEIGNANTE', 'Ens', 'enseignant'])->map(fn ($f) => Enseignant::factory()->create(['fonction' => $f]));
        $this->assertCount(1, $variantes->pluck('fonction_id')->unique());

        $this->postJson('/api/fonctions', ['nom' => 'enseignant'])->assertStatus(422);
        $principal = $this->postJson('/api/fonctions', ['nom' => 'Directrice des études', 'famille' => 'Direction', 'administrative' => true])
            ->assertCreated()->assertJsonPath('niveau', 5)->json();
        $this->assertMatchesRegularExpression('/^F\d+$/', $principal['code']);

        $enseignant = $variantes[0]->fonction_id;
        $this->deleteJson("/api/fonctions/{$enseignant}")->assertStatus(422);
        $this->putJson("/api/fonctions/{$enseignant}", ['nom' => 'Professeur'])->assertOk();
        $this->assertSame('Professeur', $variantes[1]->fresh()->fonction);

        $this->patchJson("/api/fonctions/{$principal['id']}/chef")->assertOk();
        $this->assertSame([$principal['id']], Fonction::where('est_chef', true)->pluck('id')->all());
        $this->deleteJson("/api/fonctions/{$principal['id']}")->assertStatus(422);
        $chef = Enseignant::factory()->create(['fonction_id' => $principal['id']]);
        $this->assertTrue(app(HoraireAttendu::class)->estChefEtablissement($chef));
    }

    public function test_l_import_relie_et_signale_une_section_inconnue(): void
    {
        $this->connecter();
        $binaire = Excel::raw(new ArrayExport(['nom', 'matricule', 'fonction', 'section'], [
            ['A', 'A1', 'AP', 'STT'], ['B', 'B1', 'Magasinier', 'Nawak'],
        ]), ExcelWriterType::XLSX);
        $reponse = $this->post('/api/spreadsheet/personnel/import', [
            'file' => UploadedFile::fake()->createWithContent('p.xlsx', $binaire),
        ])->assertOk();

        $a = Enseignant::firstWhere('matricule', 'A1');
        $this->assertSame(['Animateur Pédagogique', 'Section STT'], [$a->fonction, $a->section]);
        $this->assertNull(Enseignant::firstWhere('matricule', 'B1'));
        $this->assertStringContainsString('Nawak', json_encode($reponse->json(), JSON_UNESCAPED_UNICODE));
    }

    public function test_la_migration_reprend_les_textes_existants(): void
    {
        Systeme::updateOrCreate(['code' => 'ESG-FRANC'], ['abbreviation' => 'EGF', 'nom' => 'Général', 'actif' => false]);
        $fiches = [];
        foreach ([['industrelle', 'sg'], ['GENERALE', 'PROVISEUR'], ['ADMINISTRATION', 'CS/APPS'], ['ss', null], [null, 'Ens']] as [$section, $fonction]) {
            $e = Enseignant::factory()->create(['section' => null, 'fonction' => null]);
            DB::table('enseignants')->where('id', $e->id)->update(compact('section', 'fonction'));
            $fiches[] = $e->id;
        }

        $migration = require database_path('migrations/tenant/2026_12_30_100000_relie_personnel_aux_sections_et_fonctions.php');
        foreach (['relierSections', 'relierFonctions'] as $etape) {
            (fn () => $this->{$etape}())->call($migration);
        }

        $lues = collect($fiches)->map(fn ($id) => Enseignant::find($id));
        $this->assertSame(
            ['Section Industrielle', 'Section des Enseignements Généraux', 'Administration', 'ss', null],
            $lues->pluck('section')->all(),
        );
        $this->assertSame(['Surveillant Général', 'Proviseur', 'CS/APPS', null, 'Enseignant'], $lues->pluck('fonction')->all());
        $this->assertSame([true, true, true, false, false], $lues->map(fn ($e) => $e->section_id !== null)->all());
    }
}
