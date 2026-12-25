<?php

namespace App\Services;

use App\Models\Classe;
use App\Models\ClasseDiscipline;
use App\Models\Inscription;
use App\Models\NoteDiscipline;
use Illuminate\Support\Collection;

/**
 * Calcul des bulletins de l'ancien système (classique), sur 20.
 *
 * Pendant classique de CalculBulletin (APC), à deux différences près assumées
 * pour cette première livraison :
 * - le calcul est fait **à la volée** (il n'est pas figé en base comme l'APC) :
 *   le bulletin reflète toujours l'état courant des notes. Le gel et le conseil
 *   de classe viendront si besoin ;
 * - la moyenne générale est pondérée par **coefficient** (et non par crédit),
 *   la note d'une matière est la moyenne de ses séquences (voir BaremeClassique).
 *
 * Une période vaut un trimestre (`'1'`…) ou l'année (`'annuel'`). En annuel, la
 * moyenne d'une matière comme la moyenne générale sont la moyenne simple des
 * valeurs trimestrielles renseignées.
 */
class CalculBulletinClassique
{
    public const PERIODE_ANNUEL = 'annuel';

    /**
     * Les bulletins de toute la classe pour une période, rangs et statistiques
     * de classe compris.
     *
     * @return array<string, mixed>
     */
    public static function bulletinsClasse(Classe $classe, string $anneeScolaire, string $periode): array
    {
        $trimestres = self::trimestres($periode);

        $matieres = $classe->matieres()
            ->with(['discipline:id,code,nom', 'enseignant:id,nom'])
            ->orderBy('ordre')->orderBy('id')
            ->get();

        $inscriptions = SaisieNotes::inscriptions($classe, $anneeScolaire);

        // Toutes les notes de la classe, en une requête, indexées
        // inscription → classe_discipline → trimestre → [notes de séquence].
        $notes = self::indexNotes($matieres, $inscriptions, $trimestres);

        // 1re passe : moyennes par élève (matières + générale).
        $parInscription = [];
        foreach ($inscriptions as $inscription) {
            $parInscription[$inscription->id] = self::moyennesEleve(
                $inscription->id, $matieres, $trimestres, $notes, $periode,
            );
        }

        // 2e passe : rangs matière par matière (min / max / rang) et rang général.
        $rangsMatiere = self::rangsMatiere($matieres, $parInscription);
        $classement = self::classementGeneral($parInscription);
        $stats = self::statistiquesClasse($parInscription);

        $bulletins = $inscriptions->map(function (Inscription $inscription) use (
            $matieres, $parInscription, $rangsMatiere, $classement, $stats, $inscriptions, $periode
        ) {
            $calcul = $parInscription[$inscription->id];
            $lignes = [];
            foreach ($matieres as $matiere) {
                $moyenne = $calcul['matieres'][$matiere->id];
                $rm = $rangsMatiere[$matiere->id];
                $lignes[] = [
                    'classe_discipline_id' => $matiere->id,
                    'code' => $matiere->discipline?->code,
                    'nom' => $matiere->discipline?->nom,
                    'coefficient' => (float) $matiere->coefficient,
                    'enseignant' => $matiere->enseignant?->nom,
                    'moyenne' => $moyenne,
                    'total' => $moyenne === null ? null : BaremeClassique::arrondir($moyenne * (float) $matiere->coefficient),
                    'mention' => BaremeClassique::mention($moyenne),
                    'rang_matiere' => $rm['rangs'][$inscription->id] ?? null,
                    'min' => $rm['min'],
                    'max' => $rm['max'],
                ];
            }

            $rang = $classement['rangs'][$inscription->id] ?? null;

            return [
                'inscription_id' => $inscription->id,
                'eleve' => [
                    'matricule' => $inscription->eleve?->matricule,
                    'matricule_national' => $inscription->eleve?->matricule_national,
                    'nom_complet' => $inscription->eleve?->nom_complet,
                    'sexe' => $inscription->eleve?->sexe,
                ],
                'statut_inscription' => $inscription->statut,
                'lignes' => $lignes,
                'moyenne_generale' => $calcul['moyenne_generale'],
                'total_points' => $calcul['total_points'],
                'total_coefficients' => $calcul['total_coefficients'],
                'moyennes_trimestres' => $calcul['moyennes_trimestres'],
                'mention' => BaremeClassique::mention($calcul['moyenne_generale']),
                'decision_proposee' => $periode === self::PERIODE_ANNUEL
                    ? BaremeClassique::decisionAnnuelle($calcul['moyenne_generale'])
                    : BaremeClassique::decisionTrimestre($calcul['moyenne_generale']),
                'rang' => $rang,
                'ex_aequo' => $rang !== null && ($classement['exAequo'][$rang] ?? 0) > 1,
                'effectif' => $inscriptions->count(),
                'effectif_classe' => $classement['classes'],
                'moyenne_classe' => $stats['moyenne'],
                'moyenne_max' => $stats['max'],
                'moyenne_min' => $stats['min'],
                'effectif_reussite' => $stats['reussite'],
            ];
        })->sortBy(fn (array $b) => $b['rang'] ?? PHP_INT_MAX)->values()->all();

        return [
            'classe' => [
                'id' => $classe->id,
                'code' => $classe->code,
                'nom' => $classe->nom,
                'niveau' => $classe->niveau,
                'specialite' => $classe->specialite,
            ],
            'periode' => $periode,
            'periode_libelle' => self::libellePeriode($periode),
            'annee_scolaire' => $anneeScolaire,
            'bareme' => BaremeClassique::valeurs(),
            'effectif' => $inscriptions->count(),
            'bulletins' => $bulletins,
        ];
    }

