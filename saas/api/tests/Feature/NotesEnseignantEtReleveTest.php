<?php

namespace Tests\Feature;

use App\Models\Classe;
use App\Models\ClasseModule;
use App\Models\Eleve;
use App\Models\Enseignant;
use App\Models\Inscription;
use App\Models\Module;
use App\Models\NoteModule;
use App\Models\Specialite;
use App\Models\User;
use App\Services\AnneeScolaire;
use App\Services\ReleveNotes;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

/**
 * Les deux évaluations d'un trimestre, attribution des modules, saisie par
 * l'enseignant et relevé de notes annuel.
 *
 * Rappel du piège Sanctum (BULLETINS-APC.md §7) : un test ne connaît qu'une
 * identité ; les données des autres se posent par Eloquent.
 */
class NotesEnseignantEtReleveTest extends TestCase
{
    use RefreshDatabase;

    private Classe $classe;

    private Specialite $specialite;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow(Carbon::parse('2026-05-20 09:00:00'));

        $this->specialite = Specialite::create(['code' => 'TPV', 'nom' => 'Transformation des produits végétaux']);
        $this->classe = Classe::create([
            'nom' => '1re année TPV',
            'code' => '1TPV',
            'niveau' => 'Seconde',
            'specialite_id' => $this->specialite->id,
        ]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function enAdmin(): User
    {
        $user = User::factory()->create();
        $this->withToken($user->createToken('backoffice')->plainTextToken);

        return $user;
    }

    private function enEnseignant(Enseignant $enseignant): Enseignant
    {
        $this->withToken($enseignant->createToken('mobile')->plainTextToken);

        return $enseignant;
    }

    private function module(string $code, ?Enseignant $enseignant = null, array $trimestres = [1, 2, 3], ?Classe $classe = null): ClasseModule
    {
        $module = Module::create([
            'specialite_id' => $this->specialite->id,
            'niveau' => 'Seconde',
            'code' => $code,
            'intitule' => "Module {$code}",
            'bloc' => Module::BLOC_COMPETENCES_PARTICULIERES,
            'credit' => 10,
        ]);

        return ClasseModule::create([
            'classe_id' => ($classe ?? $this->classe)->id,
            'module_id' => $module->id,
            'credit' => 10,
            'volume_horaire' => 150,
            'enseignant_id' => $enseignant?->id,
            'trimestres' => $trimestres,
        ]);
    }

    private function eleve(string $matricule, string $nom, ?Classe $classe = null, ?string $matriculeNational = null): Inscription
    {
        $eleve = Eleve::create([
            'matricule' => $matricule,
            'matricule_national' => $matriculeNational,
            'nom' => $nom,
        ]);

        return Inscription::create([
            'eleve_id' => $eleve->id,
            'classe_id' => ($classe ?? $this->classe)->id,
            'annee_scolaire' => AnneeScolaire::courante(),
        ]);
    }

    private function enregistre(ClasseModule $ligne, array $notes, int $trimestre = 1)
    {
        return $this->putJson('/api/notes/bulk', [
            'classe_id' => $this->classe->id,
            'trimestre' => $trimestre,
            'classe_module_id' => $ligne->id,
            'notes' => $notes,
        ]);
    }

    /* ------------------------------------------------------------------ */
    /* Les deux évaluations du trimestre                                   */
    /* ------------------------------------------------------------------ */

    /** Moyenne des UEA 52 + épreuve intégratrice 35 = 87 sur 100. */
    public function test_la_note_du_trimestre_est_la_somme_de_ses_deux_evaluations(): void
    {
        $this->enAdmin();
        $ligne = $this->module('C10');
        $inscription = $this->eleve('TPV25-0142', 'NGONO');

        $grille = $this->enregistre($ligne, [[
            'inscription_id' => $inscription->id,
            'moyenne_uea' => 52, 'note_integratrice' => 35,
        ]])->assertOk()->json();

        $note = NoteModule::firstOrFail();
        $this->assertSame(52.0, $note->moyenne_uea);
        $this->assertSame(35.0, $note->note_integratrice);
        $this->assertSame(87.0, $note->note_finale);

        $this->assertEquals(87, $grille['eleves'][0]['note_finale']);
    }

    /** Une évaluation manquante ne vaut pas zéro : le trimestre reste incomplet. */
    public function test_une_seule_evaluation_ne_fait_pas_de_note_du_trimestre(): void
    {
        $this->enAdmin();
        $ligne = $this->module('C10');
        $inscription = $this->eleve('TPV25-0142', 'NGONO');

        $grille = $this->enregistre($ligne, [[
            'inscription_id' => $inscription->id,
            'moyenne_uea' => 52, 'note_integratrice' => null,
        ]])->assertOk()->json();

        $this->assertNull(NoteModule::firstOrFail()->note_finale);
        $this->assertNull($grille['eleves'][0]['note_finale']);

        // Et l'avancement ne la compte pas.
        $this->getJson("/api/notes/avancement?classe_id={$this->classe->id}&trimestre=1")
            ->assertJsonPath('modules.0.saisies', 0);
    }

    /** Effacer une évaluation efface la note sur 100 qu'elle faisait. */
    public function test_effacer_une_evaluation_rend_le_trimestre_incomplet(): void
    {
        $this->enAdmin();
        $ligne = $this->module('C10');
        $inscription = $this->eleve('TPV25-0142', 'NGONO');
        $complet = ['inscription_id' => $inscription->id, 'moyenne_uea' => 52, 'note_integratrice' => 35];

        $this->enregistre($ligne, [$complet])->assertOk();
        $this->enregistre($ligne, [[...$complet, 'note_integratrice' => null]])->assertOk();

        $note = NoteModule::firstOrFail();
        $this->assertSame(52.0, $note->moyenne_uea);
        $this->assertNull($note->note_finale);
    }

    public function test_une_evaluation_hors_bareme_est_refusee(): void
    {
        $this->enAdmin();
        $ligne = $this->module('C10');
        $inscription = $this->eleve('TPV25-0142', 'NGONO');

        $this->enregistre($ligne, [['inscription_id' => $inscription->id, 'note_integratrice' => 41]])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('notes.0.note_integratrice');
    }

    /* ------------------------------------------------------------------ */
    /* Classeur                                                            */
    /* ------------------------------------------------------------------ */

    public function test_le_classeur_fait_laller_retour_sans_rien_changer(): void
    {
        $this->enAdmin();
        $ligne = $this->module('C10');
        $inscription = $this->eleve('TPV25-0142', 'NGONO');
        $this->enregistre($ligne, [['inscription_id' => $inscription->id, 'moyenne_uea' => 52.5, 'note_integratrice' => 35]]);
        $avant = NoteModule::firstOrFail()->only([...NoteModule::CHAMPS_EVALUATIONS, 'note_finale']);

        $binaire = $this->get("/api/notes/classeur/export?classe_id={$this->classe->id}&trimestre=1")
            ->assertOk()->streamedContent();

        $resultat = $this->post('/api/notes/classeur/import', [
            'classe_id' => $this->classe->id,
            'trimestre' => 1,
            'file' => UploadedFile::fake()->createWithContent('notes.xlsx', $binaire),
        ])->assertOk()->json();

        $this->assertSame(1, $resultat['lues']);
        $this->assertSame([], $resultat['erreurs']);
        $this->assertEquals($avant, NoteModule::firstOrFail()->only([...NoteModule::CHAMPS_EVALUATIONS, 'note_finale']));
        $this->assertSame(87.5, NoteModule::firstOrFail()->note_finale);
    }

    /* ------------------------------------------------------------------ */
    /* Saisie par l'enseignant                                             */
    /* ------------------------------------------------------------------ */

    public function test_lenseignant_attribue_lit_et_saisit_les_notes_de_son_module(): void
    {
        $enseignant = Enseignant::factory()->create();
        $ligne = $this->module('C10', $enseignant);
        $inscription = $this->eleve('TPV25-0142', 'NGONO');
        $this->enEnseignant($enseignant);

        $this->getJson("/api/notes?classe_id={$this->classe->id}&trimestre=1&classe_module_id={$ligne->id}")
            ->assertOk()
            ->assertJsonPath('eleves.0.matricule', 'TPV25-0142');

        $this->enregistre($ligne, [[
            'inscription_id' => $inscription->id,
            'moyenne_uea' => 51, 'note_integratrice' => 34,
        ]])->assertOk();

        $note = NoteModule::firstOrFail();
        $this->assertSame(85.0, $note->note_finale);
        $this->assertSame($enseignant->id, $note->saisie_par_enseignant_id);
        $this->assertNull($note->saisie_par);
    }

    public function test_lenseignant_ne_saisit_pas_le_module_dun_collegue(): void
    {
        $collegue = Enseignant::factory()->create();
        $ligne = $this->module('C12', $collegue);
        $inscription = $this->eleve('TPV25-0142', 'NGONO');
        $this->enEnseignant(Enseignant::factory()->create());

        $this->enregistre($ligne, [['inscription_id' => $inscription->id, 'moyenne_uea' => 10]])->assertForbidden();
        $this->assertSame(0, NoteModule::count());
    }

    public function test_lavancement_de_lenseignant_ne_montre_que_ses_modules(): void
    {
        $enseignant = Enseignant::factory()->create();
        $this->module('C10', $enseignant);
        $this->module('C12', Enseignant::factory()->create());
        $this->module('C14');
        $this->enEnseignant($enseignant);

        $avancement = $this->getJson("/api/notes/avancement?classe_id={$this->classe->id}&trimestre=1")
            ->assertOk()->json();

        $this->assertSame(['C10'], array_column($avancement['modules'], 'code'));
    }

    public function test_le_classeur_de_lenseignant_ne_porte_que_ses_onglets(): void
    {
        $enseignant = Enseignant::factory()->create();
        $this->module('C10', $enseignant);
        $this->module('C12', Enseignant::factory()->create());
        $this->eleve('TPV25-0142', 'NGONO');
        $this->enEnseignant($enseignant);

        $binaire = $this->get("/api/notes/classeur/export?classe_id={$this->classe->id}&trimestre=1")
            ->assertOk()->streamedContent();
        $fichier = UploadedFile::fake()->createWithContent('notes.xlsx', $binaire);

        $this->assertSame(['C10'], \App\Support\Classeur::nomsOnglets($fichier->getRealPath()));
    }

    /** Le réimport, qui écrit sur toute la classe, reste au backoffice. */
    public function test_lenseignant_ne_reimporte_pas_le_classeur(): void
    {
        $enseignant = Enseignant::factory()->create();
        $this->module('C10', $enseignant);
        $this->enEnseignant($enseignant);

        $this->post('/api/notes/classeur/import', [
            'classe_id' => $this->classe->id,
            'trimestre' => 1,
            'file' => UploadedFile::fake()->createWithContent('notes.xlsx', 'x'),
        ], ['Accept' => 'application/json'])->assertForbidden();
    }

    public function test_mes_modules_liste_les_modules_de_lenseignant_par_classe(): void
    {
        $enseignant = Enseignant::factory()->create();
        $autreClasse = Classe::create(['nom' => '2e année TPV', 'code' => '2TPV', 'niveau' => 'Première', 'specialite_id' => $this->specialite->id]);
        $c10 = $this->module('C10', $enseignant);
        $this->module('C8', $enseignant, trimestres: [2, 3]);
        $this->module('C20', $enseignant, classe: $autreClasse);
        $this->module('C12', Enseignant::factory()->create());
        $inscription = $this->eleve('TPV25-0142', 'NGONO');
        $this->eleve('TPV25-0157', 'TCHAMBA');
        NoteModule::create([
            'inscription_id' => $inscription->id, 'classe_module_id' => $c10->id, 'trimestre' => 1,
            'moyenne_uea' => 51, 'note_integratrice' => 34,
        ]);
        $this->enEnseignant($enseignant);

        $reponse = $this->getJson('/api/mes-modules?trimestre=1')->assertOk()->json();

        $this->assertSame(['1re année TPV', '2e année TPV'], array_column(array_column($reponse['classes'], 'classe'), 'nom'));
        $premiere = collect($reponse['classes'][0]['modules'])->keyBy('code');
        $this->assertSame(['C10', 'C8'], $premiere->keys()->sort()->values()->all());
        $this->assertSame(1, $premiere['C10']['saisies']);
        $this->assertSame(2, $premiere['C10']['attendus']);
        $this->assertFalse($premiere['C8']['programme']);
    }

    /* ------------------------------------------------------------------ */
    /* Attribution des modules                                             */
    /* ------------------------------------------------------------------ */

    public function test_lattribution_ne_change_que_lenseignant(): void
    {
        $this->enAdmin();
        $enseignant = Enseignant::factory()->create(['nom' => 'A. ESSOMBA']);
        $ligne = $this->module('C10', trimestres: [2, 3]);

        $reponse = $this->putJson('/api/attributions', [
            'attributions' => [['classe_module_id' => $ligne->id, 'enseignant_id' => $enseignant->id]],
        ])->assertOk()->json();

        $this->assertSame(1, $reponse['modifiees']);
        $this->assertSame('A. ESSOMBA', $reponse['lignes'][0]['enseignant']);

        $ligne->refresh();
        $this->assertSame($enseignant->id, $ligne->enseignant_id);
        $this->assertSame(10, $ligne->credit);
        $this->assertSame([2, 3], $ligne->trimestres);

        // Et on la retire.
        $this->putJson('/api/attributions', [
            'attributions' => [['classe_module_id' => $ligne->id, 'enseignant_id' => null]],
        ])->assertOk();
        $this->assertNull($ligne->refresh()->enseignant_id);
    }

    public function test_les_attributions_se_lisent_par_classe_et_par_enseignant(): void
    {
        $this->enAdmin();
        $enseignant = Enseignant::factory()->create(['nom' => 'A. ESSOMBA']);
        $this->module('C10', $enseignant);
        $this->module('C12');

        $vue = $this->getJson('/api/attributions')->assertOk()->json('classes');
        $this->assertSame(2, $vue[0]['modules']);
        $this->assertSame(1, $vue[0]['attribues']);

        $parEnseignant = $this->getJson('/api/attributions/enseignants')->assertOk()->json();
        $fiche = collect($parEnseignant['enseignants'])->firstWhere('id', $enseignant->id);
        $this->assertSame('C10', $fiche['modules'][0]['code']);
        $this->assertSame('1TPV', $fiche['modules'][0]['classe_code']);
        $this->assertSame(1, $parEnseignant['non_attribues']);
    }

    public function test_un_enseignant_ne_gere_pas_les_attributions(): void
    {
        $enseignant = $this->enEnseignant(Enseignant::factory()->create());
        $ligne = $this->module('C10');

        $this->getJson('/api/attributions')->assertForbidden();
        $this->putJson('/api/attributions', [
            'attributions' => [['classe_module_id' => $ligne->id, 'enseignant_id' => $enseignant->id]],
        ])->assertForbidden();
        $this->assertNull($ligne->refresh()->enseignant_id);
    }

    /* ------------------------------------------------------------------ */
    /* Relevé de notes                                                     */
    /* ------------------------------------------------------------------ */

    public function test_le_releve_annuel_porte_les_deux_evaluations_de_chaque_trimestre(): void
    {
        $ligne = $this->module('C10');
        $a = $this->eleve('TPV25-0142', 'NGONO', matriculeNational: '2026-CMR-004218');
        $this->eleve('TPV25-0157', 'TCHAMBA');
        NoteModule::create([
            'inscription_id' => $a->id, 'classe_module_id' => $ligne->id, 'trimestre' => 1,
            'moyenne_uea' => 52.5, 'note_integratrice' => 35,
        ]);
        NoteModule::create([
            'inscription_id' => $a->id, 'classe_module_id' => $ligne->id, 'trimestre' => 2,
            'moyenne_uea' => 50, 'note_integratrice' => 30,
        ]);
        // Trimestre 3 : l'épreuve intégratrice n'a pas eu lieu — pas de note.
        NoteModule::create([
            'inscription_id' => $a->id, 'classe_module_id' => $ligne->id, 'trimestre' => 3,
            'moyenne_uea' => 55,
        ]);

        $donnees = ReleveNotes::donnees($this->classe, collect([$ligne->load('module')]), AnneeScolaire::courante(), vierge: false);
        $eleve = $donnees['pages'][0]['eleves'][0];

        $this->assertSame('NGONO', $eleve['nom']);
        // La colonne d'identité est le matricule **national**, pas l'interne.
        $this->assertSame('2026-CMR-004218', $eleve['matricule']);
        $this->assertSame([1, 2, 3], $donnees['trimestres']);
        $this->assertSame(
            [['52,5', '35', '87,5'], ['50', '30', '80'], ['55', '', '']],
            array_map(fn (array $e) => [$e['uea'], $e['integratrice'], $e['note']], $eleve['evaluations']),
        );
        // Moyenne des trimestres complets : (87,5 + 80) / 2.
        $this->assertSame('83,8', $eleve['moyenne_annuelle']);
        // L'élève sans note a une ligne, cases vides.
        $this->assertSame(
            [['', '', ''], ['', '', ''], ['', '', '']],
            array_map(fn (array $e) => [$e['uea'], $e['integratrice'], $e['note']], $donnees['pages'][0]['eleves'][1]['evaluations']),
        );
        $this->assertSame('', $donnees['pages'][0]['eleves'][1]['moyenne_annuelle']);
        $this->assertSame(1, $donnees['pages'][0]['statistiques']['notes']);
    }

    /**
     * Pas encore immatriculé : la case reste vide. Y écrire le matricule
     * interne le ferait lire comme un numéro national faux ; le nom suffit à
     * reconnaître la ligne en attendant.
     */
    public function test_un_eleve_sans_matricule_national_laisse_la_case_vide(): void
    {
        $ligne = $this->module('C10');
        $this->eleve('TPV25-0157', 'TCHAMBA');

        $donnees = ReleveNotes::donnees($this->classe, collect([$ligne]), AnneeScolaire::courante(), vierge: false);

        $this->assertSame('', $donnees['pages'][0]['eleves'][0]['matricule']);
        $this->assertSame('TCHAMBA', $donnees['pages'][0]['eleves'][0]['nom']);
    }

    public function test_le_releve_vierge_a_la_liste_dappel_mais_aucune_note(): void
    {
        $ligne = $this->module('C10');
        $a = $this->eleve('TPV25-0142', 'NGONO', matriculeNational: '2026-CMR-004218');
        NoteModule::create([
            'inscription_id' => $a->id, 'classe_module_id' => $ligne->id, 'trimestre' => 1,
            'moyenne_uea' => 52, 'note_integratrice' => 35,
        ]);

        $donnees = ReleveNotes::donnees($this->classe, collect([$ligne]), AnneeScolaire::courante(), vierge: true);

        $this->assertSame('2026-CMR-004218', $donnees['pages'][0]['eleves'][0]['matricule']);
        $this->assertSame(
            [['', '', ''], ['', '', ''], ['', '', '']],
            array_map(
                fn (array $e) => [$e['uea'], $e['integratrice'], $e['note']],
                $donnees['pages'][0]['eleves'][0]['evaluations'],
            ),
        );
        $this->assertSame('', $donnees['pages'][0]['eleves'][0]['moyenne_annuelle']);
        $this->assertNull($donnees['pages'][0]['statistiques']);
    }

    public function test_le_releve_modele_na_ni_module_ni_enseignant_mais_la_liste(): void
    {
        $this->module('C10');
        $this->eleve('TPV25-0142', 'NGONO Aline', matriculeNational: '2026-CMR-004218');
        $this->eleve('TPV25-0157', 'TCHAMBA Kevin');

        $donnees = ReleveNotes::donnees($this->classe, collect(), AnneeScolaire::courante(), vierge: false, sansModule: true);

        $this->assertTrue($donnees['sans_module']);
        $this->assertCount(1, $donnees['pages']);

        $page = $donnees['pages'][0];
        $this->assertNull($page['code']);
        $this->assertNull($page['intitule']);
        $this->assertNull($page['enseignant']);
        $this->assertNull($page['statistiques']);

        // La liste des deux élèves, cases vides.
        $this->assertSame(['NGONO Aline', 'TCHAMBA Kevin'], array_column($page['eleves'], 'nom'));
        $this->assertSame('2026-CMR-004218', $page['eleves'][0]['matricule']);
        $this->assertSame(
            [['', '', ''], ['', '', ''], ['', '', '']],
            array_map(fn (array $e) => [$e['uea'], $e['integratrice'], $e['note']], $page['eleves'][0]['evaluations']),
        );
        $this->assertSame('', $page['eleves'][0]['moyenne_annuelle']);
    }

    public function test_ladministration_telecharge_le_releve_modele_en_pdf(): void
    {
        $this->enAdmin();
        $this->eleve('TPV25-0142', 'NGONO');

        $reponse = $this->get("/api/notes/releve?classe_id={$this->classe->id}&sans_module=1");
        $reponse->assertOk();
        $this->assertStringStartsWith('%PDF', $reponse->getContent());
        $this->assertStringContainsString('releve-modele-vierge-1tpv-annuel', $reponse->headers->get('content-disposition'));
    }

    public function test_lenseignant_de_la_classe_obtient_le_modele(): void
    {
        $enseignant = Enseignant::factory()->create();
        $this->module('C10', $enseignant);
        $this->eleve('TPV25-0142', 'NGONO');
        $this->enEnseignant($enseignant);

        $this->get("/api/notes/releve?classe_id={$this->classe->id}&sans_module=1")->assertOk();
    }

    public function test_un_enseignant_etranger_a_la_classe_nobtient_pas_le_modele(): void
    {
        $this->module('C10', Enseignant::factory()->create());
        $this->eleve('TPV25-0142', 'NGONO');
        $this->enEnseignant(Enseignant::factory()->create());

        $this->getJson("/api/notes/releve?classe_id={$this->classe->id}&sans_module=1")->assertForbidden();
    }

    public function test_lenseignant_telecharge_le_releve_de_son_module_en_pdf(): void
    {
        $enseignant = Enseignant::factory()->create();
        $ligne = $this->module('C10', $enseignant);
        $this->eleve('TPV25-0142', 'NGONO');
        $this->enEnseignant($enseignant);

        foreach ([1, 0] as $vierge) {
            $reponse = $this->get("/api/notes/releve?classe_id={$this->classe->id}&classe_module_id={$ligne->id}&vierge={$vierge}");
            $reponse->assertOk();
            $this->assertStringStartsWith('%PDF', $reponse->getContent());
        }
    }

    public function test_le_releve_dun_module_non_attribue_est_refuse(): void
    {
        $ligne = $this->module('C10', Enseignant::factory()->create());
        $this->enEnseignant(Enseignant::factory()->create());

        $this->getJson("/api/notes/releve?classe_id={$this->classe->id}&classe_module_id={$ligne->id}")
            ->assertForbidden();
        // Sans module précisé : aucun module à lui dans la classe.
        $this->getJson("/api/notes/releve?classe_id={$this->classe->id}")
            ->assertUnprocessable();
    }

    public function test_ladministration_imprime_le_releve_de_toute_la_classe(): void
    {
        $this->enAdmin();
        $c10 = $this->module('C10');
        $this->module('C12');
        // Un élève immatriculé, un qui ne l'est pas encore : le document
        // déposé par RELEVE_PDF_DUMP montre les deux cas de la colonne.
        $a = $this->eleve('TPV25-0142', 'NGONO Aline Carine', matriculeNational: '2026-CMR-004218');
        $this->eleve('TPV25-0157', 'TCHAMBA Kevin Arnaud');
        NoteModule::create([
            'inscription_id' => $a->id, 'classe_module_id' => $c10->id, 'trimestre' => 1,
            'moyenne_uea' => 51.25, 'note_integratrice' => 34,
        ]);

        $reponse = $this->get("/api/notes/releve?classe_id={$this->classe->id}&vierge=1");
        $reponse->assertOk();
        $this->assertStringContainsString('releve-vierge-1tpv-annuel', $reponse->headers->get('content-disposition'));

        $rempli = $this->get("/api/notes/releve?classe_id={$this->classe->id}")->assertOk();

        // RELEVE_PDF_DUMP=<dossier> dépose les deux PDF pour les regarder
        // (pdftoppm -png), comme BULLETIN_PDF_DUMP pour les bulletins.
        if ($dossier = getenv('RELEVE_PDF_DUMP')) {
            file_put_contents($dossier.'/releve-vierge.pdf', $reponse->getContent());
            file_put_contents($dossier.'/releve-rempli.pdf', $rempli->getContent());
        }
    }

    /* ------------------------------------------------------------------ */
    /* Classe ↔ modules                                                    */
    /* ------------------------------------------------------------------ */

    /**
     * Spécialité et niveau désignent les modules de la classe : une classe
     * créée avec les deux reçoit sa maquette, quelle que soit la casse du
     * niveau.
     */
    public function test_une_classe_creee_avec_specialite_et_niveau_recoit_ses_modules(): void
    {
        $this->enAdmin();
        foreach (['C1', 'C2'] as $code) {
            Module::create([
                'specialite_id' => $this->specialite->id, 'niveau' => 'Seconde', 'code' => $code,
                'intitule' => "Module {$code}", 'bloc' => Module::BLOC_COMPETENCES_PARTICULIERES, 'credit' => 5,
            ]);
        }

        $classe = $this->postJson('/api/classes', [
            'nom' => '1re année TPV B', 'code' => '1TPVB', 'niveau' => ' seconde ', 'specialite_id' => $this->specialite->id,
        ])->assertCreated()->json();

        $this->assertSame(2, $classe['maquette_count']);
        $this->assertSame(2, $classe['maquette_initialisee']['ajoutes']);
    }

    /** Une maquette déjà travaillée n'est jamais refaite dans le dos du censeur. */
    public function test_changer_le_niveau_ne_refait_pas_une_maquette_existante(): void
    {
        $this->enAdmin();
        $this->module('C10');
        Module::create([
            'specialite_id' => $this->specialite->id, 'niveau' => 'Première', 'code' => 'C30',
            'intitule' => 'Module C30', 'bloc' => Module::BLOC_COMPETENCES_PARTICULIERES,
        ]);

        $this->putJson("/api/classes/{$this->classe->id}", ['niveau' => 'Première'])->assertOk();

        $this->assertSame(['C10'], $this->classe->maquette()->with('module')->get()->pluck('module.code')->all());
    }
}
