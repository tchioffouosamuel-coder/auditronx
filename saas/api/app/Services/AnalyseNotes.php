<?php

namespace App\Services;

use App\Models\Classe;
use App\Models\ClasseDiscipline;
use App\Models\ClasseModule;
use App\Models\Inscription;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Croisement libre des notes : regrouper par enseignant, matière, classe, sexe,
 * élève, séquence… avec moyenne et taux de réussite pour chaque groupe.
 *
 * Deux mesures :
 *  - `notes` : chaque note d'un élève dans une matière compte pour une ;
 *  - `moyennes_generales` : chaque élève compte une fois, sur sa moyenne
 *    pondérée (mêmes poids que MoyennesEleves).
 *
 * Tout est ramené sur /20. Une note de trimestre est la moyenne des séquences ;
 * on ne descend à la séquence que si elle est demandée (système classique seul).
 */
class AnalyseNotes
{
    public const DIMENSIONS = [
        'enseignant', 'matiere', 'classe', 'niveau', 'cycle', 'section', 'specialite', 'systeme',
        'sexe', 'statut', 'eleve', 'trimestre', 'sequence',
    ];

    public const TRIS = ['taux_reussite', 'moyenne', 'nombre', 'ecart_type', 'libelle'];

    /** Sans objet pour une moyenne générale, qui mêle toutes les matières. */
    private const PAR_MATIERE = ['enseignant', 'matiere'];

    private const LIMITE = 50;

