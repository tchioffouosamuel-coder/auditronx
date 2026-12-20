<?php

namespace Tests\Feature;

use App\Models\Device;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Suppression définitive d'un appareil (bornes relais, page Appareils) :
 * distincte de la révocation, elle efface la fiche et retire ses tokens. La
 * variante groupée et les gardes techniques sont vérifiées ici.
 */
class DeviceSuppressionTest extends TestCase
{
    use RefreshDatabase;

    private function actingAsTechnique(): void
    {
        $this->withToken($this->userTechnique()->createToken('tech')->plainTextToken);
    }

    private function borne(string $uuid): Device
    {
        return Device::create([
            'device_uuid' => $uuid,
            'device_type' => 'relay_gateway',
            'activated_at' => now(),
        ]);
    }

    public function test_suppression_unitaire_efface_la_fiche_et_ses_tokens(): void
    {
        $this->actingAsTechnique();
        $device = $this->borne('borne-01');
        $device->createToken('borne-01');

        $this->deleteJson("/api/devices/{$device->id}")->assertNoContent();

        $this->assertDatabaseMissing('devices', ['id' => $device->id]);
        // Le token de la borne ne survit pas à sa fiche.
        $this->assertDatabaseMissing('personal_access_tokens', [
            'tokenable_type' => Device::class,
            'tokenable_id' => $device->id,
        ]);
    }

    public function test_suppression_groupee(): void
    {
        $this->actingAsTechnique();
        $a = $this->borne('borne-a');
        $b = $this->borne('borne-b');
        $c = $this->borne('borne-c');

        $this->postJson('/api/devices/bulk-delete', ['ids' => [$a->id, $b->id]])
            ->assertOk()
            ->assertJsonPath('supprimes', 2);

        $this->assertDatabaseMissing('devices', ['id' => $a->id]);
        $this->assertDatabaseHas('devices', ['id' => $c->id]);
    }

    public function test_suppression_sans_droit_technique_refusee(): void
    {
        // Un compte d'administration sans accréditation technique est refusé.
        $this->withToken(User::factory()->create()->createToken('backoffice')->plainTextToken);
        $device = $this->borne('borne-02');

        $this->deleteJson("/api/devices/{$device->id}")->assertForbidden();
        $this->postJson('/api/devices/bulk-delete', ['ids' => [$device->id]])->assertForbidden();

        $this->assertDatabaseHas('devices', ['id' => $device->id]);
    }
}
