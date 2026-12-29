<?php

namespace Tests\Feature;

use App\Models\AbsenceEleve;
use App\Models\Accreditation;
use App\Models\AppelEleve;
use App\Models\Classe;
use App\Models\Discipline;
use App\Models\Eleve;
use App\Models\EmploiDuTemps;
use App\Models\Enseignant;
use App\Models\Inscription;
use App\Models\Section;
use App\Models\Specialite;
use App\Models\Systeme;
use App\Models\User;
use App\Services\AnneeScolaire;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Tableau de bord Surveillance Générale : bilan du jour + stats disciplinaires, scopés au périmètre. */
class SurveillanceTest extends TestCase
{
    use RefreshDatabase;

    private int $seq = 0;

    private function actingAsBackoffice(?Accreditation $acc = null): void
    {
        $user = User::factory()->create($acc ? ['accreditation_id' => $acc->id] : []);
        $this->withToken($user->createToken('backoffice')->plainTextToken);
    }

    /** Monte une classe complète (spécialité/section, EDT) ; renvoie [classe, edt]. */
    private function classeAvecEdt(?Section $section = null, string $cycle = 'Premier cycle'): array
    {
        $s = ++$this->seq;
        $spec = Specialite::create(['code' => "SP$s", 'nom' => "Spé $s", 'cycle' => $cycle, 'section_id' => $section?->id]);
        $classe = Classe::create(['nom' => "Cl$s", 'code' => "CL$s", 'niveau' => 'Seconde', 'specialite_id' => $spec->id, 'effectif' => 30]);
        $disc = Discipline::create(['nom' => "Mat$s", 'code' => "MA$s"]);
        $ens = Enseignant::factory()->create();
        $edt = EmploiDuTemps::create([
            'enseignant_id' => $ens->id, 'classe_id' => $classe->id, 'discipline_id' => $disc->id,
            'jour' => 1, 'heure_debut' => '08:00', 'heure_fin' => '09:00',
        ]);

        return [$classe, $edt];
    }

    private function inscrit(Classe $classe): Inscription
    {
        $s = ++$this->seq;
        $eleve = Eleve::create(['matricule_national' => "M$s", 'nom' => "Nom$s", 'prenoms' => 'Test']);

        return Inscription::create(['eleve_id' => $eleve->id, 'classe_id' => $classe->id, 'annee_scolaire' => AnneeScolaire::courante()]);
    }

    private function appel(Inscription $insc, EmploiDuTemps $edt, string $statut, string $date, int $trimestre = 1): void
    {
        AppelEleve::create([
            'inscription_id' => $insc->id, 'emploi_du_temps_id' => $edt->id, 'date' => $date,
            'annee_scolaire' => AnneeScolaire::courante(), 'trimestre' => $trimestre, 'statut' => $statut,
        ]);
    }

    public function test_bilan_du_jour_est_scope_au_perimetre(): void
    {
        $today = now()->toDateString();
        [$classeIn, $edtIn] = $this->classeAvecEdt();
        [$classeOut, $edtOut] = $this->classeAvecEdt();

        $this->appel($this->inscrit($classeIn), $edtIn, 'absent', $today);
        $this->appel($this->inscrit($classeIn), $edtIn, 'retard', $today);
        // Hors périmètre : ne doit pas apparaître.
        $this->appel($this->inscrit($classeOut), $edtOut, 'absent', $today);

        $sg = Accreditation::create(['label' => 'Surveillant secteur']);
        $sg->classes()->attach($classeIn->id);
        $this->actingAsBackoffice($sg);

        $this->getJson('/api/surveillance/journee')
            ->assertOk()
            ->assertJsonPath('compteurs.absents', 1)
            ->assertJsonPath('compteurs.retards', 1)
            ->assertJsonPath('compteurs.renvois', 0)
            ->assertJsonCount(1, 'absents');
    }

    public function test_acces_total_voit_toutes_les_classes(): void
    {
        $today = now()->toDateString();
        [$c1, $e1] = $this->classeAvecEdt();
        [$c2, $e2] = $this->classeAvecEdt();
        $this->appel($this->inscrit($c1), $e1, 'absent', $today);
        $this->appel($this->inscrit($c2), $e2, 'absent', $today);

        $this->actingAsBackoffice(Accreditation::create(['label' => 'Direction', 'acces_total' => true]));

        $this->getJson('/api/surveillance/journee')
            ->assertOk()
            ->assertJsonPath('compteurs.absents', 2);
    }

