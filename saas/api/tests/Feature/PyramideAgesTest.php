<?php

namespace Tests\Feature;

use App\Models\Classe;
use App\Models\Eleve;
use App\Models\Inscription;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PyramideAgesTest extends TestCase
{
    use RefreshDatabase;

    private Classe $classe;

    protected function setUp(): void
    {
        parent::setUp();
        $this->classe = Classe::create(['nom' => '1A COME', 'code' => '1A_COME', 'niveau' => '1ère année']);
        $this->withToken(User::factory()->create()->createToken('backoffice')->plainTextToken);
    }

    private function inscrire(string $nom, ?string $sexe, ?string $naissance, bool $actif = true, string $annee = '2025/2026'): void
    {
        $eleve = Eleve::create(['matricule_national' => $nom, 'nom' => $nom, 'sexe' => $sexe, 'date_naissance' => $naissance]);
        Inscription::create([
            'eleve_id' => $eleve->id, 'classe_id' => $this->classe->id, 'annee_scolaire' => $annee, 'actif' => $actif,
        ]);
    }

    public function test_compte_par_age_a_la_rentree_et_par_sexe(): void
    {
        // Même année de naissance, donc même âge, quel que soit le mois.
        $this->inscrire('A', 'M', '2010-01-02');
        $this->inscrire('B', 'M', '2010-12-30');
        $this->inscrire('C', 'F', '2010-06-15');
        $this->inscrire('D', 'F', '2011-06-15');
        $this->inscrire('PARTI', 'F', '2011-06-15', actif: false);
        $this->inscrire('AUTRE ANNEE', 'F', '2011-06-15', annee: '2024/2025');

        $this->getJson('/api/eleves/pyramide-ages?annee=2025/2026')->assertOk()
            ->assertJsonPath('comptes', [
                ['classe_id' => $this->classe->id, 'age' => 15, 'garcons' => 2, 'filles' => 1],
                ['classe_id' => $this->classe->id, 'age' => 14, 'garcons' => 0, 'filles' => 1],
            ])
            ->assertJsonCount(0, 'a_verifier');
    }

    public function test_les_fiches_inexploitables_sont_signalees_et_non_comptees(): void
    {
        $this->inscrire('SANS DATE', 'M', null);
        $this->inscrire('AN NEUF', 'M', '0009-05-01');
        $this->inscrire('NE CETTE ANNEE', 'F', '2025-05-01');
        $this->inscrire('SANS SEXE', null, '2010-05-01');

        $reponse = $this->getJson('/api/eleves/pyramide-ages?annee=2025/2026')->assertOk()->assertJsonCount(0, 'comptes');

        $this->assertSame([
            'SANS DATE' => 'Date de naissance manquante',
            'AN NEUF' => 'Date de naissance incohérente',
            'NE CETTE ANNEE' => 'Date de naissance incohérente',
            'SANS SEXE' => 'Sexe non renseigné',
        ], array_column($reponse->json('a_verifier'), 'motif', 'nom_complet'));
    }
}
