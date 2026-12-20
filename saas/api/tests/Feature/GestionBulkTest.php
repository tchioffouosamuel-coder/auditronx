<?php

namespace Tests\Feature;

use App\Models\Accreditation;
use App\Models\AccessPoint;
use App\Models\Classe;
use App\Models\Departement;
use App\Models\Discipline;
use App\Models\Enseignant;
use App\Models\Ferie;
use App\Models\Programme;
use App\Models\QrPoint;
use App\Models\Signalement;
use App\Models\Specialite;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Actions groupées généralisées (suppression multiple, valeur commune) sur les
 * tableaux de gestion : personnel, classes, disciplines, spécialités,
 * programmes, signalements, jours fériés et appareils. Même patron que les
 * élèves et les modules, résumé ici par ressource.
 */
class GestionBulkTest extends TestCase
{
    use RefreshDatabase;

    /** Un compte d'administration à accès total (aucune accréditation = tout voir). */
    private function actingAsBackoffice(): void
    {
        $user = User::factory()->create();
        $this->withToken($user->createToken('backoffice')->plainTextToken);
    }

    /** Un censeur restreint à une section/un département. */
    private function actingAsCenseur(string $groupe = 'Industrielle'): void
    {
        $accreditation = Accreditation::create(['label' => "Censeur {$groupe}", 'groupe' => $groupe]);
        $user = User::factory()->create(['accreditation_id' => $accreditation->id]);
        $this->withToken($user->createToken('backoffice')->plainTextToken);
    }

    private function actingAsEnseignant(): void
    {
        $enseignant = Enseignant::factory()->create();
        $this->withToken($enseignant->createToken('mobile')->plainTextToken);
    }

    /* -------------------- Personnel -------------------- */

    public function test_personnel_suppression_groupee(): void
    {
        $this->actingAsBackoffice();
        $a = Enseignant::factory()->create();
        $b = Enseignant::factory()->create();
        $c = Enseignant::factory()->create();

        $this->postJson('/api/personnel/bulk-delete', ['ids' => [$a->id, $b->id]])
            ->assertOk()
            ->assertJsonPath('supprimes', 2);

        // Enseignant est en SoftDeletes : la suppression groupée se comporte
        // comme la suppression unitaire (le `delete()` marque `deleted_at`).
        $this->assertSoftDeleted('enseignants', ['id' => $a->id]);
        $this->assertNotSoftDeleted('enseignants', ['id' => $c->id]);
    }

    public function test_personnel_valeur_commune(): void
    {
        $this->actingAsBackoffice();
        $a = Enseignant::factory()->create();
        $b = Enseignant::factory()->create();

        $this->postJson('/api/personnel/bulk-update', [
            'ids' => [$a->id, $b->id],
            'champ' => 'fonction',
            'valeur' => 'Surveillant',
        ])->assertOk()->assertJsonPath('modifies', 2);

        $this->assertSame('Surveillant', $a->fresh()->fonction);
        $this->assertSame('Surveillant', $b->fresh()->fonction);
    }

    public function test_personnel_identite_hors_liste_blanche(): void
    {
        $this->actingAsBackoffice();
        $a = Enseignant::factory()->create();

        // Le nom identifie la fiche : il ne se pose pas en lot.
        $this->postJson('/api/personnel/bulk-update', [
            'ids' => [$a->id],
            'champ' => 'nom',
            'valeur' => 'ECRASE',
        ])->assertStatus(422);
    }

    public function test_personnel_hors_perimetre_refuse(): void
    {
        $horsSection = Enseignant::factory()->create(['section' => 'STT']);

        $this->actingAsCenseur('Industrielle');

        $this->postJson('/api/personnel/bulk-delete', ['ids' => [$horsSection->id]])
            ->assertForbidden();

        $this->assertDatabaseHas('enseignants', ['id' => $horsSection->id]);
    }

    public function test_personnel_enseignant_refuse(): void
    {
        $a = Enseignant::factory()->create();
        $this->actingAsEnseignant();

        $this->postJson('/api/personnel/bulk-delete', ['ids' => [$a->id]])->assertForbidden();
    }

    /* -------------------- Classes -------------------- */

    public function test_classes_suppression_groupee(): void
    {
        $this->actingAsBackoffice();
        $a = Classe::factory()->create();
        $b = Classe::factory()->create();
        $c = Classe::factory()->create();

        $this->postJson('/api/classes/bulk-delete', ['ids' => [$a->id, $b->id]])
            ->assertOk()
            ->assertJsonPath('supprimes', 2);

        $this->assertDatabaseMissing('classes', ['id' => $a->id]);
        $this->assertDatabaseHas('classes', ['id' => $c->id]);
    }

