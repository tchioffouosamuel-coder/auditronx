<?php

namespace Tests\Feature;

use App\Models\Central\Etablissement;
use App\Models\Central\Facture;
use App\Models\Central\Plan;
use App\Models\Central\PlatformUser;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class CentralAdministrationTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): PlatformUser
    {
        $admin = PlatformUser::create([
            'name' => 'Admin Auditron',
            'email' => 'admin@auditron.com',
            'password' => 'strong-pass-123',
            'role' => PlatformUser::ROLE_SUPER_ADMIN,
        ]);
        Sanctum::actingAs($admin);

        return $admin;
    }

    public function test_le_super_admin_peut_creer_un_compte_auditron_avec_un_mot_de_passe_initial_unique(): void
    {
        $this->admin();

        $response = $this->postJson('/api/central/utilisateurs', [
            'name' => 'Awa Support',
            'email' => 'awa@auditron.com',
            'role' => PlatformUser::ROLE_SUPPORT,
        ])->assertCreated();

        $password = $response->json('password_initial');
        $this->assertNotEmpty($password);
        $this->assertTrue(Hash::check($password, PlatformUser::where('email', 'awa@auditron.com')->firstOrFail()->password));
        $this->assertArrayNotHasKey('password', $response->json('data'));
    }

    public function test_le_formulaire_douverture_recoit_les_conventions_de_lhebergeur(): void
    {
        $this->admin();

        config([
            'auditron.tenant.prefixe_base' => 'u133979320_',
            'auditron.tenant.prefixe_utilisateur' => 'u133979320_',
            'auditron.provisioning.cree_la_base' => false,
        ]);

        $this->getJson('/api/central/etablissements/hebergement')
            ->assertOk()
            ->assertJson([
                'prefixe_base' => 'u133979320_',
                'prefixe_utilisateur' => 'u133979320_',
                'cree_la_base' => false,
            ]);
    }

    public function test_louverture_enregistre_la_base_et_le_compte_mysql_saisis(): void
    {
        $this->admin();

        $this->postJson('/api/central/etablissements', [
            'code' => 'LTN',
            'nom' => 'Lycée Technique de Ngaoundal',
            'db_name' => 'u133979320_ltn',
            'db_username' => 'u133979320_ltn',
            'db_password' => 'mot-de-passe-hebergeur',
            'provisionner' => false,
        ])->assertCreated();

        $etablissement = Etablissement::where('code', 'LTN')->firstOrFail();

        $this->assertSame('u133979320_ltn', $etablissement->db_name);
        $this->assertSame([
            'username' => 'u133979320_ltn',
            'password' => 'mot-de-passe-hebergeur',
        ], $etablissement->surchargesConnexion());
    }

    public function test_le_support_ne_peut_pas_administrer_les_comptes_auditron(): void
    {
        Sanctum::actingAs(PlatformUser::create([
            'name' => 'Support',
            'email' => 'support@auditron.com',
            'password' => 'strong-pass-123',
            'role' => PlatformUser::ROLE_SUPPORT,
        ]));

        $this->getJson('/api/central/utilisateurs')->assertForbidden();
    }

    public function test_le_dernier_super_admin_actif_ne_peut_pas_etre_retrograde_ou_desactive(): void
    {
        $admin = $this->admin();

        $this->putJson("/api/central/utilisateurs/{$admin->id}", ['role' => PlatformUser::ROLE_SUPPORT])
            ->assertUnprocessable();
        $this->putJson("/api/central/utilisateurs/{$admin->id}", ['actif' => false])
            ->assertUnprocessable();
    }

    public function test_la_fiche_etablissement_peut_etre_modifiee_par_un_super_admin(): void
    {
        $this->admin();

        $this->putJson('/api/central/etablissements/' . Etablissement::firstOrFail()->id, [
            'contact_email' => 'direction@example.cm',
            'couleur_primaire' => '#0F766E',
        ])->assertOk();

        $this->assertDatabaseHas('etablissements', [
            'code' => $this->codeEtablissement,
            'contact_email' => 'direction@example.cm',
            'couleur_primaire' => '#0F766E',
        ], 'central');
    }

    public function test_le_super_admin_configure_l_assistant_par_etablissement_et_par_compte(): void
    {
        $this->admin();
        $compte = User::factory()->create();
        $etablissement = Etablissement::where('code', $this->codeEtablissement)->firstOrFail();
        $url = "/api/central/etablissements/{$etablissement->id}/assistant";
        $limites = [
            'caracteres_fichier' => 20000,
            'xlsx_lignes' => 500,
            'xlsx_colonnes' => 30,
            'xlsx_feuilles' => 5,
            'fichiers_max' => 5,
            'fichier_max_kb' => 6144,
        ];

        $this->getJson($url)
            ->assertOk()
            ->assertJsonPath('actif', false)
            ->assertJsonPath('comptes_autorises', []);

        $reponse = $this->putJson($url, [
            'actif' => true,
            'comptes_autorises' => [$compte->id],
            'limites' => $limites,
        ]);
        $this->assertSame(200, $reponse->status(), $reponse->getContent());
        $reponse
            ->assertJsonPath('actif', true)
            ->assertJsonPath('comptes_autorises.0', $compte->id)
            ->assertJsonPath('limites.fichiers_max', 5);

        $enregistre = $etablissement->fresh();
        $this->assertTrue($enregistre->assistant_actif);
        $this->assertSame([$compte->id], $enregistre->assistant_user_ids);
        $this->assertSame($limites, $enregistre->limitesAssistant());
        $this->assertArrayNotHasKey('assistant_user_ids', $this->getJson("/api/central/etablissements/{$etablissement->id}")->json('data'));
    }

    public function test_une_facture_peut_etre_annulee_et_telechargee_en_pdf(): void
    {
        $this->admin();
        $facture = Facture::create([
            'etablissement_id' => Etablissement::firstOrFail()->id,
            'numero' => '2026-0001',
            'montant' => 25000,
            'devise' => 'XAF',
            'emise_le' => now()->toDateString(),
            'statut' => Facture::STATUT_EMISE,
        ]);

        $this->get("/api/central/factures/{$facture->id}/pdf")
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');

        $this->postJson("/api/central/factures/{$facture->id}/annule")
            ->assertOk()
            ->assertJsonPath('data.statut', Facture::STATUT_ANNULEE);
    }

    public function test_une_facture_payee_ne_peut_pas_etre_annulee(): void
    {
        $this->admin();
        $facture = Facture::create([
            'etablissement_id' => Etablissement::firstOrFail()->id,
            'numero' => '2026-0002',
            'montant' => 25000,
            'devise' => 'XAF',
            'emise_le' => now()->toDateString(),
            'payee_le' => now()->toDateString(),
            'statut' => Facture::STATUT_PAYEE,
        ]);

        $this->postJson("/api/central/factures/{$facture->id}/annule")->assertUnprocessable();
    }

    public function test_une_facture_est_emise_avec_plusieurs_lignes_et_le_total_est_calcule(): void
    {
        $this->admin();

        $response = $this->postJson('/api/central/factures', [
            'etablissement_id' => Etablissement::firstOrFail()->id,
            'lignes' => [
                ['libelle' => 'Abonnement — Plan Essentiel', 'montant' => 15000],
                ['libelle' => 'Bornes supplémentaires (x2)', 'montant' => 5000],
            ],
        ])->assertCreated();

        $facture = $response->json('data');
        $this->assertEquals(20000, $facture['montant']);
        $this->assertCount(2, $facture['lignes']);

        $this->assertDatabaseHas('facture_lignes', [
            'facture_id' => $facture['id'],
            'libelle' => 'Abonnement — Plan Essentiel',
            'montant' => 15000,
        ], 'central');

        $this->get("/api/central/factures/{$facture['id']}/pdf")
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');
    }

    public function test_les_indicateurs_historiques_du_tableau_de_bord_sont_exposes(): void
    {
        $this->admin();
        cache()->forget('plateforme:usage');
        cache()->forget('plateforme:historique-activite');

        $response = $this->getJson('/api/central/tableau-de-bord')->assertOk();

        $this->assertCount(6, $response->json('historique'));
        $this->assertArrayHasKey('pointages', $response->json('historique.5'));
        $this->assertArrayHasKey('factures_payees', $response->json('historique.5'));
        $this->assertArrayHasKey('etablissements_ouverts', $response->json('historique.5'));
    }
}
