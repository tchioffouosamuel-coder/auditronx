<?php

namespace Tests\Feature;

use App\Models\Accreditation;
use App\Models\Module;
use App\Models\Specialite;
use App\Models\User;
use App\Tenancy\TenantManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Copie des modules d'une spécialité de LTM vers d'autres établissements.
 * Réservée au tenant LTM et à l'accréditation 1.
 */
class CopieModulesTest extends TestCase
{
    use RefreshDatabase;

    // Le tenant courant est LTM : c'est la condition de la fonctionnalité.
    protected string $codeEtablissement = 'LTM';

    /**
     * Un compte porteur de l'accréditation d'id 1 — celle que la copie exige.
     * Elle existe déjà : la migration des accréditations techniques la seed.
     */
    private function direction(): User
    {
        $this->assertNotNull(Accreditation::find(1), 'accréditation 1 attendue');

        $user = User::factory()->create(['accreditation_id' => 1]);
        $this->withToken($user->createToken('backoffice')->plainTextToken);

        return $user;
    }

    private function specialiteAvecModules(): Specialite
    {
        $specialite = Specialite::create(['code' => 'F4', 'nom' => 'Génie civil']);
        Module::create([
            'specialite_id' => $specialite->id, 'niveau' => 'Seconde', 'code' => 'C1',
            'intitule' => 'Béton', 'bloc' => Module::BLOC_COMPETENCES_PARTICULIERES, 'credit' => 4,
        ]);
        Module::create([
            'specialite_id' => $specialite->id, 'niveau' => 'Seconde', 'code' => 'C2',
            'intitule' => 'Topographie', 'bloc' => Module::BLOC_COMPETENCES_PARTICULIERES, 'credit' => 3,
        ]);

        return $specialite;
    }

    public function test_copie_la_specialite_et_ses_modules_dans_la_cible(): void
    {
        // La cible d'abord : etablissementSupplementaire purge la connexion,
        // ce qui annulerait la transaction RefreshDatabase et perdrait des
        // données créées avant. Les données du tenant principal se créent donc
        // après la bascule (même ordre que MultiEtablissementTest).
        $cible = $this->etablissementSupplementaire('CIBLE');
        $specialite = $this->specialiteAvecModules();
        $this->direction();

        $this->postJson("/api/specialites/{$specialite->id}/copier-modules", [
            'etablissements' => ['CIBLE'],
        ])->assertOk()->assertJsonPath('resultats.0.crees', 2);

        // La cible porte désormais la spécialité et ses deux modules.
        app(TenantManager::class)->execute($cible, function () {
            $specialite = Specialite::where('code', 'F4')->firstOrFail();
            $this->assertSame(2, Module::where('specialite_id', $specialite->id)->count());
            $this->assertSame('Béton', Module::where('code', 'C1')->value('intitule'));
        });
    }

    public function test_la_fusion_met_a_jour_sans_ecraser(): void
    {
        $cible = $this->etablissementSupplementaire('CIBLE');

        // La cible a déjà la spécialité, un C1 au vieil intitulé et un module
        // qui lui est propre.
        app(TenantManager::class)->execute($cible, function () {
            $spe = Specialite::create(['code' => 'F4', 'nom' => 'Génie civil']);
            Module::create([
                'specialite_id' => $spe->id, 'niveau' => 'Seconde', 'code' => 'C1',
                'intitule' => 'ANCIEN', 'bloc' => Module::BLOC_COMPETENCES_PARTICULIERES,
            ]);
            Module::create([
                'specialite_id' => $spe->id, 'niveau' => 'Seconde', 'code' => 'LOCAL',
                'intitule' => 'Propre à la cible', 'bloc' => Module::BLOC_COMPETENCES_PARTICULIERES,
            ]);
        });

        // Données du tenant principal après toutes les bascules (cf. test 1).
        $specialite = $this->specialiteAvecModules();
        $this->direction();
        $this->postJson("/api/specialites/{$specialite->id}/copier-modules", [
            'etablissements' => ['CIBLE'],
        ])->assertOk()
            ->assertJsonPath('resultats.0.crees', 1)        // C2 ajouté
            ->assertJsonPath('resultats.0.mis_a_jour', 1);  // C1 mis à jour

        app(TenantManager::class)->execute($cible, function () {
            $this->assertSame('Béton', Module::where('code', 'C1')->value('intitule'));
            $this->assertNotNull(Module::where('code', 'C2')->first());
            // Le module propre à la cible n'a pas été supprimé.
            $this->assertNotNull(Module::where('code', 'LOCAL')->first());
        });
    }

    public function test_une_accreditation_autre_que_1_est_refusee(): void
    {
        $autre = Accreditation::create(['label' => 'Censeur', 'groupe' => 'Sciences']);
        $this->assertNotSame(1, $autre->id);
        $user = User::factory()->create(['accreditation_id' => $autre->id]);
        $this->withToken($user->createToken('backoffice')->plainTextToken);

        $specialite = $this->specialiteAvecModules();

        $this->postJson("/api/specialites/{$specialite->id}/copier-modules", [
            'etablissements' => ['CIBLE'],
        ])->assertForbidden();
    }
}
