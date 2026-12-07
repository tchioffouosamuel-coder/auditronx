<?php

namespace Tests\Feature;

use App\Models\Accreditation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Les détails techniques (appareils, bornes, points QR, firmwares, WiFi des
 * bornes) sont réservés à l'accréditation « Conception » (acces_technique).
 * Un admin à accès total (Direction) n'y a PAS droit : c'est la décision
 * produit, ce test la fige.
 */
class AccesTechniqueTest extends TestCase
{
    use RefreshDatabase;

    private function direction(): User
    {
        $accreditation = Accreditation::create([
            'label' => 'Direction',
            'groupe' => '*',
            'niveau' => null,
            'exclut_administration' => false,
            'acces_technique' => false,
        ]);

        return User::factory()->create(['accreditation_id' => $accreditation->id]);
    }

    public function test_la_direction_sans_droit_technique_est_refusee(): void
    {
        $this->actingAs($this->direction());

        $this->getJson('/api/devices')->assertForbidden();
        $this->getJson('/api/firmwares')->assertForbidden();
        $this->getJson('/api/access-points')->assertForbidden();
        $this->getJson('/api/qr-points')->assertForbidden();
        $this->getJson('/api/parametres/reseaux-borne')->assertForbidden();
    }

    public function test_la_conception_accede_aux_routes_techniques(): void
    {
        $this->actingAs($this->userTechnique());

        $this->getJson('/api/devices')->assertOk();
        $this->getJson('/api/firmwares')->assertOk();
        $this->getJson('/api/access-points')->assertOk();
        $this->getJson('/api/qr-points')->assertOk();
        $this->getJson('/api/parametres/reseaux-borne')->assertOk();
    }

    public function test_un_compte_sans_accreditation_est_refuse(): void
    {
        // L'absence de drapeau ferme l'accès : pas de droit technique par défaut.
        $this->actingAs(User::factory()->create());

        $this->getJson('/api/devices')->assertForbidden();
        $this->getJson('/api/firmwares')->assertForbidden();
    }
}
