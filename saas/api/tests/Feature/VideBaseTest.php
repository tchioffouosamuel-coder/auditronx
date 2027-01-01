<?php

namespace Tests\Feature;

use App\Models\Accreditation;
use App\Models\Classe;
use App\Models\ClasseModule;
use App\Models\Eleve;
use App\Models\Enseignant;
use App\Models\Fonction;
use App\Models\Inscription;
use App\Models\Module;
use App\Models\Parametre;
use App\Models\Specialite;
use App\Models\Systeme;
use App\Models\User;
use App\Services\VideurEtablissement;
use App\Tenancy\TenantManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * « Vider » la base d'un établissement : l'opérationnel part, la structure et
 * les comptes restent.
 */
class VideBaseTest extends TestCase
{
    use RefreshDatabase;

    public function test_vide_l_operationnel_et_conserve_structure_et_comptes(): void
    {
        $cible = $this->etablissementSupplementaire('CIBLE');

        app(TenantManager::class)->execute($cible, function () {
            $spe = Specialite::create(['code' => 'F4', 'nom' => 'Génie civil', 'actif' => true]);
            $cl = Classe::create(['code' => 'TLE', 'nom' => 'Tle', 'specialite_id' => $spe->id, 'systeme_notation' => 'apc']);
            $mod = Module::create(['specialite_id' => $spe->id, 'niveau' => 'Tle', 'code' => 'M1', 'intitule' => 'Béton', 'bloc' => Module::BLOC_COMPETENCES_PARTICULIERES]);
            Systeme::create(['code' => 'ETF', 'abbreviation' => 'ETF', 'nom' => 'Technique', 'nb_cycles' => 2, 'nb_niveaux' => 7, 'actif' => true, 'ordre' => 1]);
            Fonction::create(['nom' => 'Professeur']);
            $acc = Accreditation::create(['label' => 'Direction', 'groupe' => '*', 'acces_total' => true]);
            Parametre::create(['cle' => 'annee_scolaire', 'valeur' => '2026-2027']);

            $ens = Enseignant::factory()->create();
            // Références enseignant sur des tables CONSERVÉES : doivent passer à null.
            ClasseModule::create(['classe_id' => $cl->id, 'module_id' => $mod->id, 'enseignant_id' => $ens->id]);
            User::factory()->create(['accreditation_id' => $acc->id, 'enseignant_id' => $ens->id]);

            // Opérationnel à effacer.
            $el = Eleve::create(['nom' => 'ELEVE', 'matricule_national' => 'MX-1']);
            Inscription::create(['eleve_id' => $el->id, 'classe_id' => $cl->id, 'annee_scolaire' => '2026-2027', 'statut' => Inscription::STATUT_REGULIER]);
        });

        app(VideurEtablissement::class)->vider($cible, [
            'emplois' => true, 'appareils' => true, 'audit' => true, 'personnel' => true,
        ]);

        app(TenantManager::class)->execute($cible, function () {
            // Opérationnel + personnel effacés.
            $this->assertSame(0, Eleve::count());
            $this->assertSame(0, Inscription::count());
            $this->assertSame(0, Enseignant::count());

            // Structure, comptes et config conservés.
            $this->assertGreaterThan(0, Systeme::count());
            $this->assertGreaterThan(0, Specialite::count());
            $this->assertGreaterThan(0, Classe::count());
            $this->assertGreaterThan(0, Module::count());
            $this->assertGreaterThan(0, Fonction::count());
            $this->assertGreaterThan(0, Accreditation::count());
            $this->assertSame('2026-2027', Parametre::where('cle', 'annee_scolaire')->value('valeur'));

            // Les comptes restent, et leurs liens vers le personnel effacé sont dénoués.
            $user = User::firstOrFail();
            $this->assertNull($user->enseignant_id);
            $this->assertNull(ClasseModule::firstOrFail()->enseignant_id);
        });
    }

    public function test_sans_option_le_personnel_est_conserve(): void
    {
        $cible = $this->etablissementSupplementaire('CIBLE');

        app(TenantManager::class)->execute($cible, function () {
            Enseignant::factory()->create();
            $el = Eleve::create(['nom' => 'X', 'matricule_national' => 'MX-2']);
            // (pas d'inscription nécessaire)
            $el->save();
        });

        // Options vides : seul le scolaire part, le personnel reste.
        app(TenantManager::class)->execute($cible, fn () => \App\Models\AssistantConversation::create([
            'user_id' => User::factory()->create()->id, 'titre' => 'Notes de NGONO',
        ])->messages()->create(['role' => 'utilisateur', 'contenu' => 'Notes de NGONO ?']));

        app(VideurEtablissement::class)->vider($cible, []);

        app(TenantManager::class)->execute($cible, function () {
            $this->assertSame(0, Eleve::count(), 'élèves effacés');
            $this->assertSame(0, \App\Models\AssistantConversation::count(), 'conversations effacées');
            $this->assertSame(0, \App\Models\AssistantMessage::count());
            $this->assertSame(1, Enseignant::count(), 'personnel conservé sans l’option');
        });
    }
}
