<?php

namespace Tests\Feature;

use App\Models\CertificatScolarite;
use App\Models\Classe;
use App\Models\Eleve;
use App\Models\Enseignant;
use App\Models\Inscription;
use App\Models\User;
use App\Services\AnneeScolaire;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CertificatScolariteTest extends TestCase
{
    use RefreshDatabase;

    private Classe $classe;

    protected function setUp(): void
    {
        parent::setUp();
        $this->classe = Classe::create(['nom' => '1A COME', 'code' => '1A_COME', 'niveau' => '1ère année']);
        $this->withToken(User::factory()->create()->createToken('backoffice')->plainTextToken);
    }

    private function inscrire(string $matricule, ?string $annee = null, bool $actif = true): Inscription
    {
        $eleve = Eleve::create(['matricule_national' => $matricule, 'nom' => "Nom {$matricule}", 'sexe' => Eleve::SEXE_FEMININ]);

        return Inscription::create([
            'eleve_id' => $eleve->id,
            'classe_id' => $this->classe->id,
            'annee_scolaire' => $annee ?? AnneeScolaire::courante(),
            'actif' => $actif,
        ]);
    }

    private function delivrer(Inscription ...$inscriptions)
    {
        return $this->postJson('/api/certificats-scolarite', [
            'inscription_ids' => array_map(fn ($i) => $i->id, $inscriptions),
            'delivre_le' => '2026-12-29',
        ]);
    }

    public function test_les_numeros_se_suivent_dans_l_ordre_recu(): void
    {
        [$a, $b, $c] = [$this->inscrire('A'), $this->inscrire('B'), $this->inscrire('C')];

        $this->delivrer($b, $a)->assertOk()->assertJsonPath('certificats.0.eleve.nom_complet', 'Nom B');
        $this->delivrer($c)->assertOk();

        $this->assertSame(
            [$b->id => 1, $a->id => 2, $c->id => 3],
            CertificatScolarite::orderBy('numero')->pluck('numero', 'inscription_id')->all(),
        );
        $annee = str_replace('/', '-', AnneeScolaire::courante());
        $this->assertStringEndsWith("-CS-{$annee}-0001", CertificatScolarite::firstWhere('numero', 1)->reference);
    }

    public function test_reimprimer_garde_le_numero(): void
    {
        $a = $this->inscrire('A');
        $reference = $this->delivrer($a)->json('certificats.0.reference');

        $this->delivrer($a)->assertOk()->assertJsonPath('certificats.0.reference', $reference);

        $this->assertSame(1, CertificatScolarite::count());
        $this->assertSame(2, CertificatScolarite::first()->impressions);
    }

    public function test_la_numerotation_repart_a_un_chaque_annee(): void
    {
        $this->delivrer($this->inscrire('A', '2024/2025'))->assertOk();
        $this->delivrer($this->inscrire('B', '2025/2026'))->assertOk();

        $this->assertSame([1, 1], CertificatScolarite::pluck('numero')->all());
        $this->getJson('/api/certificats-scolarite?annee=2024/2025')->assertOk()
            ->assertJsonCount(1)->assertJsonPath('0.nom_complet', 'Nom A');
    }

    public function test_une_inscription_inactive_bloque_tout_le_lot(): void
    {
        $this->delivrer($this->inscrire('A'), $this->inscrire('B', actif: false))->assertUnprocessable();

        $this->assertSame(0, CertificatScolarite::count());
    }

    public function test_le_registre_survit_a_la_suppression_de_l_eleve(): void
    {
        $a = $this->inscrire('A');
        $this->delivrer($a)->assertOk();
        $a->eleve->delete();

        $this->getJson('/api/certificats-scolarite')->assertOk()
            ->assertJsonPath('0.nom_complet', 'Nom A')->assertJsonPath('0.inscription_id', null);
        // Le numéro libéré n'est jamais réattribué.
        $this->delivrer($this->inscrire('B'))->assertOk();
        $this->assertSame(2, CertificatScolarite::max('numero'));
    }

    public function test_un_enseignant_ne_delivre_pas_de_certificat(): void
    {
        $a = $this->inscrire('A');
        $this->withToken(Enseignant::factory()->create()->createToken('mobile')->plainTextToken);

        $this->delivrer($a)->assertForbidden();
    }

    public function test_le_nom_du_chef_d_etablissement_se_configure(): void
    {
        $this->putJson('/api/parametres/entete-etablissement', ['chef_etablissement' => 'M. ESSAI Paul'])->assertOk();

        $this->getJson('/api/parametres/entete-etablissement')->assertOk()
            ->assertJsonPath('chef_etablissement', 'M. ESSAI Paul');
    }
}
