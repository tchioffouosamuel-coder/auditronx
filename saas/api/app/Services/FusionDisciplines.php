<?php

namespace App\Services;

use App\Models\Discipline;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Fusion de deux matières saisies en double (« E.P.S » et « E.P.S (Sport) »).
 *
 * Tout ce qui est rattaché à la matière absorbée passe à la matière conservée
 * AVANT sa suppression : presque toutes ses clés étrangères sont en cascade, la
 * supprimer d'abord emporterait cours, notes et leçons.
 *
 * Dans une classe qui suit les deux matières, un seul rattachement survit :
 * celui qui porte des notes, avec son coefficient et son enseignant. Si un même
 * élève a deux notes différentes à la même séquence, rien ne permet de choisir :
 * la fusion est refusée.
 */
class FusionDisciplines
{
    /** @return array<string, mixed> Ce que ferait la fusion, sans rien écrire. */
    public static function analyser(Discipline $conservee, Discipline $absorbee): array
    {
        $communes = self::classesCommunes($conservee, $absorbee);

        return [
            'cours' => DB::table('emploi_du_temps')->where('discipline_id', $absorbee->id)->count(),
            'classes' => DB::table('classe_discipline')->where('discipline_id', $absorbee->id)->count(),
            'notes' => DB::table('notes_disciplines')
                ->whereIn('classe_discipline_id', DB::table('classe_discipline')->where('discipline_id', $absorbee->id)->select('id'))
                ->whereNotNull('note')->count(),
            'programmes' => DB::table('programmes')->where('discipline_id', $absorbee->id)->count(),
            'classes_communes' => $communes->map(fn (array $c) => [
                'classe' => $c['classe'],
                'coefficient' => (float) $c['garde']->coefficient,
                'coefficient_retire' => (float) $c['retire']->coefficient,
            ])->values()->all(),
            'conflits' => $communes->where('conflits', '>', 0)
                ->map(fn (array $c) => ['classe' => $c['classe'], 'notes' => $c['conflits']])->values()->all(),
        ];
    }

    public static function fusionner(Discipline $conservee, Discipline $absorbee): void
    {
        if ($conservee->is($absorbee)) {
            throw ValidationException::withMessages(['absorbee_id' => ['Choisissez deux matières différentes.']]);
        }

        DB::transaction(function () use ($conservee, $absorbee) {
            // Verrou : deux fusions croisées simultanées supprimeraient les deux.
            Discipline::whereIn('id', [$conservee->id, $absorbee->id])->orderBy('id')->lockForUpdate()->get();

            $communes = self::classesCommunes($conservee, $absorbee);
            $enConflit = $communes->where('conflits', '>', 0)->pluck('classe');
            if ($enConflit->isNotEmpty()) {
                throw ValidationException::withMessages(['absorbee_id' => [
                    'Fusion refusée : des élèves ont deux notes différentes à la même séquence dans '
                        .$enConflit->implode(', ').'. Corrigez ces notes d’abord.',
                ]]);
            }

            foreach ($communes as $commune) {
                self::reunirClasse($commune['garde'], $commune['retire']);
            }
            // Les identifiants des rattachements restants ne changent pas : notes
            // et bulletins figés, qui pointent dessus, restent valables.
            self::deplacer('classe_discipline', $conservee, $absorbee);
            self::deplacer('bulletin_classique_lignes', $conservee, $absorbee);
            self::deplacer('emploi_du_temps', $conservee, $absorbee);
            self::deplacer('modules', $conservee, $absorbee);

            self::reunirProgrammes(
                $conservee, $absorbee, 'programmes_officiels', ['specialite_id', 'niveau', 'annee_scolaire'],
                'lecons_officielles', 'programme_officiel_id',
                function (int $ancienne, int $nouvelle) {
                    DB::table('progression_lecons')->where('lecon_officielle_id', $ancienne)->update(['lecon_officielle_id' => $nouvelle]);
                },
                function (int $ancien, int $nouveau) {
                    DB::table('programmes')->where('programme_officiel_id', $ancien)->update(['programme_officiel_id' => $nouveau]);
                },
            );
            self::reunirProgrammes(
                $conservee, $absorbee, 'programmes', ['classe_id', 'annee_scolaire'],
                'progression_lecons', 'programme_id',
                fn (int $ancienne, int $nouvelle) => self::deplacerRealisations($ancienne, $nouvelle),
            );

            $conservee->specialites()->syncWithoutDetaching($absorbee->specialites()->pluck('specialites.id')->all());

            $absorbee->delete();
        });
    }

    private static function deplacer(string $table, Discipline $vers, Discipline $depuis): void
    {
        DB::table($table)->where('discipline_id', $depuis->id)->update(['discipline_id' => $vers->id]);
    }

