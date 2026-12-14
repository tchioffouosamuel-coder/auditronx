<?php

namespace Tests\Feature;

use App\Models\Accreditation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Les réglages généraux (Configuration) sont réservés à la Direction (accès
 * total) : une accréditation à périmètre restreint peut les **lire** — des
 * écrans de saisie en ont besoin (barème, trimestres…) — mais pas les
 * **modifier**.
 */
class ConfigurationAccesTest extends TestCase
{
    use RefreshDatabase;

    private function connecter(?Accreditation $accreditation): User
    {
        $user = User::factory()->create(['accreditation_id' => $accreditation?->id]);
        $this->withToken($user->createToken('backoffice')->plainTextToken);

        return $user;
    }

    public function test_un_role_restreint_lit_mais_ne_modifie_pas_les_reglages(): void
    {
        $restreint = Accreditation::create(['label' => 'Censeur Sciences', 'groupe' => 'Sciences']);
        $this->connecter($restreint);

        // Lecture : ouverte.
        $this->getJson('/api/parametres/bareme-apc')->assertOk();

        // Écriture : refusée (le garde passe avant la validation).
        $this->putJson('/api/parametres/bareme-apc', ['seuil_reussite' => 60])->assertForbidden();
        $this->putJson('/api/parametres/trimestres', ['ouverts' => [1]])->assertForbidden();
        $this->putJson('/api/parametres/sanctions-absences', ['echelle' => []])->assertForbidden();
        $this->putJson('/api/parametres/distinctions', ['tableau_honneur' => 60, 'encouragements' => 70, 'felicitations' => 80])->assertForbidden();
        $this->putJson('/api/parametres/grille-horaire', ['duree_periode_minutes' => 55])->assertForbidden();
        $this->putJson('/api/parametres/horaires-administratifs', ['jours' => [1], 'heure_debut' => '08:00', 'heure_fin' => '15:00'])->assertForbidden();

        // Emplois du temps spéciaux : lus et écrits depuis la seule page de
        // Configuration, donc entièrement réservés à la Direction.
        $this->getJson('/api/emplois-speciaux')->assertForbidden();
        $this->postJson('/api/emplois-speciaux', [])->assertForbidden();
    }

    public function test_un_surveillant_general_exclu_de_ladministration_est_aussi_refuse(): void
    {
        // Périmètre total sur le personnel enseignant, mais exclu de
        // l'administration : ce n'est pas la Direction.
        $surveillant = Accreditation::create(['label' => 'Surveillant général', 'groupe' => '*', 'exclut_administration' => true]);
        $this->connecter($surveillant);

        $this->putJson('/api/parametres/sanctions-absences', ['echelle' => []])->assertForbidden();
    }

    public function test_la_direction_modifie_les_reglages(): void
    {
        // Sans accréditation = accès total (la Direction).
        $this->connecter(null);

        $this->putJson('/api/parametres/sanctions-absences', [
            'echelle' => [['min' => 8, 'max' => 15, 'libelle' => 'Avertissement']],
        ])->assertOk();
    }
}
