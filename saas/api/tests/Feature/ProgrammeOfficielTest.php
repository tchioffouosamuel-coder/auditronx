<?php

namespace Tests\Feature;

use App\Models\Classe;
use App\Models\Discipline;
use App\Models\EmploiDuTemps;
use App\Models\Enseignant;
use App\Models\LeconOfficielle;
use App\Models\LeconRealisee;
use App\Models\Programme;
use App\Models\ProgrammeOfficiel;
use App\Models\ProgressionLecon;
use App\Models\Specialite;
use App\Services\ProgrammeOfficielImporteur;
use App\Services\ProgressionMaterialiser;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProgrammeOfficielTest extends TestCase
{
    use RefreshDatabase;

    private const ANNEE = '2026/2027';

    /** La résolution privilégie la spécialité de la classe, puis retombe sur le transversal. */
    public function test_resolution_par_specialite_puis_transversale(): void
    {
        $specialite = Specialite::create(['code' => 'SH', 'nom' => 'Sciences Humaines']);
        $discipline = Discipline::factory()->create();

        $refSpecialite = ProgrammeOfficiel::create([
            'discipline_id' => $discipline->id,
            'specialite_id' => $specialite->id,
            'niveau' => 'Première',
            'annee_scolaire' => self::ANNEE,
        ]);
        $refTransversal = ProgrammeOfficiel::create([
            'discipline_id' => $discipline->id,
            'specialite_id' => null,
            'niveau' => 'Première',
            'annee_scolaire' => self::ANNEE,
        ]);

        $classeSH = Classe::factory()->create(['niveau' => 'Première', 'specialite_id' => $specialite->id]);
        $classeSansSpec = Classe::factory()->create(['niveau' => 'Première', 'specialite_id' => null]);

        $this->assertSame(
            $refSpecialite->id,
            ProgrammeOfficiel::pourClasse($classeSH, $discipline->id, self::ANNEE)?->id
        );
        $this->assertSame(
            $refTransversal->id,
            ProgrammeOfficiel::pourClasse($classeSansSpec, $discipline->id, self::ANNEE)?->id
        );
    }

    /** Import JSON : crée le référentiel et ses leçons officielles. */
    public function test_importe_un_referentiel_depuis_un_json(): void
    {
        $discipline = Discipline::factory()->create(['code' => 'MATH', 'nom' => 'Mathématiques']);

        $json = [[
            'discipline' => 'MATH',
            'specialite' => null,
            'niveau' => 'Première',
            'annee_scolaire' => self::ANNEE,
            'lecons' => [
                ['ordre' => 1, 'trimestre' => 1, 'chapitre' => 'Nombres', 'titre' => 'Leçon 1', 'duree' => '2h', 'theorique' => 1],
                ['ordre' => 2, 'trimestre' => 1, 'chapitre' => 'Nombres', 'titre' => 'Leçon 2', 'pratique' => 1],
            ],
        ]];

        $this->importer($json);

        $ref = ProgrammeOfficiel::where('discipline_id', $discipline->id)->whereNull('specialite_id')->first();
        $this->assertNotNull($ref);
        $this->assertSame(2, $ref->nb_seances_prevues);
        $this->assertDatabaseHas('lecons_officielles', [
            'programme_officiel_id' => $ref->id,
            'ordre' => 1,
            'unite_enseignement' => 'Leçon 1',
            'unite_apprentissage' => 'Nombres',
        ]);
        $this->assertSame(2, $ref->lecons()->count());
    }

    /** Import JSON idempotent : relancer ne duplique pas, met à jour. */
    public function test_import_json_idempotent(): void
    {
        Discipline::factory()->create(['code' => 'FR', 'nom' => 'Français']);
        $json = [[
            'discipline' => 'FR',
            'niveau' => 'Seconde',
            'annee_scolaire' => self::ANNEE,
            'lecons' => [['ordre' => 1, 'titre' => 'Leçon A']],
        ]];
        $this->importer($json);
        $this->importer($json);

        $this->assertSame(1, ProgrammeOfficiel::count());
        $this->assertSame(1, LeconOfficielle::count());
    }

    /** Dérivation : l'officiel est bâti depuis les ProgressionLecon déjà injectées. */
    public function test_derive_le_referentiel_depuis_les_progressions_existantes(): void
    {
        $specialite = Specialite::create(['code' => 'F2', 'nom' => 'Électrotechnique']);
        $discipline = Discipline::factory()->create();
        $classe = Classe::factory()->create(['niveau' => 'Première', 'specialite_id' => $specialite->id]);

        $programme = Programme::create([
            'classe_id' => $classe->id,
            'discipline_id' => $discipline->id,
            'annee_scolaire' => self::ANNEE,
            'nb_seances_prevues' => 2,
        ]);
        ProgressionLecon::create(['programme_id' => $programme->id, 'unite_enseignement' => 'Leçon X', 'ordre' => 1]);
        ProgressionLecon::create(['programme_id' => $programme->id, 'unite_enseignement' => 'Leçon Y', 'ordre' => 2]);

        $importeur = app(ProgrammeOfficielImporteur::class);
        $importeur->persister($importeur->preparer([], true, self::ANNEE));

        $ref = ProgrammeOfficiel::where('discipline_id', $discipline->id)
            ->where('specialite_id', $specialite->id)
            ->where('niveau', 'Première')
            ->first();
        $this->assertNotNull($ref);
        $this->assertSame(2, $ref->lecons()->count());
        $this->assertDatabaseHas('lecons_officielles', ['programme_officiel_id' => $ref->id, 'unite_enseignement' => 'Leçon X']);
    }

    /** Matérialisation : projette les titres officiels sur une classe neuve. */
    public function test_materialisation_projette_les_titres_officiels(): void
    {
        $discipline = Discipline::factory()->create();
        $classe = Classe::factory()->create(['niveau' => 'Première', 'specialite_id' => null]);
        $enseignant = Enseignant::factory()->create();
        EmploiDuTemps::create([
            'enseignant_id' => $enseignant->id,
            'classe_id' => $classe->id,
            'discipline_id' => $discipline->id,
            'jour' => 1,
            'heure_debut' => '08:00',
            'heure_fin' => '09:00',
        ]);

        $ref = ProgrammeOfficiel::create([
            'discipline_id' => $discipline->id,
            'specialite_id' => null,
            'niveau' => 'Première',
            'annee_scolaire' => self::ANNEE,
        ]);
        LeconOfficielle::create(['programme_officiel_id' => $ref->id, 'unite_enseignement' => 'Officielle 1', 'ordre' => 1]);
        LeconOfficielle::create(['programme_officiel_id' => $ref->id, 'unite_enseignement' => 'Officielle 2', 'ordre' => 2]);

        app(ProgressionMaterialiser::class)->pourClasse($classe, $discipline->id, self::ANNEE);

        $programme = Programme::where(['classe_id' => $classe->id, 'discipline_id' => $discipline->id, 'annee_scolaire' => self::ANNEE])->first();
        $this->assertNotNull($programme);
        $this->assertSame($ref->id, $programme->programme_officiel_id);
        $this->assertSame(2, $programme->nb_seances_prevues);
        $this->assertDatabaseHas('progression_lecons', [
            'programme_id' => $programme->id,
            'ordre' => 1,
            'unite_enseignement' => 'Officielle 1',
        ]);
        $this->assertNotNull(ProgressionLecon::where('programme_id', $programme->id)->first()->lecon_officielle_id);
    }

    /** Migration douce : une ligne de classe existante est adoptée, le réalisé reste valide. */
    public function test_materialisation_adopte_les_lignes_existantes_et_preserve_le_realise(): void
    {
        $discipline = Discipline::factory()->create();
        $classe = Classe::factory()->create(['niveau' => 'Première', 'specialite_id' => null]);
        $enseignant = Enseignant::factory()->create();
        $cours = EmploiDuTemps::create([
            'enseignant_id' => $enseignant->id,
            'classe_id' => $classe->id,
            'discipline_id' => $discipline->id,
            'jour' => 1,
            'heure_debut' => '08:00',
            'heure_fin' => '09:00',
        ]);

        // Données « héritées » injectées par classe (titre ressaisi à la main).
        $programme = Programme::create([
            'classe_id' => $classe->id,
            'discipline_id' => $discipline->id,
            'annee_scolaire' => self::ANNEE,
            'nb_seances_prevues' => 1,
        ]);
        $ligne = ProgressionLecon::create(['programme_id' => $programme->id, 'unite_enseignement' => 'Ancien titre', 'ordre' => 1]);
        $realisee = LeconRealisee::create([
            'enseignant_id' => $enseignant->id,
            'emploi_du_temps_id' => $cours->id,
            'progression_lecon_id' => $ligne->id,
            'date' => now()->toDateString(),
        ]);

        // Référentiel officiel pour la même clé.
        $ref = ProgrammeOfficiel::create([
            'discipline_id' => $discipline->id,
            'specialite_id' => null,
            'niveau' => 'Première',
            'annee_scolaire' => self::ANNEE,
        ]);
        LeconOfficielle::create(['programme_officiel_id' => $ref->id, 'unite_enseignement' => 'Titre officiel', 'ordre' => 1]);

        app(ProgressionMaterialiser::class)->pourClasse($classe, $discipline->id, self::ANNEE);

        // La ligne existante (même ordre) est adoptée : id conservé, titre officiel, lien posé.
        $ligne->refresh();
        $this->assertSame('Titre officiel', $ligne->unite_enseignement);
        $this->assertNotNull($ligne->lecon_officielle_id);
        // La leçon réalisée pointe toujours sur la même ligne : réalisé préservé.
        $this->assertDatabaseHas('lecons_realisees', ['id' => $realisee->id, 'progression_lecon_id' => $ligne->id]);
    }

    /** @param array<int, array<string, mixed>> $json */
    private function importer(array $json): void
    {
        $importeur = app(ProgrammeOfficielImporteur::class);
        $importeur->persister($importeur->preparer($json, false, self::ANNEE));
    }
}