    public function test_stats_disciplinaires_par_cycle_suivent_le_niveau(): void
    {
        [$c1, $e1] = $this->classeAvecEdt();
        [$c2, $e2] = $this->classeAvecEdt();
        [$c3] = $this->classeAvecEdt();
        [$c4] = $this->classeAvecEdt();
        $c1->update(['niveau' => '1ère année']);
        $c2->update(['niveau' => '4ème année']);
        $c3->update(['niveau' => 'Terminale']);
        $c4->update(['niveau' => null]);

        $today = now()->toDateString();
        $i1 = $this->inscrit($c1);
        $this->appel($i1, $e1, 'absent', $today);
        $this->appel($this->inscrit($c2), $e2, 'absent', $today);
        $this->inscrit($c3);
        $this->inscrit($c3)->update(['actif' => false]);
        $this->inscrit($c3)->update(['annee_scolaire' => '2001-2002']);
        AbsenceEleve::create(['inscription_id' => $i1->id, 'annee_scolaire' => AnneeScolaire::courante(), 'trimestre' => 1, 'sanctions' => 'Avertissement']);

        $this->actingAsBackoffice(Accreditation::create(['label' => 'Direction', 'acces_total' => true]));

        $groupes = collect($this->getJson('/api/surveillance/disciplinaire?dimension=cycle&trimestre=1')
            ->assertOk()->assertJsonCount(3, 'groupes')->json('groupes'))->keyBy('libelle');

        // Deux niveaux du même cycle se cumulent en une seule ligne.
        $this->assertSame(2, $groupes['Cycle 1']['absences']);
        $this->assertSame(1, $groupes['Cycle 1']['sanctions']);
        // Effectif = inscrits actifs de l'année, pas le champ saisi (30) : ni
        // l'inscription désactivée ni celle d'une autre année ne comptent.
        $this->assertSame(2, $groupes['Cycle 1']['effectif']);
        $this->assertSame(1, $groupes['Cycle 2']['effectif']);
        $this->assertSame(0, $groupes['Non rattaché']['effectif']);
    }

    public function test_un_perimetre_sans_classe_ne_voit_rien(): void
    {
        [$classe, $edt] = $this->classeAvecEdt();
        $this->appel($this->inscrit($classe), $edt, 'absent', now()->toDateString());

        $vide = Specialite::create(['code' => 'VIDE', 'nom' => 'Sans classe']);
        $acc = Accreditation::create(['label' => 'Animateur']);
        $acc->specialites()->attach($vide->id);
        $this->actingAsBackoffice($acc);

        $this->getJson('/api/surveillance/disciplinaire?dimension=classe&trimestre=1')
            ->assertOk()->assertJsonCount(0, 'groupes');
    }

    public function test_stats_disciplinaires_par_section(): void
    {
        $systeme = Systeme::create(['code' => 'ESTP-FRANC', 'abbreviation' => 'ETF', 'nom' => 'Technique', 'actif' => true]);
        $section = Section::create(['systeme_id' => $systeme->id, 'code' => 'IND', 'nom' => 'Industriel']);
        [$classe, $edt] = $this->classeAvecEdt($section);

        $iAbs = $this->inscrit($classe);
        $iRet = $this->inscrit($classe);
        // Un absent et un retard sur le trimestre 1.
        $this->appel($iAbs, $edt, 'absent', now()->toDateString(), 1);
        $this->appel($iRet, $edt, 'retard', now()->toDateString(), 1);
        // Une sanction au trimestre.
        AbsenceEleve::create(['inscription_id' => $iAbs->id, 'annee_scolaire' => AnneeScolaire::courante(), 'trimestre' => 1, 'sanctions' => 'Avertissement']);

        $this->actingAsBackoffice(Accreditation::create(['label' => 'Direction', 'acces_total' => true]));

        $this->getJson('/api/surveillance/disciplinaire?dimension=section&trimestre=1')
            ->assertOk()
            ->assertJsonPath('dimension', 'section')
            ->assertJsonPath('groupes.0.libelle', 'Industriel')
            ->assertJsonPath('groupes.0.absences', 1)
            ->assertJsonPath('groupes.0.retards', 1)
            ->assertJsonPath('groupes.0.sanctions', 1)
            ->assertJsonPath('groupes.0.effectif', 2);
    }

    public function test_un_enseignant_ne_peut_pas_ouvrir_le_dashboard_sg(): void
    {
        $enseignant = Enseignant::factory()->create();
        $this->withToken($enseignant->createToken('mobile')->plainTextToken);

        $this->getJson('/api/surveillance/journee')->assertForbidden();
        $this->getJson('/api/surveillance/disciplinaire')->assertForbidden();
    }
}