    /**
     * Un seul élève, pour un bulletin individuel : le même format que la classe,
     * mais `bulletins` ne contient que l'élève visé (les rangs et statistiques
     * restent calculés sur toute la classe). `null` si l'élève n'y est pas.
     *
     * @return array<string, mixed>|null
     */
    public static function bulletinEleve(Classe $classe, int $inscriptionId, string $anneeScolaire, string $periode): ?array
    {
        $tout = self::bulletinsClasse($classe, $anneeScolaire, $periode);
        $bulletin = collect($tout['bulletins'])->firstWhere('inscription_id', $inscriptionId);

        if ($bulletin === null) {
            return null;
        }

        $tout['bulletins'] = [$bulletin];

        return $tout;
    }

    /** Les trimestres couverts par une période. @return array<int, int> */
    public static function trimestres(string $periode): array
    {
        if ($periode === self::PERIODE_ANNUEL) {
            return range(1, BaremeClassique::nombreTrimestres());
        }

        return [(int) $periode];
    }

    public static function libellePeriode(string $periode): string
    {
        return $periode === self::PERIODE_ANNUEL ? 'Bulletin annuel' : "Trimestre {$periode}";
    }

    /* ---------------------------------------------------------------- */
    /* Interne                                                           */
    /* ---------------------------------------------------------------- */

    /**
     * Notes indexées inscription → classe_discipline → trimestre → [valeurs].
     *
     * @param  Collection<int, ClasseDiscipline>  $matieres
     * @param  Collection<int, Inscription>  $inscriptions
     * @param  array<int, int>  $trimestres
     * @return array<int, array<int, array<int, array<int, float>>>>
     */
    private static function indexNotes(Collection $matieres, Collection $inscriptions, array $trimestres): array
    {
        $index = [];
        NoteDiscipline::query()
            ->whereIn('classe_discipline_id', $matieres->pluck('id'))
            ->whereIn('inscription_id', $inscriptions->pluck('id'))
            ->whereIn('trimestre', $trimestres)
            ->whereNotNull('note')
            ->get(['inscription_id', 'classe_discipline_id', 'trimestre', 'note'])
            ->each(function (NoteDiscipline $note) use (&$index) {
                $index[$note->inscription_id][$note->classe_discipline_id][$note->trimestre][] = (float) $note->note;
            });

        return $index;
    }

    /**
     * Moyennes d'un élève : par matière (selon la période) et générale, plus
     * les moyennes générales trimestrielles (utiles au bulletin annuel).
     *
     * @param  Collection<int, ClasseDiscipline>  $matieres
     * @param  array<int, int>  $trimestres
     * @param  array<int, mixed>  $notes
     * @return array<string, mixed>
     */
    private static function moyennesEleve(int $inscriptionId, Collection $matieres, array $trimestres, array $notes, string $periode): array
    {
        $notesEleve = $notes[$inscriptionId] ?? [];

        // Moyenne de chaque matière sur chaque trimestre couvert.
        $parMatiereTrimestre = [];
        foreach ($matieres as $matiere) {
            foreach ($trimestres as $t) {
                $parMatiereTrimestre[$matiere->id][$t] = BaremeClassique::moyenneMatiere(
                    $notesEleve[$matiere->id][$t] ?? [],
                );
            }
        }

        // Moyenne générale par trimestre (pondérée par coefficient).
        $moyennesTrimestres = [];
        foreach ($trimestres as $t) {
            $lignes = $matieres->map(fn (ClasseDiscipline $m) => [
                'moyenne' => $parMatiereTrimestre[$m->id][$t],
                'coefficient' => (float) $m->coefficient,
            ])->all();
            $moyennesTrimestres[$t] = BaremeClassique::moyenneGenerale($lignes);
        }

        // Moyenne de matière affichée : le trimestre pour une période
        // trimestrielle, la moyenne des trimestres pour l'annuel.
        $matieresMoyennes = [];
        foreach ($matieres as $matiere) {
            $matieresMoyennes[$matiere->id] = $periode === self::PERIODE_ANNUEL
                ? BaremeClassique::moyenneAnnuelle(array_values($parMatiereTrimestre[$matiere->id]))
                : $parMatiereTrimestre[$matiere->id][$trimestres[0]];
        }

        // Moyenne générale affichée + total points / coefficients (sur la
        // moyenne affichée des matières).
        if ($periode === self::PERIODE_ANNUEL) {
            $moyenneGenerale = BaremeClassique::moyenneAnnuelle(array_values($moyennesTrimestres));
        } else {
            $moyenneGenerale = $moyennesTrimestres[$trimestres[0]];
        }

        $totalPoints = 0.0;
        $totalCoefficients = 0.0;
        foreach ($matieres as $matiere) {
            $moyenne = $matieresMoyennes[$matiere->id];
            if ($moyenne === null) {
                continue;
            }
            $totalPoints += $moyenne * (float) $matiere->coefficient;
            $totalCoefficients += (float) $matiere->coefficient;
        }

        return [
            'matieres' => $matieresMoyennes,
            'moyenne_generale' => $moyenneGenerale,
            'moyennes_trimestres' => $moyennesTrimestres,
            'total_points' => $totalCoefficients > 0 ? BaremeClassique::arrondir($totalPoints) : null,
            'total_coefficients' => $totalCoefficients > 0 ? $totalCoefficients : null,
        ];
    }

