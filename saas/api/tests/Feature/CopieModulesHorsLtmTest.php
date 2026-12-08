<?php

namespace Tests\Feature;

use App\Models\Accreditation;
use App\Models\Module;
use App\Models\Specialite;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Le tenant courant est « TEST », pas LTM : la copie des modules doit être
 * refusée même à la Direction (accréditation 1).
 */
class CopieModulesHorsLtmTest extends TestCase
{
    use RefreshDatabase;

    public function test_un_autre_etablissement_que_ltm_ne_peut_pas_copier(): void
    {
        // L'accréditation 1 existe (seedée par la migration) : même elle est
        // refusée hors de LTM.
        $user = User::factory()->create(['accreditation_id' => 1]);
        $this->withToken($user->createToken('backoffice')->plainTextToken);

        $specialite = Specialite::create(['code' => 'F4', 'nom' => 'Génie civil']);
        Module::create([
            'specialite_id' => $specialite->id, 'niveau' => 'Seconde', 'code' => 'C1',
            'intitule' => 'Béton', 'bloc' => Module::BLOC_COMPETENCES_PARTICULIERES,
        ]);

        $this->postJson("/api/specialites/{$specialite->id}/copier-modules", [
            'etablissements' => ['CIBLE'],
        ])->assertForbidden();

        $this->getJson('/api/specialites/etablissements-cibles')->assertForbidden();
    }
}
