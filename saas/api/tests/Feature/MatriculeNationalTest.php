<?php

namespace Tests\Feature;

use App\Models\Eleve;
use App\Models\User;
use App\Services\MatriculeNational;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Recherche du matricule national au registre (§bulletins APC).
 *
 * Le matricule national vient du ministère : il se recopie, il ne se devine
 * pas. Les tests épinglent les trois propriétés qui font la différence entre
 * une aide à la saisie et un piège : la recherche est bornée à
 * l'établissement réglé, elle ne décide jamais à la place de l'utilisateur
 * (elle propose, la fiche élève enregistre), et un registre injoignable
 * n'empêche pas d'enregistrer un élève.
 */
class MatriculeNationalTest extends TestCase
{
    use RefreshDatabase;

    /** Une page du registre telle qu'elle revient, balisage approximatif compris. */
    private function pageRegistre(): string
    {
        return <<<'HTML'
            <html><body>
            <div class="results">
              <div class="result-item">
                <div class="profile-info">
                  <div class="title">LYCEE TECHNIQUE DE MEIGANGA</div>
                  <div class="subtitle">NGONO Marie Claire</div>
                </div>
                <span class="student-class">2nde F4-BA</span>
                <span class="student-year">2008-03-14</span>
                <div class="gender"><p>Féminin</p></div>
                <span class="actual-matricule">21M0123456</span>
              </div>
              <div class="result-item">
                <div class="profile-info">
                  <div class="title">LYCEE TECHNIQUE DE MEIGANGA</div>
                  <div class="subtitle">NGONO Marie Josée</div>
                </div>
                <span class="student-class">1re F4-BA</span>
                <span class="student-year">2007-11-02</span>
                <div class="gender"><p>Féminin</p></div>
                <span class="actual-matricule">20M0654321</span>
              </div>
              <div class="result-item">
                <div class="profile-info">
                  <div class="title">LYCEE TECHNIQUE DE MEIGANGA</div>
                  <div class="subtitle">NGONO Sans Matricule</div>
                </div>
                <span class="actual-matricule"></span>
              </div>
            </div>
            </body></html>
            HTML;
    }

    protected function setUp(): void
    {
        parent::setUp();

        // Le service met ses réponses en cache : sans purge, un test verrait
        // la réponse feinte du précédent.
        Cache::flush();
    }

    private function actingAsBackoffice(): User
    {
        $user = User::factory()->create();
        $this->withToken($user->createToken('backoffice')->plainTextToken);

        return $user;
    }

    public function test_le_code_de_letablissement_se_regle_et_se_relit(): void
    {
        $this->actingAsBackoffice();

        $this->getJson('/api/matricule-national/parametres')
            ->assertOk()
            ->assertJson(['code_etablissement' => '']);

        $this->putJson('/api/matricule-national/parametres', ['code_etablissement' => ' 0123456789 '])
            ->assertOk()
            // Rogné : un espace collé au code ne se voit pas à l'écran et
            // renverrait une recherche vide sans rien expliquer.
            ->assertJson(['code_etablissement' => '0123456789']);

        $this->getJson('/api/matricule-national/parametres')
            ->assertOk()
            ->assertJson(['code_etablissement' => '0123456789']);
    }

    public function test_la_recherche_interroge_le_registre_avec_le_code_de_letablissement(): void
    {
        $this->actingAsBackoffice();
        app(MatriculeNational::class)->definirCodeEtablissement('0123456789');

        Http::fake([
            '*' => Http::response($this->pageRegistre()),
        ]);

        $reponse = $this->getJson('/api/matricule-national/recherche?nom=NGONO+Marie')
            ->assertOk()
            // La ligne sans matricule est écartée : c'est la valeur qu'on
            // vient chercher.
            ->assertJsonCount(2, 'resultats')
            ->assertJsonPath('resultats.0.matricule_national', '21M0123456')
            ->assertJsonPath('resultats.0.nom_complet', 'NGONO Marie Claire')
            ->assertJsonPath('resultats.0.classe', '2nde F4-BA')
            ->assertJsonPath('resultats.0.date_naissance', '2008-03-14')
            ->assertJsonPath('resultats.0.sexe', 'Féminin')
            ->assertJsonPath('resultats.1.matricule_national', '20M0654321');

        // Deux homonymes remontent : c'est bien l'utilisateur qui tranche,
        // le service ne choisit pas pour lui.
        $this->assertCount(2, $reponse->json('resultats'));

        Http::assertSent(function ($request) {
            return str_contains($request->url(), 'school_code=0123456789')
                && str_contains(urldecode($request->url()), 'student_name=NGONO Marie');
        });
    }

    public function test_sans_code_detablissement_la_recherche_le_dit_au_lieu_de_repondre_a_vide(): void
    {
        $this->actingAsBackoffice();
        Http::fake();

        $this->getJson('/api/matricule-national/recherche?nom=NGONO')
            ->assertStatus(422);

        // Pas de code, pas de requête sortante : une recherche nationale
        // ramènerait les homonymes de tout le pays.
        Http::assertNothingSent();
    }

    public function test_un_registre_injoignable_ne_bloque_pas_la_saisie(): void
    {
        $this->actingAsBackoffice();
        app(MatriculeNational::class)->definirCodeEtablissement('0123456789');

        Http::fake(['*' => Http::response('', 503)]);

        $this->getJson('/api/matricule-national/recherche?nom=NGONO')
            ->assertOk()
            ->assertJson(['resultats' => []]);

        // Et le matricule reste saisissable à la main sur la fiche élève.
        $this->postJson('/api/eleves', [
            'matricule' => 'LTM-0001',
            'matricule_national' => '21M0123456',
            'nom' => 'NGONO',
            'prenoms' => 'Marie Claire',
        ])->assertCreated();

        $this->assertSame('21M0123456', Eleve::firstWhere('matricule', 'LTM-0001')->matricule_national);
    }

    public function test_la_recherche_est_reservee_au_backoffice(): void
    {
        $this->getJson('/api/matricule-national/recherche?nom=NGONO')->assertUnauthorized();
    }
}