    public function test_classes_option_commune(): void
    {
        $this->actingAsBackoffice();
        $a = Classe::factory()->create();
        $b = Classe::factory()->create();

        $this->postJson('/api/classes/bulk-update', [
            'ids' => [$a->id, $b->id],
            'champ' => 'option',
            'valeur' => 'Bâtiment',
        ])->assertOk()->assertJsonPath('modifies', 2);

        $this->assertSame('Bâtiment', $a->fresh()->option);
        $this->assertSame('Bâtiment', $b->fresh()->option);
    }

    public function test_classes_niveau_hors_liste_blanche(): void
    {
        $this->actingAsBackoffice();
        $a = Classe::factory()->create();

        // Le niveau rattache la maquette : réservé à l'édition unitaire.
        $this->postJson('/api/classes/bulk-update', [
            'ids' => [$a->id],
            'champ' => 'niveau',
            'valeur' => 'Première',
        ])->assertStatus(422);
    }

    public function test_classes_enseignant_refuse(): void
    {
        $a = Classe::factory()->create();
        $this->actingAsEnseignant();

        $this->postJson('/api/classes/bulk-delete', ['ids' => [$a->id]])->assertForbidden();
    }

    /* -------------------- Disciplines -------------------- */

    public function test_disciplines_suppression_groupee(): void
    {
        $this->actingAsBackoffice();
        $a = Discipline::factory()->create();
        $b = Discipline::factory()->create();

        $this->postJson('/api/disciplines/bulk-delete', ['ids' => [$a->id, $b->id]])
            ->assertOk()
            ->assertJsonPath('supprimes', 2);

        $this->assertDatabaseMissing('disciplines', ['id' => $a->id]);
    }

    public function test_disciplines_coefficient_commun(): void
    {
        $this->actingAsBackoffice();
        $a = Discipline::factory()->create();
        $b = Discipline::factory()->create();

        $this->postJson('/api/disciplines/bulk-update', [
            'ids' => [$a->id, $b->id],
            'champ' => 'coefficient',
            'valeur' => 3,
        ])->assertOk()->assertJsonPath('modifies', 2);

        $this->assertSame(3, $a->fresh()->coefficient);
    }

    public function test_disciplines_hors_departement_refuse(): void
    {
        $anglais = Discipline::factory()->create(['departement' => 'Générale']);

        $this->actingAsCenseur('Industrielle');

        $this->postJson('/api/disciplines/bulk-delete', ['ids' => [$anglais->id]])
            ->assertForbidden();
        $this->assertDatabaseHas('disciplines', ['id' => $anglais->id]);
    }

    public function test_disciplines_deplacement_vers_autre_departement_refuse(): void
    {
        $sienne = Discipline::factory()->create(['departement' => 'Industrielle']);

        $this->actingAsCenseur('Industrielle');

        $this->postJson('/api/disciplines/bulk-update', [
            'ids' => [$sienne->id],
            'champ' => 'departement',
            'valeur' => 'STT',
        ])->assertForbidden();

        $this->assertSame('Industrielle', $sienne->fresh()->departement);
    }

    public function test_disciplines_enseignant_refuse(): void
    {
        $a = Discipline::factory()->create();
        $this->actingAsEnseignant();

        $this->postJson('/api/disciplines/bulk-delete', ['ids' => [$a->id]])->assertForbidden();
    }

    /* -------------------- Spécialités -------------------- */

    public function test_specialites_suppression_groupee(): void
    {
        $this->actingAsBackoffice();
        $a = Specialite::create(['code' => 'F1', 'nom' => 'Fab 1']);
        $b = Specialite::create(['code' => 'F2', 'nom' => 'Fab 2']);

        $this->postJson('/api/specialites/bulk-delete', ['ids' => [$a->id, $b->id]])
            ->assertOk()
            ->assertJsonPath('supprimes', 2);

        $this->assertDatabaseMissing('specialites', ['id' => $a->id]);
    }

    public function test_specialites_departement_commun(): void
    {
        $this->actingAsBackoffice();
        $dep = Departement::create(['nom' => 'Génie Électrique', 'code' => 'GE']);
        $a = Specialite::create(['code' => 'F3', 'nom' => 'Fab 3']);
        $b = Specialite::create(['code' => 'F4', 'nom' => 'Fab 4']);

        $this->postJson('/api/specialites/bulk-update', [
            'ids' => [$a->id, $b->id],
            'champ' => 'departement_id',
            'valeur' => $dep->id,
        ])->assertOk()->assertJsonPath('modifies', 2);

        $this->assertSame($dep->id, $a->fresh()->departement_id);
        $this->assertSame($dep->id, $b->fresh()->departement_id);
    }

    public function test_specialites_desactivation_groupee(): void
    {
        $this->actingAsBackoffice();
        $a = Specialite::create(['code' => 'F5', 'nom' => 'Fab 5', 'actif' => true]);

        $this->postJson('/api/specialites/bulk-update', [
            'ids' => [$a->id],
            'champ' => 'actif',
            'valeur' => false,
        ])->assertOk();

        $this->assertFalse((bool) $a->fresh()->actif);
    }

    /* -------------------- Programmes -------------------- */