    /**
     * Classes qui suivent les deux matières : le rattachement gardé, celui
     * retiré, et le nombre de notes contradictoires.
     */
    private static function classesCommunes(Discipline $conservee, Discipline $absorbee): Collection
    {
        $de = fn (Discipline $d) => DB::table('classe_discipline as cd')
            ->join('classes as c', 'c.id', '=', 'cd.classe_id')
            ->where('cd.discipline_id', $d->id)
            ->orderBy('c.nom')
            ->get(['cd.*', 'c.nom as classe'])
            ->keyBy('classe_id');
        $aDesNotes = fn (object $cd) => DB::table('notes_disciplines')
            ->where('classe_discipline_id', $cd->id)->whereNotNull('note')->exists();

        $absorbees = $de($absorbee);

        return $de($conservee)->intersectByKeys($absorbees)->map(function (object $a, int $classeId) use ($absorbees, $aDesNotes) {
            $b = $absorbees[$classeId];
            [$garde, $retire] = ! $aDesNotes($a) && $aDesNotes($b) ? [$b, $a] : [$a, $b];

            return [
                'classe' => $a->classe,
                'garde' => $garde,
                'retire' => $retire,
                'conflits' => self::notesEnDouble($garde->id, $retire->id)
                    ->whereNotNull('g.note')->whereNotNull('r.note')->whereColumn('g.note', '!=', 'r.note')->count(),
            ];
        });
    }

    /** Notes des deux rattachements pour le même élève, trimestre et séquence. */
    private static function notesEnDouble(int $gardeId, int $retireId): Builder
    {
        return DB::table('notes_disciplines as g')
            ->join('notes_disciplines as r', fn ($j) => $j
                ->on('r.inscription_id', '=', 'g.inscription_id')
                ->on('r.trimestre', '=', 'g.trimestre')
                ->on('r.sequence', '=', 'g.sequence'))
            ->where('g.classe_discipline_id', $gardeId)
            ->where('r.classe_discipline_id', $retireId);
    }

    private static function reunirClasse(object $garde, object $retire): void
    {
        // Restent des notes identiques, ou une case vide face à une note : on
        // écarte la case vide, à défaut le doublon du rattachement retiré.
        foreach (self::notesEnDouble($garde->id, $retire->id)->get(['g.id as garde', 'r.id as retire', 'g.note']) as $paire) {
            DB::table('notes_disciplines')->where('id', $paire->note === null ? $paire->garde : $paire->retire)->delete();
        }

        foreach (['notes_disciplines', 'bulletin_classique_lignes'] as $table) {
            DB::table($table)->where('classe_discipline_id', $retire->id)->update(['classe_discipline_id' => $garde->id]);
        }
        if ($garde->enseignant_id === null && $retire->enseignant_id !== null) {
            DB::table('classe_discipline')->where('id', $garde->id)->update(['enseignant_id' => $retire->enseignant_id]);
        }

        DB::table('classe_discipline')->where('id', $retire->id)->delete();
    }

    /**
     * Déplace les programmes. Quand la matière conservée en a déjà un pour la
     * même clé, les leçons s'y ajoutent ; celles de même titre au même
     * trimestre n'en font qu'une.
     */
    private static function reunirProgrammes(
        Discipline $conservee,
        Discipline $absorbee,
        string $table,
        array $cle,
        string $tableLecons,
        string $colonne,
        callable $remplacerLecon,
        ?callable $remplacerProgramme = null,
    ): void {
        foreach (DB::table($table)->where('discipline_id', $absorbee->id)->get() as $programme) {
            $existant = DB::table($table)->where('discipline_id', $conservee->id)
                ->where(array_intersect_key((array) $programme, array_flip($cle)))
                ->first();

            if (! $existant) {
                DB::table($table)->where('id', $programme->id)->update(['discipline_id' => $conservee->id]);

                continue;
            }

            $identite = fn (object $l) => $l->trimestre.'|'.mb_strtolower(trim($l->unite_enseignement));
            $presentes = DB::table($tableLecons)->where($colonne, $existant->id)->orderBy('ordre')->get();
            // Un titre peut revenir (« Évaluation ») : chaque occurrence ne sert qu'une fois.
            $parTitre = $presentes->groupBy($identite);
            $ordre = (int) $presentes->max('ordre');

            foreach (DB::table($tableLecons)->where($colonne, $programme->id)->orderBy('ordre')->get() as $lecon) {
                if ($meme = $parTitre->get($identite($lecon))?->shift()) {
                    $remplacerLecon($lecon->id, $meme->id);
                    DB::table($tableLecons)->where('id', $lecon->id)->delete();
                } else {
                    DB::table($tableLecons)->where('id', $lecon->id)->update([$colonne => $existant->id, 'ordre' => ++$ordre]);
                }
            }

            DB::table($table)->where('id', $existant->id)->update([
                'nb_seances_prevues' => max($existant->nb_seances_prevues, $programme->nb_seances_prevues),
            ]);
            if ($remplacerProgramme) {
                $remplacerProgramme($programme->id, $existant->id);
            }
            DB::table($table)->where('id', $programme->id)->delete();
        }
    }

    /** Une même leçon faite au même cours le même jour ne compte qu'une fois. */
    private static function deplacerRealisations(int $ancienne, int $nouvelle): void
    {
        foreach (DB::table('lecons_realisees')->where('progression_lecon_id', $ancienne)->get() as $faite) {
            $deja = DB::table('lecons_realisees')->where('progression_lecon_id', $nouvelle)
                ->where('emploi_du_temps_id', $faite->emploi_du_temps_id)->where('date', $faite->date)->first();

            if (! $deja) {
                DB::table('lecons_realisees')->where('id', $faite->id)->update(['progression_lecon_id' => $nouvelle]);

                continue;
            }
            if ($faite->achevee && ! $deja->achevee) {
                DB::table('lecons_realisees')->where('id', $deja->id)->update(['achevee' => true]);
            }
            DB::table('lecons_realisees')->where('id', $faite->id)->delete();
        }
    }
}