    /**
     * @param  array<int, string>  $dimensions
     * @param  array<string, mixed>  $filtres  trimestre, sequence, classe_id, enseignant_id, matiere, eleve, niveau, sexe, systeme
     * @param  array{mesure?: string, tri?: string, ordre?: string, limite?: int, minimum?: int}  $options
     * @param  array<int, int>|null  $classeIds  périmètre, null = toutes les classes
     * @return array<string, mixed>
     */
    public static function calculer(string $annee, array $dimensions, array $filtres, array $options, ?array $classeIds): array
    {
        $generales = ($options['mesure'] ?? 'notes') === 'moyennes_generales';
        $parSequence = ! empty($filtres['sequence']) || in_array('sequence', $dimensions, true);

        $classes = Classe::with('specialiteApc.section')
            ->when($classeIds !== null, fn ($q) => $q->whereIn('id', $classeIds))
            ->when($filtres['classe_id'] ?? null, fn ($q, $v) => $q->whereKey($v))
            ->when($filtres['systeme'] ?? null, fn ($q, $v) => $q->where('systeme_notation', $v))
            ->get()
            ->when($filtres['niveau'] ?? null, fn (Collection $c, string $v) => $c->filter(
                fn (Classe $classe) => self::contient($classe->niveau, $v)))
            ->keyBy('id');

        $inscriptions = Inscription::with('eleve:id,nom,prenoms,sexe')
            ->where('annee_scolaire', $annee)->where('actif', true)
            ->whereIn('classe_id', $classes->keys())
            ->get(['id', 'eleve_id', 'classe_id', 'statut'])->keyBy('id');

        // Élèves visés. Leurs classes restent chargées en entier : il faut tous
        // les camarades pour un rang ou une moyenne de classe.
        $vises = $inscriptions
            ->when($filtres['eleve'] ?? null, fn (Collection $i, string $v) => $i->filter(
                fn (Inscription $x) => self::contient($x->eleve?->nom_complet, $v)))
            ->when($filtres['sexe'] ?? null, fn (Collection $i, string $v) => $i->filter(
                fn (Inscription $x) => $x->eleve?->sexe === $v));
        if ($vises->count() < $inscriptions->count()) {
            $utiles = $vises->pluck('classe_id')->unique();
            $inscriptions = $inscriptions->whereIn('classe_id', $utiles->all());
        }

        $matieres = self::matieres($inscriptions->pluck('classe_id')->unique()->all(), $parSequence);
        $unites = self::unites($inscriptions, $matieres, $filtres, $parSequence);
        $reperes = $generales ? null : self::moyennesClasse($unites);
        if ($generales) {
            $unites = self::generales($unites, $inscriptions, $matieres);
        }

        $seuils = [
            Classe::SYSTEME_CLASSIQUE => BaremeClassique::seuilReussite(),
            Classe::SYSTEME_APC => BaremeApc::seuilReussite() * MoyennesEleves::APC_VERS_20,
        ];

        $groupes = [];
        foreach ($unites as $u) {
            if (! isset($vises[$u['inscription']])) {
                continue;
            }
            $matiere = $generales ? null : $matieres[$u['matiere']];
            if ($matiere !== null && ! self::matiereRetenue($matiere, $filtres)) {
                continue;
            }

            $inscription = $inscriptions[$u['inscription']];
            $classe = $classes[$inscription->classe_id];
            $libelles = [];
            $cle = [];
            foreach ($dimensions as $d) {
                [$id, $libelle] = self::valeur($d, $u, $inscription, $classe, $matiere);
                $cle[] = $id;
                $libelles[$d] = $libelle;
            }
            $cle = implode('|', $cle);

            $groupes[$cle] ??= ['libelles' => $libelles, 'notes' => [], 'reussites' => 0, 'eleves' => [], 'unites' => []];
            $groupes[$cle]['notes'][] = $u['note'];
            $groupes[$cle]['reussites'] += $u['note'] >= $seuils[$classe->systeme_notation] ? 1 : 0;
            $groupes[$cle]['eleves'][$inscription->eleve_id] = true;
            $groupes[$cle]['unites'][] = $u;
        }

        $minimum = $options['minimum'] ?? 1;
        $lignes = collect($groupes)
            ->filter(fn (array $g) => count($g['notes']) >= $minimum)
            ->map(fn (array $g) => self::ligne($g, $dimensions, $generales, $reperes, $matieres));

        $tri = $options['tri'] ?? 'libelle';
        $descendant = ($options['ordre'] ?? ($tri === 'libelle' ? 'asc' : 'desc')) === 'desc';
        $lignes = ($tri === 'libelle'
            ? $lignes->sortBy(fn (array $l) => Str::lower(Str::ascii(implode(' ', array_slice($l, 0, count($dimensions))))), SORT_NATURAL, $descendant)
            : $lignes->sortBy($tri, SORT_REGULAR, $descendant))->values();

        $notes = [];
        if ($parSequence && $classes->contains('systeme_notation', Classe::SYSTEME_APC)) {
            $notes[] = 'Les classes APC n’ont pas de séquences : elles sont exclues.';
        }
        if (in_array('enseignant', $dimensions, true)) {
            $notes[] = 'L’enseignant est celui attribué à la matière dans la classe, pas forcément celui qui a saisi la note.';
        }

        return [
            'annee_scolaire' => $annee,
            'mesure' => $generales ? 'moyennes générales des élèves' : 'notes par matière',
            'filtres' => array_filter($filtres, fn ($v) => $v !== null && $v !== ''),
            'note_sur' => 20,
            'seuils_reussite' => $seuils,
            'precisions' => $notes,
            'total_groupes' => $lignes->count(),
            'groupes_affiches' => min($lignes->count(), $options['limite'] ?? self::LIMITE),
            'groupes' => $lignes->take($options['limite'] ?? self::LIMITE)->all(),
        ];
    }

    /** Les dimensions et filtres par matière n'ont pas de sens sur une moyenne générale. */
    public static function incompatibles(array $dimensions, array $filtres): bool
    {
        return array_intersect(self::PAR_MATIERE, $dimensions) !== []
            || ! empty($filtres['matiere']) || ! empty($filtres['enseignant_id']);
    }

