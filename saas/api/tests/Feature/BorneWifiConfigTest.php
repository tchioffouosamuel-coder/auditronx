<?php

namespace Tests\Feature;

use App\Models\BorneWifiConfig;
use App\Models\Device;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BorneWifiConfigTest extends TestCase
{
    use RefreshDatabase;

    private function reseaux(array $actifs): array
    {
        return array_pad($actifs, 5, ['ssid' => '', 'mot_de_passe' => '']);
    }

    public function test_le_backoffice_enregistre_les_reseaux_sans_relire_les_secrets(): void
    {
        $admin = User::factory()->create();
        $this->withToken($admin->createToken('backoffice')->plainTextToken);

        $this->putJson('/api/parametres/reseaux-borne', [
            'reseaux' => $this->reseaux([
                ['ssid' => 'Reseau principal', 'mot_de_passe' => 'motdepasse123'],
                ['ssid' => 'Reseau secours', 'mot_de_passe' => 'autremotdepasse'],
            ]),
        ])->assertOk()
            ->assertJsonPath('reseaux.0.ssid', 'Reseau principal')
            ->assertJsonPath('reseaux.0.mot_de_passe_configure', true)
            ->assertJsonMissingPath('reseaux.0.mot_de_passe');

        $stored = BorneWifiConfig::query()->firstOrFail();
        $this->assertStringNotContainsString('motdepasse123', $stored->getRawOriginal('reseaux'));
        $this->assertSame('motdepasse123', $stored->reseaux[0]['mot_de_passe']);

        $this->getJson('/api/parametres/reseaux-borne')
            ->assertOk()
            ->assertJsonPath('reseaux.1.ssid', 'Reseau secours')
            ->assertJsonMissingPath('reseaux.1.mot_de_passe');
    }

    public function test_le_mot_de_passe_est_conserve_si_le_ssid_reste_inchange(): void
    {
        $config = BorneWifiConfig::query()->create([
            'reseaux' => [
                0 => ['ssid' => 'Reseau principal', 'mot_de_passe' => 'motdepasse123'],
            ],
        ]);
        $admin = User::factory()->create();
        $this->withToken($admin->createToken('backoffice')->plainTextToken);

        $this->putJson('/api/parametres/reseaux-borne', [
            'reseaux' => $this->reseaux([
                ['ssid' => 'Reseau principal', 'mot_de_passe' => ''],
            ]),
        ])->assertOk();

        $this->assertSame('motdepasse123', $config->fresh()->reseaux[0]['mot_de_passe']);
    }

    public function test_un_relais_authentifie_recupere_les_secrets_pour_actualiser_ses_reseaux(): void
    {
        BorneWifiConfig::query()->create([
            'reseaux' => [
                0 => ['ssid' => 'Reseau principal', 'mot_de_passe' => 'motdepasse123'],
                2 => ['ssid' => 'Reseau secours', 'mot_de_passe' => 'autremotdepasse'],
            ],
        ]);
        $relay = Device::factory()->create([
            'device_type' => 'relay_gateway',
            'teacher_id' => null,
        ]);
        $this->withToken($relay->createToken('esp32')->plainTextToken);

        $this->getJson('/api/relay/wifi-config')
            ->assertOk()
            ->assertJsonPath('reseaux.0.ssid', 'Reseau principal')
            ->assertJsonPath('reseaux.0.mot_de_passe', 'motdepasse123')
            ->assertJsonPath('reseaux.1.ssid', 'Reseau secours')
            ->assertJsonPath('reseaux.1.mot_de_passe', 'autremotdepasse');
    }

    public function test_un_device_non_relais_ne_peut_pas_lire_la_configuration_wifi(): void
    {
        $device = Device::factory()->create([
            'device_type' => 'mobile',
            'teacher_id' => null,
        ]);
        $this->withToken($device->createToken('mobile')->plainTextToken);

        $this->getJson('/api/relay/wifi-config')->assertForbidden();
    }

    public function test_la_configuration_serveur_est_reservee_au_backoffice(): void
    {
        $this->getJson('/api/parametres/reseaux-borne')->assertUnauthorized();

        $enseignant = \App\Models\Enseignant::factory()->create();
        $this->withToken($enseignant->createToken('mobile')->plainTextToken)
            ->getJson('/api/parametres/reseaux-borne')
            ->assertForbidden();
    }

    public function test_le_serveur_refuse_une_configuration_sans_reseau(): void
    {
        $admin = User::factory()->create();
        $this->withToken($admin->createToken('backoffice')->plainTextToken);

        $this->putJson('/api/parametres/reseaux-borne', [
            'reseaux' => $this->reseaux([]),
        ])->assertUnprocessable()
            ->assertJsonValidationErrors('reseaux');
    }
}
