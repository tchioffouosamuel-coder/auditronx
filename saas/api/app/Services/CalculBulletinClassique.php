<?php

namespace App\Services;

use App\Models\BulletinClassique;
use App\Models\BulletinClassiqueLigne;
use App\Models\Classe;
use App\Models\ClasseDiscipline;
use App\Models\Inscription;
use App\Models\NoteDiscipline;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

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
            ->with(['discipline:id,code,nom,departement', 'enseignant:id,nom'])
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
            $matieres, $notes, $parInscription, $rangsMatiere, $classement, $stats, $inscriptions, $periode
        ) {
            $calcul = $parInscription[$inscription->id];
            $lignes = [];
            foreach ($matieres as $matiere) {
                $moyenne = $calcul['matieres'][$matiere->id];
                $rm = $rangsMatiere[$matiere->id];
                $lignes[] = [
                    'classe_discipline_id' => $matiere->id,
                    'discipline_id' => $matiere->discipline?->id,
                    'code' => $matiere->discipline?->code,
                    'nom' => $matiere->discipline?->nom,
                    'departement' => $matiere->discipline?->departement,
                    'coefficient' => (float) $matiere->coefficient,
                    'enseignant' => $matiere->enseignant?->nom,
                    'moyenne' => $moyenne,
                    'evaluations' => array_values($notes[$inscription->id][$matiere->id][(int) $periode] ?? []),
                    'moyennes_trimestres' => $calcul['matieres_trimestres'][$matiere->id],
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
                    'matricule_national' => $inscription->eleve?->matricule_national,
                    'nom_complet' => $inscription->eleve?->nom_complet,
                    'sexe' => $inscription->eleve?->sexe,
                    'date_naissance' => $inscription->eleve?->date_naissance?->format('Y-m-d'),
                    'lieu_naissance' => $inscription->eleve?->lieu_naissance,
                    'photo_url' => $inscription->eleve?->photo_url,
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
    /* Gel (figement au conseil de classe)                               */
    /* ---------------------------------------------------------------- */

    /**
     * Empreinte de ce dont dépendrait un calcul fait maintenant : notes de la
     * période, coefficients des matières et barème. Comparée à celle d'un
     * bulletin figé, elle dit s'il est encore à jour.
     */
    public static function empreinte(Classe $classe, string $anneeScolaire, string $periode): string
    {
        $trimestres = self::trimestres($periode);
        $matieres = $classe->matieres()->orderBy('ordre')->orderBy('id')->get(['id', 'coefficient']);
        $inscriptions = SaisieNotes::inscriptions($classe, $anneeScolaire);

        $notes = NoteDiscipline::query()
            ->whereIn('classe_discipline_id', $matieres->pluck('id'))
            ->whereIn('inscription_id', $inscriptions->pluck('id'))
            ->whereIn('trimestre', $trimestres)
            ->orderBy('inscription_id')->orderBy('classe_discipline_id')->orderBy('trimestre')->orderBy('sequence')
            ->get(['inscription_id', 'classe_discipline_id', 'trimestre', 'sequence', 'note'])
            ->map(fn (NoteDiscipline $n) => [$n->inscription_id, $n->classe_discipline_id, $n->trimestre, $n->sequence, (string) $n->note])
            ->all();

        return hash('sha256', json_encode([
            'periode' => $periode,
            'inscriptions' => $inscriptions->pluck('id')->sort()->values()->all(),
            'coefficients' => $matieres->mapWithKeys(fn ($m) => [$m->id => (string) $m->coefficient])->all(),
            'notes' => $notes,
            'bareme' => BaremeClassique::valeurs(),
        ], JSON_UNESCAPED_UNICODE));
    }

    /**
     * Fige les bulletins de la classe (brouillons) à partir du calcul courant.
     * Un brouillon existant est réécrit ; un bulletin validé bloque — il faut
     * rouvrir le conseil (voir ConseilClassique::rouvrir), ce qui en fait la
     * version suivante. Calqué sur CalculBulletin::generer (APC).
     *
     * @return Collection<int, BulletinClassique>
     */
    public static function generer(Classe $classe, string $anneeScolaire, string $periode, ?int $auteurId = null): Collection
    {
        if ($classe->systeme_notation !== Classe::SYSTEME_CLASSIQUE) {
            throw ValidationException::withMessages([
                'classe' => "La classe {$classe->code} n'est pas en système de notation classique.",
            ]);
        }

        // Un bulletin validé en vigueur interdit de regénérer sans rouvrir.
        $valideCourant = BulletinClassique::duConseil($classe->id, $anneeScolaire, $periode)
            ->courants()->where('statut', '!=', BulletinClassique::STATUT_BROUILLON)->exists();
        if ($valideCourant) {
            throw ValidationException::withMessages([
                'periode' => 'Ces bulletins sont validés : rouvrez le conseil pour les recalculer.',
            ]);
        }

        $payload = self::bulletinsClasse($classe, $anneeScolaire, $periode);
        $empreinte = self::empreinte($classe, $anneeScolaire, $periode);
        ['type' => $type, 'trimestre' => $trimestre] = BulletinClassique::decoderPeriode($periode);
        $bareme = BaremeClassique::valeurs();
        $inscriptionIds = array_column($payload['bulletins'], 'inscription_id');

        return DB::transaction(function () use (
            $classe, $anneeScolaire, $periode, $type, $trimestre, $payload, $empreinte, $bareme, $auteurId, $inscriptionIds
        ) {
            $existants = BulletinClassique::duConseil($classe->id, $anneeScolaire, $periode)
                ->whereIn('inscription_id', $inscriptionIds)
                ->get()->groupBy('inscription_id');

            // Brouillons courants d'élèves sortis de la liste : supprimés.
            BulletinClassique::duConseil($classe->id, $anneeScolaire, $periode)
                ->courants()->where('statut', BulletinClassique::STATUT_BROUILLON)
                ->whereNotIn('inscription_id', $inscriptionIds)->delete();

            $maintenant = now();
            $bulletins = collect();

            foreach ($payload['bulletins'] as $b) {
                $notesManquantes = count(array_filter($b['lignes'], fn ($l) => $l['moyenne'] === null));
                $valeurs = [
                    'type' => $type,
                    'trimestre' => $trimestre,
                    'classe_code' => $classe->code,
                    'classe_nom' => $classe->nom,
                    'classe_niveau' => $classe->niveau,
                    'statut_inscription' => $b['statut_inscription'],
                    'note_maximale' => $bareme['note_maximale'],
                    'moyenne_generale' => $b['moyenne_generale'],
                    'total_points' => $b['total_points'],
                    'total_coefficients' => $b['total_coefficients'],
                    'matieres_notees' => count($b['lignes']) - $notesManquantes,
                    'notes_manquantes' => $notesManquantes,
                    'mention' => $b['mention'],
                    'rang' => $b['rang'],
                    'ex_aequo' => $b['ex_aequo'],
                    'effectif' => $b['effectif'],
                    'effectif_classe' => $b['effectif_classe'],
                    'effectif_reussite' => $b['effectif_reussite'],
                    'moyenne_classe' => $b['moyenne_classe'],
                    'moyenne_max' => $b['moyenne_max'],
                    'moyenne_min' => $b['moyenne_min'],
                    'decision_proposee' => $b['decision_proposee'],
                    'statut' => BulletinClassique::STATUT_BROUILLON,
                    'empreinte' => $empreinte,
                    'bareme' => $bareme,
                    'genere_at' => $maintenant,
                    'genere_par' => $auteurId,
                ];

                $versions = ($existants->get($b['inscription_id']) ?? collect())->sortByDesc('version');
                $courant = $versions->firstWhere('remplace_at', null);
                $precedent = $versions->first();

                if ($courant !== null) {
                    $courant->update($valeurs);
                    $courant->lignes()->delete();
                    $bulletin = $courant;
                } else {
                    $bulletin = BulletinClassique::create([
                        ...$valeurs,
                        'inscription_id' => $b['inscription_id'],
                        'classe_id' => $classe->id,
                        'annee_scolaire' => $anneeScolaire,
                        'periode' => $periode,
                        'version' => ($precedent?->version ?? 0) + 1,
                        'decision_conseil' => $precedent?->decision_conseil,
                        'decision_conseil_par' => $precedent?->decision_conseil_par,
                        'decision_conseil_at' => $precedent?->decision_conseil_at,
                        'observation' => $precedent?->observation,
                        'absences_non_justifiees' => $precedent?->absences_non_justifiees,
                        'absences_justifiees' => $precedent?->absences_justifiees,
                        'sanctions' => $precedent?->sanctions,
                    ]);
                }

                $bulletin->lignes()->createMany(array_map(fn (array $l, int $i) => [
                    'classe_discipline_id' => $l['classe_discipline_id'],
                    'discipline_id' => $l['discipline_id'],
                    'ordre' => $i,
                    'code' => $l['code'],
                    'nom' => $l['nom'],
                    'coefficient' => $l['coefficient'],
                    'moyenne' => $l['moyenne'],
                    'total' => $l['total'],
                    'mention' => $l['mention'],
                    'rang_matiere' => $l['rang_matiere'],
                    'min' => $l['min'],
                    'max' => $l['max'],
                    'notes_sequences' => [
                        'evaluations' => $l['evaluations'],
                        'moyennes_trimestres' => $l['moyennes_trimestres'],
                        'departement' => $l['departement'],
                    ],
                    'note_manquante' => $l['moyenne'] === null,
                    'enseignant' => $l['enseignant'],
                ], $b['lignes'], array_keys($b['lignes'])));

                $bulletins->push($bulletin);
            }

            return $bulletins->sortBy(fn (BulletinClassique $b) => sprintf('%05d', $b->rang ?? 99999))->values();
        });
    }

    /**
     * Les bulletins figés en vigueur mis en forme pour la vue PDF, exactement
     * comme `bulletinsClasse` : la même vue sert le calcul à la volée et le
     * figé.
     *
     * @param  Collection<int, BulletinClassique>  $bulletins
     * @return array<string, mixed>
     */
    public static function donneesImpressionFigee(Classe $classe, string $periode, string $anneeScolaire, Collection $bulletins): array
    {
        $bulletins->loadMissing(['lignes.discipline', 'lignes.classeDiscipline.discipline', 'inscription.eleve']);
        $bareme = $bulletins->first()?->bareme ?? BaremeClassique::valeurs();

        return [
            'classe' => [
                'id' => $classe->id,
                'code' => $bulletins->first()?->classe_code ?? $classe->code,
                'nom' => $bulletins->first()?->classe_nom ?? $classe->nom,
                'niveau' => $bulletins->first()?->classe_niveau ?? $classe->niveau,
                'specialite' => $classe->specialite,
            ],
            'periode' => $periode,
            'periode_libelle' => self::libellePeriode($periode),
            'annee_scolaire' => $anneeScolaire,
            'bareme' => $bareme,
            'effectif' => $bulletins->first()?->effectif,
            'bulletins' => $bulletins->map(fn (BulletinClassique $b) => [
                'inscription_id' => $b->inscription_id,
                'eleve' => [
                    'matricule_national' => $b->inscription?->eleve?->matricule_national,
                    'nom_complet' => $b->inscription?->eleve?->nom_complet,
                    'sexe' => $b->inscription?->eleve?->sexe,
                    'date_naissance' => $b->inscription?->eleve?->date_naissance?->format('Y-m-d'),
                    'lieu_naissance' => $b->inscription?->eleve?->lieu_naissance,
                    'photo_url' => $b->inscription?->eleve?->photo_url,
                ],
                'statut_inscription' => $b->statut_inscription,
                'lignes' => $b->lignes->map(fn (BulletinClassiqueLigne $l) => [
                    'classe_discipline_id' => $l->classe_discipline_id,
                    'code' => $l->code,
                    'nom' => $l->nom,
                    'departement' => $l->notes_sequences['departement']
                        ?? $l->discipline?->departement
                        ?? $l->classeDiscipline?->discipline?->departement,
                    'coefficient' => $l->coefficient,
                    'enseignant' => $l->enseignant,
                    'moyenne' => $l->moyenne,
                    'total' => $l->total,
                    'mention' => $l->mention,
                    'rang_matiere' => $l->rang_matiere,
                    'min' => $l->min,
                    'max' => $l->max,
                    'evaluations' => $l->notes_sequences['evaluations'] ?? [],
                    'moyennes_trimestres' => $l->notes_sequences['moyennes_trimestres'] ?? [],
                ])->all(),
                'moyenne_generale' => $b->moyenne_generale,
                'total_points' => $b->total_points,
                'total_coefficients' => $b->total_coefficients,
                'mention' => $b->mention,
                // La décision retenue (conseil, à défaut barème) s'imprime à la
                // place de la décision proposée.
                'decision_proposee' => $b->decisionRetenue(),
                'observation' => $b->observation,
                'absences_non_justifiees' => $b->absences_non_justifiees,
                'absences_justifiees' => $b->absences_justifiees,
                'sanctions' => $b->sanctions,
                'rang' => $b->rang,
                'ex_aequo' => $b->ex_aequo,
                'effectif' => $b->effectif,
                'effectif_classe' => $b->effectif_classe,
                'moyenne_classe' => $b->moyenne_classe,
                'moyenne_max' => $b->moyenne_max,
                'moyenne_min' => $b->moyenne_min,
                'effectif_reussite' => $b->effectif_reussite,
            ])->all(),
        ];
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
            ->orderBy('sequence')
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
            'matieres_trimestres' => $parMatiereTrimestre,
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
    public static function rangs(array $valeurs): array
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