    /**
     * Matières classiques (`c…`) et modules APC (`m…`) des classes.
     *
     * @param  array<int, int>  $classeIds
     * @return array<string, array{nom: string, autre: ?string, poids: float, enseignant_id: ?int, enseignant: ?string}>
     */
    private static function matieres(array $classeIds, bool $classiqueSeul): array
    {
        $liste = [];
        $ligne = fn ($l, ?string $nom, ?string $autre, $poids) => [
            'nom' => $nom ?? 'Sans nom', 'autre' => $autre, 'poids' => max(0.5, (float) ($poids ?: 1)),
            'enseignant_id' => $l->enseignant_id, 'enseignant' => $l->enseignant?->nom,
        ];
        ClasseDiscipline::with(['discipline:id,nom', 'enseignant:id,nom'])->whereIn('classe_id', $classeIds)->get()
            ->each(function (ClasseDiscipline $l) use (&$liste, $ligne) {
                $liste["c{$l->id}"] = $ligne($l, $l->discipline?->nom, null, $l->coefficient);
            });
        if (! $classiqueSeul) {
            $disciplines = DB::table('disciplines')->pluck('nom', 'id');
            ClasseModule::with(['module:id,intitule,discipline_id', 'enseignant:id,nom'])->whereIn('classe_id', $classeIds)->get()
                ->each(function (ClasseModule $l) use (&$liste, $ligne, $disciplines) {
                    $liste["m{$l->id}"] = $ligne($l, $l->module?->intitule, $disciplines[$l->module?->discipline_id] ?? null, $l->credit);
                });
        }

        return $liste;
    }

    /**
     * Une unité = un élève, une matière, un trimestre (et une séquence si
     * demandée), note sur /20.
     *
     * @return array<int, array{inscription: int, matiere: string, trimestre: int, sequence: ?int, note: float}>
     */
    private static function unites(Collection $inscriptions, array $matieres, array $filtres, bool $parSequence): array
    {
        $unites = [];
        $lire = function (string $table, string $lien, string $note, string $prefixe, float $facteur) use (&$unites, $inscriptions, $matieres, $filtres, $parSequence) {
            $sequence = $parSequence && $prefixe === 'c';
            foreach ($inscriptions->keys()->chunk(500) as $ids) {
                DB::table($table)
                    ->whereIn('inscription_id', $ids->all())
                    ->whereNotNull($note)
                    ->when($filtres['trimestre'] ?? null, fn ($q, $v) => $q->where('trimestre', $v))
                    ->when($sequence && ! empty($filtres['sequence']), fn ($q) => $q->where('sequence', $filtres['sequence']))
                    ->groupBy('inscription_id', $lien, 'trimestre', ...($sequence ? ['sequence'] : []))
                    ->selectRaw("inscription_id, $lien as lien, trimestre, ".($sequence ? 'sequence' : 'null as sequence').", avg($note) as note")
                    ->get()
                    ->each(function ($r) use (&$unites, $matieres, $prefixe, $facteur) {
                        if (isset($matieres[$prefixe.$r->lien])) {
                            $unites[] = [
                                'inscription' => (int) $r->inscription_id, 'matiere' => $prefixe.$r->lien,
                                'trimestre' => (int) $r->trimestre, 'sequence' => $r->sequence === null ? null : (int) $r->sequence,
                                // Arrondie avant pondération, comme sur le bulletin.
                                'note' => round((float) $r->note, 2) * $facteur,
                            ];
                        }
                    });
            }
        };

        $lire('notes_disciplines', 'classe_discipline_id', 'note', 'c', 1);
        if (! $parSequence) {
            $lire('notes_modules', 'classe_module_id', 'note_finale', 'm', MoyennesEleves::APC_VERS_20);
        }

        return $unites;
    }

    /** Moyenne de la classe, par matière et période. @return array<string, float> */
    private static function moyennesClasse(array $unites): array
    {
        return collect($unites)
            ->groupBy(fn (array $u) => "{$u['matiere']}|{$u['trimestre']}|{$u['sequence']}")
            ->map(fn (Collection $g) => $g->avg('note'))->all();
    }

    /**
     * Moyennes générales pondérées, avec le rang dans la classe.
     *
     * @return array<int, array<string, mixed>>
     */
    private static function generales(array $unites, Collection $inscriptions, array $matieres): array
    {
        $cumuls = [];
        foreach ($unites as $u) {
            $cle = "{$u['inscription']}|{$u['trimestre']}|{$u['sequence']}";
            $cumuls[$cle] ??= ['inscription' => $u['inscription'], 'trimestre' => $u['trimestre'], 'sequence' => $u['sequence'], 'somme' => 0.0, 'poids' => 0.0];
            $cumuls[$cle]['somme'] += $u['note'] * $matieres[$u['matiere']]['poids'];
            $cumuls[$cle]['poids'] += $matieres[$u['matiere']]['poids'];
        }

        return collect($cumuls)
            ->map(fn (array $c) => [...$c, 'note' => $c['somme'] / $c['poids']])
            ->groupBy(fn (array $c) => $inscriptions[$c['inscription']]->classe_id."|{$c['trimestre']}|{$c['sequence']}")
            ->flatMap(function (Collection $g) {
                $rangs = CalculBulletinClassique::rangs($g->map(fn (array $c) => round($c['note'], 2))->all());

                return $g->map(fn (array $c, int $i) => [...$c, 'rang' => $rangs[$i], 'classes' => $g->count()]);
            })->all();
    }