    /**
     * Rang, min et max de chaque matière dans la classe.
     *
     * @param  Collection<int, ClasseDiscipline>  $matieres
     * @param  array<int, array<string, mixed>>  $parInscription
     * @return array<int, array{rangs: array<int, int>, min: ?float, max: ?float}>
     */
    private static function rangsMatiere(Collection $matieres, array $parInscription): array
    {
        $resultat = [];
        foreach ($matieres as $matiere) {
            $moyennes = [];
            foreach ($parInscription as $inscriptionId => $calcul) {
                $moyennes[$inscriptionId] = $calcul['matieres'][$matiere->id];
            }
            $resultat[$matiere->id] = [
                'rangs' => self::rangs($moyennes),
                'min' => self::min($moyennes),
                'max' => self::max($moyennes),
            ];
        }

        return $resultat;
    }

    /**
     * Classement général : rang de chaque inscription + nombre d'ex æquo par
     * rang + nombre d'élèves classés.
     *
     * @param  array<int, array<string, mixed>>  $parInscription
     * @return array{rangs: array<int, int>, exAequo: array<int, int>, classes: int}
     */
    private static function classementGeneral(array $parInscription): array
    {
        $moyennes = [];
        foreach ($parInscription as $inscriptionId => $calcul) {
            $moyennes[$inscriptionId] = $calcul['moyenne_generale'];
        }
        $rangs = self::rangs($moyennes);

        $exAequo = [];
        foreach ($rangs as $rang) {
            $exAequo[$rang] = ($exAequo[$rang] ?? 0) + 1;
        }

        return ['rangs' => $rangs, 'exAequo' => $exAequo, 'classes' => count($rangs)];
    }

    /**
     * Rang 1-indexé par valeur décroissante, ex æquo partagés (1, 2, 2, 4). Les
     * valeurs nulles ne sont pas classées.
     *
     * @param  array<int, float|null>  $valeurs
     * @return array<int, int>
     */
    private static function rangs(array $valeurs): array
    {
        $rangs = [];
        foreach ($valeurs as $id => $valeur) {
            if ($valeur === null) {
                continue;
            }
            $devant = 0;
            foreach ($valeurs as $autre) {
                if ($autre !== null && $autre > $valeur) {
                    $devant++;
                }
            }
            $rangs[$id] = $devant + 1;
        }

        return $rangs;
    }

    /**
     * Statistiques de classe sur la moyenne générale.
     *
     * @param  array<int, array<string, mixed>>  $parInscription
     * @return array{moyenne: ?float, min: ?float, max: ?float, reussite: int}
     */
    private static function statistiquesClasse(array $parInscription): array
    {
        $moyennes = array_values(array_filter(
            array_map(fn ($c) => $c['moyenne_generale'], $parInscription),
            fn ($m) => $m !== null,
        ));

        if ($moyennes === []) {
            return ['moyenne' => null, 'min' => null, 'max' => null, 'reussite' => 0];
        }

        $seuil = BaremeClassique::seuilReussite();

        return [
            'moyenne' => BaremeClassique::arrondir(array_sum($moyennes) / count($moyennes)),
            'min' => BaremeClassique::arrondir(min($moyennes)),
            'max' => BaremeClassique::arrondir(max($moyennes)),
            'reussite' => count(array_filter($moyennes, fn ($m) => $m >= $seuil)),
        ];
    }

    /** @param array<int, float|null> $valeurs */
    private static function min(array $valeurs): ?float
    {
        $nonNulles = array_filter($valeurs, fn ($v) => $v !== null);

        return $nonNulles === [] ? null : BaremeClassique::arrondir(min($nonNulles));
    }

    /** @param array<int, float|null> $valeurs */
    private static function max(array $valeurs): ?float
    {
        $nonNulles = array_filter($valeurs, fn ($v) => $v !== null);

        return $nonNulles === [] ? null : BaremeClassique::arrondir(max($nonNulles));
    }
}
