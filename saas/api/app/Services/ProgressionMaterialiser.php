<?php

namespace App\Services;

use App\Models\Classe;
use App\Models\Programme;
use App\Models\ProgrammeOfficiel;
use App\Models\ProgressionLecon;
use Illuminate\Support\Facades\DB;

/**
 * Matérialise le référentiel officiel en projection par classe
 * (programmes + progression_lecons), pour que l'app enseignant, les stats et la
 * fiche de progression continuent de fonctionner sans changement tout en
 * supprimant la ressaisie des titres : ceux-ci viennent désormais de l'officiel.
 *
 * Migration douce : une ligne de classe déjà présente au même `ordre` est
 * adoptée (on y pose `lecon_officielle_id` et on rafraîchit les champs depuis
 * l'officiel) plutôt que recréée — les leçons réalisées (lecons_realisees, qui
 * pointent sur progression_lecon_id) restent ainsi valides.
 */
class ProgressionMaterialiser
{
    /**
     * Projette l'officiel sur toutes les classes du tenant qui enseignent une
     * discipline dotée d'un référentiel applicable.
     *
     * @return array{classes: int, lecons: int}
     */
    public function pourTenant(?string $annee = null): array
    {
        $annee ??= AnneeScolaire::courante();

        // Couples (classe, discipline) réellement enseignés : emploi du temps
        // (là où l'enseignant coche) ∪ matières de la classe (classe_discipline).
        $paires = DB::table('emploi_du_temps')
            ->select('classe_id', 'discipline_id')->distinct()
            ->union(DB::table('classe_discipline')->select('classe_id', 'discipline_id')->distinct())
            ->get();

        $classes = Classe::all()->keyBy('id');
        $classesTouchees = 0;
        $leconsPosees = 0;

        foreach ($paires as $paire) {
            $classe = $classes->get($paire->classe_id);
            if (! $classe) {
                continue;
            }
            $officiel = ProgrammeOfficiel::pourClasse($classe, (int) $paire->discipline_id, $annee);
            if (! $officiel) {
                continue;
            }
            $leconsPosees += $this->projeter($classe, (int) $paire->discipline_id, $annee, $officiel);
            $classesTouchees++;
        }

        return ['classes' => $classesTouchees, 'lecons' => $leconsPosees];
    }

    /**
     * Projette un référentiel officiel sur une classe/discipline/année donnée et
     * renvoie le programme de classe (créé ou mis à jour), ou null si aucun
     * référentiel n'est applicable.
     */
    public function pourClasse(Classe $classe, int $disciplineId, ?string $annee = null): ?Programme
    {
        $annee ??= AnneeScolaire::courante();
        $officiel = ProgrammeOfficiel::pourClasse($classe, $disciplineId, $annee);
        if (! $officiel) {
            return null;
        }
        $this->projeter($classe, $disciplineId, $annee, $officiel);

        return Programme::where([
            'classe_id' => $classe->id,
            'discipline_id' => $disciplineId,
            'annee_scolaire' => $annee,
        ])->first();
    }

    /**
     * Cœur de la projection d'un référentiel sur une classe. Renvoie le nombre
     * de leçons officielles projetées.
     */
    private function projeter(Classe $classe, int $disciplineId, string $annee, ProgrammeOfficiel $officiel): int
    {
        return DB::transaction(function () use ($classe, $disciplineId, $annee, $officiel) {
            $programme = Programme::updateOrCreate(
                ['classe_id' => $classe->id, 'discipline_id' => $disciplineId, 'annee_scolaire' => $annee],
                ['programme_officiel_id' => $officiel->id, 'nb_seances_prevues' => 0]
            );

            $officiel->loadMissing('lecons');
            $idsConserves = [];

            foreach ($officiel->lecons as $lecon) {
                $ligne = ProgressionLecon::updateOrCreate(
                    ['programme_id' => $programme->id, 'ordre' => $lecon->ordre],
                    [
                        'lecon_officielle_id' => $lecon->id,
                        'trimestre' => $lecon->trimestre,
                        'semaine_numero' => $lecon->semaine_numero,
                        'periode' => $lecon->periode,
                        'unite_apprentissage' => $lecon->unite_apprentissage,
                        'unite_enseignement' => $lecon->unite_enseignement,
                        'theorique' => $lecon->theorique,
                        'pratique' => $lecon->pratique,
                        'duree' => $lecon->duree,
                        'digitalisee' => $lecon->digitalisee,
                    ]
                );
                $idsConserves[] = $ligne->id;
            }

            // Purge des anciennes lignes issues d'un référentiel (donc portant un
            // lien officiel) qui ne figurent plus dans l'officiel. Les lignes
            // saisies à la main (lecon_officielle_id null) ne sont jamais touchées.
            ProgressionLecon::where('programme_id', $programme->id)
                ->whereNotNull('lecon_officielle_id')
                ->whereNotIn('id', $idsConserves ?: [0])
                ->delete();

            $programme->update(['nb_seances_prevues' => $programme->lecons()->count()]);

            return $officiel->lecons->count();
        });
    }
}