    public function test_programmes_suppression_groupee(): void
    {
        $this->actingAsBackoffice();
        $a = $this->programme('2025-2026');
        $b = $this->programme('2025-2026');

        $this->postJson('/api/programmes/bulk-delete', ['ids' => [$a->id, $b->id]])
            ->assertOk()
            ->assertJsonPath('supprimes', 2);

        $this->assertDatabaseMissing('programmes', ['id' => $a->id]);
    }

    public function test_programmes_annee_commune(): void
    {
        $this->actingAsBackoffice();
        $a = $this->programme('2024-2025');
        $b = $this->programme('2024-2025');

        $this->postJson('/api/programmes/bulk-update', [
            'ids' => [$a->id, $b->id],
            'champ' => 'annee_scolaire',
            'valeur' => '2026-2027',
        ])->assertOk()->assertJsonPath('modifies', 2);

        $this->assertSame('2026-2027', $a->fresh()->annee_scolaire);
    }

    private function programme(string $annee): Programme
    {
        return Programme::create([
            'classe_id' => Classe::factory()->create()->id,
            'discipline_id' => Discipline::factory()->create()->id,
            'annee_scolaire' => $annee,
            'nb_seances_prevues' => 10,
        ]);
    }

    /* -------------------- Signalements -------------------- */

    public function test_signalements_suppression_groupee(): void
    {
        $this->actingAsBackoffice();
        $a = $this->signalement();
        $b = $this->signalement();

        $this->postJson('/api/signalements/bulk-delete', ['ids' => [$a->id, $b->id]])
            ->assertOk()
            ->assertJsonPath('supprimes', 2);

        $this->assertDatabaseMissing('signalements', ['id' => $a->id]);
    }

    public function test_signalements_motif_commun(): void
    {
        $this->actingAsBackoffice();
        $a = $this->signalement();
        $b = $this->signalement();

        $this->postJson('/api/signalements/bulk-update', [
            'ids' => [$a->id, $b->id],
            'champ' => 'motif',
            'valeur' => 'Grève',
        ])->assertOk()->assertJsonPath('modifies', 2);

        $this->assertSame('Grève', $a->fresh()->motif);
    }

    private function signalement(): Signalement
    {
        return Signalement::create([
            'enseignant_id' => Enseignant::factory()->create()->id,
            'date' => '2026-01-10',
            'motif' => 'Absence',
            'duree_jours' => 1,
        ]);
    }

    /* -------------------- Jours fériés -------------------- */

    public function test_feries_suppression_groupee(): void
    {
        $this->actingAsBackoffice();
        $a = Ferie::create(['date' => '2026-05-01', 'libelle' => 'Fête du travail']);
        $b = Ferie::create(['date' => '2026-05-20', 'libelle' => 'Fête nationale']);
        $c = Ferie::create(['date' => '2026-12-25', 'libelle' => 'Noël']);

        $this->postJson('/api/feries/bulk-delete', ['ids' => [$a->id, $b->id]])
            ->assertOk()
            ->assertJsonPath('supprimes', 2);

        $this->assertDatabaseMissing('feries', ['id' => $a->id]);
        $this->assertDatabaseHas('feries', ['id' => $c->id]);
    }

    /* -------------------- Points QR & bornes BLE (technique) -------------------- */

    public function test_qr_points_suppression_groupee(): void
    {
        $this->withToken($this->userTechnique()->createToken('tech')->plainTextToken);
        $a = QrPoint::create(['code' => (string) Str::uuid(), 'label' => 'Portail']);
        $b = QrPoint::create(['code' => (string) Str::uuid(), 'label' => 'Cantine']);

        $this->postJson('/api/qr-points/bulk-delete', ['ids' => [$a->id, $b->id]])
            ->assertOk()
            ->assertJsonPath('supprimes', 2);

        $this->assertDatabaseMissing('qr_points', ['id' => $a->id]);
    }

    public function test_qr_points_sans_droit_technique_refuse(): void
    {
        $this->actingAsBackoffice();
        $a = QrPoint::create(['code' => (string) Str::uuid(), 'label' => 'Portail']);

        // Un admin sans droit technique (pas la Conception) est refusé.
        $this->postJson('/api/qr-points/bulk-delete', ['ids' => [$a->id]])->assertForbidden();
    }

    public function test_access_points_suppression_groupee(): void
    {
        $this->withToken($this->userTechnique()->createToken('tech')->plainTextToken);
        $a = AccessPoint::create(['bssid' => 'AA:BB:CC:DD:EE:01', 'label' => 'Borne 1']);
        $b = AccessPoint::create(['bssid' => 'AA:BB:CC:DD:EE:02', 'label' => 'Borne 2']);

        $this->postJson('/api/access-points/bulk-delete', ['ids' => [$a->id, $b->id]])
            ->assertOk()
            ->assertJsonPath('supprimes', 2);

        $this->assertDatabaseMissing('access_points', ['id' => $a->id]);
    }
}