    /**
     * Identifiant et libellé d'une unité pour une dimension : on regroupe sur
     * l'identifiant, deux homonymes ne doivent pas être confondus.
     *
     * @return array{0: string|int|null, 1: mixed}
     */
    private static function valeur(string $dimension, array $u, Inscription $i, Classe $c, ?array $matiere): array
    {
        $simple = fn ($v) => [$v, $v];

        return match ($dimension) {
            'enseignant' => [$matiere['enseignant_id'], $matiere['enseignant'] ?? 'Non attribué'],
            'matiere' => $simple($matiere['nom']),
            'classe' => [$c->id, $c->nom],
            'niveau' => $simple($c->niveau),
            'cycle' => $simple($c->cycle),
            'section' => $simple($c->specialiteApc?->section?->nom),
            'specialite' => $simple($c->specialiteApc?->nom ?? $c->specialite),
            'systeme' => $simple($c->systeme_notation),
            'sexe' => $simple($i->eleve?->sexe),
            'statut' => $simple($i->statut),
            'eleve' => [$i->eleve_id, $i->eleve?->nom_complet],
            'trimestre' => $simple($u['trimestre']),
            'sequence' => $simple($u['sequence']),
        };
    }

    /** @return array<string, mixed> */
    private static function ligne(array $g, array $dimensions, bool $generales, ?array $reperes, array $matieres): array
    {
        $n = count($g['notes']);
        $moyenne = array_sum($g['notes']) / $n;
        $ligne = [
            ...$g['libelles'],
            'moyenne' => round($moyenne, 2),
            'nombre' => $n,
            'eleves' => count($g['eleves']),
            'reussites' => $g['reussites'],
            'taux_reussite' => round($g['reussites'] / $n * 100, 1),
            'min' => round(min($g['notes']), 2),
            'max' => round(max($g['notes']), 2),
            'ecart_type' => round(sqrt(array_sum(array_map(fn ($x) => ($x - $moyenne) ** 2, $g['notes'])) / $n), 2),
        ];

        // Un élève : ses repères (rang, moyenne de la classe) plutôt que des
        // indicateurs de groupe.
        if (in_array('eleve', $dimensions, true)) {
            $unite = $g['unites'][0];
            if ($generales && $n === 1) {
                $ligne['rang'] = $unite['rang'];
                $ligne['classes'] = $unite['classes'];
            }
            if (! $generales) {
                $ligne['moyenne_classe'] = round(collect($g['unites'])
                    ->avg(fn (array $u) => $reperes["{$u['matiere']}|{$u['trimestre']}|{$u['sequence']}"]), 2);
                if (in_array('matiere', $dimensions, true)) {
                    $ligne['coefficient'] = $matieres[$unite['matiere']]['poids'];
                }
            }
            if ($n === 1) {
                unset($ligne['taux_reussite'], $ligne['min'], $ligne['max'], $ligne['ecart_type'], $ligne['eleves']);
            }
        }

        return $ligne;
    }

    private static function matiereRetenue(array $matiere, array $filtres): bool
    {
        if (! empty($filtres['enseignant_id']) && $matiere['enseignant_id'] !== (int) $filtres['enseignant_id']) {
            return false;
        }

        return empty($filtres['matiere'])
            || self::contient($matiere['nom'], $filtres['matiere'])
            || self::contient($matiere['autre'], $filtres['matiere']);
    }

    /** Tous les mots cherchés sont dans le texte, sans tenir compte des accents ni de l'ordre. */
    private static function contient(?string $texte, string $recherche): bool
    {
        return Str::containsAll(Str::lower(Str::ascii((string) $texte)), preg_split('/\s+/', trim(Str::lower(Str::ascii($recherche)))));
    }
}
