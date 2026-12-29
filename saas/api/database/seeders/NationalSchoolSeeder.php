<?php

namespace Database\Seeders;

use App\Models\Central\NationalSchool;
use Illuminate\Database\Seeder;

/**
 * Charge la table centrale `national_schools` à partir d'un export HTML brut
 * de la liste déroulante des établissements du registre national.
 *
 * Pourquoi analyser le HTML plutôt qu'un tableau PHP figé : la liste source
 * (~5 000 entrées) change au rythme des campagnes ministérielles et contient
 * parfois des codes en double (même école exportée deux fois). On la ré-exporte
 * dans `database/seeders/data/national_schools_options.html` et on rejoue le
 * seeder — pas de ressaisie, pas de faute de frappe sur un code que d'autres
 * données référencent.
 *
 * Écrit toujours dans la base **centrale** (via le modèle NationalSchool), quel
 * que soit le contexte de connexion courant. À lancer explicitement :
 * `php artisan db:seed --class=NationalSchoolSeeder`.
 */
class NationalSchoolSeeder extends Seeder
{
    public function run(): void
    {
        $chemin = database_path('seeders/data/national_schools_options.html');

        if (! is_file($chemin)) {
            $this->command?->warn("Fichier de données introuvable : {$chemin}");

            return;
        }

        $brut = file_get_contents($chemin);

        // Capture : <option value="CODE">Nom</option>
        preg_match_all(
            '/<option\s+value="([^"]*)"\s*>([^<]*)<\/option>/iu',
            $brut,
            $correspondances,
            PREG_SET_ORDER,
        );

        $ecoles = [];

        foreach ($correspondances as $ligne) {
            $code = trim(html_entity_decode($ligne[1], ENT_QUOTES | ENT_HTML5));
            $nom = trim(html_entity_decode($ligne[2], ENT_QUOTES | ENT_HTML5));

            if ($code === '' || $nom === '') {
                continue;
            }

            // Un code en double dans la source : on garde la première occurrence.
            if (! isset($ecoles[$code])) {
                $ecoles[$code] = [
                    'code' => $code,
                    'name' => $nom,
                    'created_at' => now(),
                    'updated_at' => now(),
                ];
            }
        }

        if ($ecoles === []) {
            $this->command?->warn('Aucune entrée <option> trouvée dans le fichier de données.');

            return;
        }

        foreach (array_chunk(array_values($ecoles), 500) as $lot) {
            NationalSchool::upsert($lot, ['code'], ['name', 'updated_at']);
        }

        $this->command?->info(count($ecoles).' établissements du registre national chargés.');
    }
}
