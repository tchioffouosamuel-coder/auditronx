<?php

namespace App\Services;

use App\Models\Parametre;
use Illuminate\Support\Facades\DB;

/**
 * Barème de l'ancien système de notation (classique) : matières notées sur 20,
 * moyennes pondérées par coefficient, séquences agrégées par trimestre.
 *
 * Pendant classique de BaremeApc. Comme lui, il concentre tout ce qui
 * transforme des notes en décisions (moyenne d'une matière, moyenne générale,
 * mention, appréciation) pour qu'un établissement règle ses seuils en un seul
 * endroit. Les réglages se surchargent via la table `parametres`, préfixe
 * `classique.`.
 *
 * ## Agrégations
 * - **Matière / trimestre** = moyenne arithmétique des séquences notées (une
 *   séquence non saisie ne compte pas ; une matière sans aucune note est
 *   exclue, jamais mise à zéro).
 * - **Moyenne générale** = Σ(moyenne_matière × coefficient) / Σ(coefficients).
 * - **Trimestre → séquences**, **année → trimestres** (moyenne simple des
 *   moyennes générales trimestrielles) : voir le calcul des bulletins.
 *
 * ## Arrondi
 * Les moyennes sont arrondies à deux décimales (usage du /20), et c'est la
 * valeur arrondie qui sert de base à la mention : ce qui est imprimé est ce
 * qui est calculé.
 */
class BaremeClassique
{
    public const PREFIXE = 'classique.';

    public const CLE_SEUIL_REUSSITE = self::PREFIXE.'seuil_reussite';

    public const CLE_NOMBRE_TRIMESTRES = self::PREFIXE.'nombre_trimestres';

    public const CLE_NOMBRE_SEQUENCES = self::PREFIXE.'nombre_sequences';

    public const CLE_MENTIONS = self::PREFIXE.'mentions';

    /** La note est sur 20, jamais sur 100 : c'est tout l'écart avec l'APC. */
    public const NOTE_MAXIMALE = 20;

    /** En deçà, la matière (ou la moyenne) n'est pas acquise. */
    public const SEUIL_REUSSITE = 10.0;

    public const NOMBRE_TRIMESTRES = 3;

    /** Séquences d'évaluation par trimestre (3 trimestres × 2 = 6 séquences). */
    public const NOMBRE_SEQUENCES = 2;

    /** Deux décimales : la demi-note est courante sur 20. */
    public const DECIMALES = 2;

    /**
     * Bornes **inférieures** des mentions, de la plus haute à la plus basse.
     * La clé est l'appréciation imprimée : pas de table séparée à tenir en
     * miroir. Sous la plus basse, aucune mention — le bulletin imprime
     * « Insuffisant ».
     *
     * @var array<string, float>
     */
    public const MENTIONS = [
        'Excellent' => 18.0,
        'Très bien' => 16.0,
        'Bien' => 14.0,
        'Assez bien' => 12.0,
        'Passable' => 10.0,
    ];

    public const APPRECIATION_INSUFFISANTE = 'Insuffisant';

    public const TIRET = '—';

    /** Décision globale d'un bulletin trimestriel. */
    public const DECISION_ADMIS = 'admis';

    public const DECISION_INSUFFISANT = 'insuffisant';

    /** Décision du bulletin annuel. */
    public const DECISION_ADMIS_CLASSE_SUPERIEURE = 'admis_classe_superieure';

    public const DECISION_REDOUBLEMENT = 'redoublement';

    public const LIBELLES_DECISIONS = [
        self::DECISION_ADMIS => 'Admis(e)',
        self::DECISION_INSUFFISANT => 'Travail insuffisant',
        self::DECISION_ADMIS_CLASSE_SUPERIEURE => 'Admis(e) en classe supérieure',
        self::DECISION_REDOUBLEMENT => 'Redouble',
    ];

    /** @var array<string, array<string, mixed>> */
    private static array $memo = [];

    /* ---------------------------------------------------------------- */
    /* Réglages                                                          */
    /* ---------------------------------------------------------------- */

    public static function seuilReussite(): float
    {
        return self::reglages()['seuil_reussite'];
    }

    public static function nombreTrimestres(): int
    {
        return self::reglages()['nombre_trimestres'];
    }

    public static function nombreSequences(): int
    {
        return self::reglages()['nombre_sequences'];
    }

    /** @return array<string, float> */
    public static function mentions(): array
    {
        return self::reglages()['mentions'];
    }

    /**
     * Le barème complet, tel que l'exposent l'API de configuration et les
     * écrans de saisie.
     *
     * @return array<string, mixed>
     */
    public static function valeurs(): array
    {
        $reglages = self::reglages();

        return [
            'note_maximale' => self::NOTE_MAXIMALE,
            'seuil_reussite' => $reglages['seuil_reussite'],
            'nombre_trimestres' => $reglages['nombre_trimestres'],
            'nombre_sequences' => $reglages['nombre_sequences'],
            'mentions' => $reglages['mentions'],
            'appreciation_insuffisante' => self::APPRECIATION_INSUFFISANTE,
        ];
    }

    /**
     * Enregistre les réglages fournis ; ceux qui sont absents ne bougent pas.
     *
     * @param  array<string, mixed>  $valeurs
     * @return array<string, mixed>
     */
    public static function definir(array $valeurs): array
    {
        if (array_key_exists('seuil_reussite', $valeurs)) {
            Parametre::set(self::CLE_SEUIL_REUSSITE, (string) (float) $valeurs['seuil_reussite']);
        }

        if (array_key_exists('nombre_trimestres', $valeurs)) {
            Parametre::set(self::CLE_NOMBRE_TRIMESTRES, (string) (int) $valeurs['nombre_trimestres']);
        }

        if (array_key_exists('nombre_sequences', $valeurs)) {
            Parametre::set(self::CLE_NOMBRE_SEQUENCES, (string) (int) $valeurs['nombre_sequences']);
        }

        if (array_key_exists('mentions', $valeurs) && is_array($valeurs['mentions'])) {
            $mentions = [];
            foreach (self::MENTIONS as $libelle => $defaut) {
                $mentions[$libelle] = (float) ($valeurs['mentions'][$libelle] ?? $defaut);
            }
            Parametre::set(self::CLE_MENTIONS, (string) json_encode($mentions, JSON_UNESCAPED_UNICODE));
        }

        self::oublier();

        return self::valeurs();
    }

    public static function oublier(): void
    {
        self::$memo = [];
    }

    /* ---------------------------------------------------------------- */
    /* Moyennes                                                          */
    /* ---------------------------------------------------------------- */

    /**
     * Moyenne d'une matière sur un trimestre : moyenne arithmétique des notes
     * de séquence saisies. Aucune note → `null` (la matière est exclue de la
     * moyenne générale, jamais comptée zéro).
     *
     * @param  array<int, float|int|null>  $notesSequences
     */
    public static function moyenneMatiere(array $notesSequences): ?float
    {
        $notes = array_values(array_filter($notesSequences, fn ($n) => $n !== null));

        return $notes === [] ? null : self::arrondir(array_sum($notes) / count($notes));
    }

    /**
     * Moyenne générale : Σ(moyenne_matière × coefficient) / Σ(coefficients).
     * Une matière sans moyenne (aucune note) ne compte ni au numérateur ni au
     * dénominateur.
     *
     * @param  array<int, array{moyenne?: float|int|null, coefficient?: float|int|null}>  $lignes
     */
    public static function moyenneGenerale(array $lignes): ?float
    {
        $total = 0.0;
        $coefficients = 0.0;

        foreach ($lignes as $ligne) {
            $moyenne = $ligne['moyenne'] ?? null;
            $coefficient = (float) ($ligne['coefficient'] ?? 0);
            if ($moyenne === null || $coefficient <= 0) {
                continue;
            }
            $total += (float) $moyenne * $coefficient;
            $coefficients += $coefficient;
        }

        return $coefficients <= 0 ? null : self::arrondir($total / $coefficients);
    }

    /**
     * Moyenne annuelle : moyenne simple des moyennes générales trimestrielles
     * renseignées (un trimestre sans moyenne ne compte pas comme zéro).
     *
     * @param  array<int, float|int|null>  $moyennesTrimestres
     */
    public static function moyenneAnnuelle(array $moyennesTrimestres): ?float
    {
        $moyennes = array_values(array_filter($moyennesTrimestres, fn ($m) => $m !== null));

        return $moyennes === [] ? null : self::arrondir(array_sum($moyennes) / count($moyennes));
    }

    /* ---------------------------------------------------------------- */
    /* Mention, appréciation, décision                                   */
    /* ---------------------------------------------------------------- */

    public static function estReussie(float|int|null $note): bool
    {
        return $note !== null && (float) $note >= self::seuilReussite();
    }

    /** Appréciation littérale de la note, ou « Insuffisant » sous le seuil. */
    public static function mention(float|int|null $note): ?string
    {
        if ($note === null) {
            return null;
        }

        foreach (self::mentions() as $libelle => $borne) {
            if ((float) $note >= $borne) {
                return $libelle;
            }
        }

        return self::APPRECIATION_INSUFFISANTE;
    }

    public static function decisionTrimestre(float|int|null $moyenneGenerale): string
    {
        return self::estReussie($moyenneGenerale) ? self::DECISION_ADMIS : self::DECISION_INSUFFISANT;
    }

    public static function decisionAnnuelle(float|int|null $moyenneGenerale): string
    {
        return self::estReussie($moyenneGenerale)
            ? self::DECISION_ADMIS_CLASSE_SUPERIEURE
            : self::DECISION_REDOUBLEMENT;
    }

    public static function libelleDecision(?string $decision): ?string
    {
        return $decision === null ? null : (self::LIBELLES_DECISIONS[$decision] ?? null);
    }

    /* ---------------------------------------------------------------- */
    /* Outils                                                            */
    /* ---------------------------------------------------------------- */

    public static function arrondir(float|int|null $note): ?float
    {
        return $note === null ? null : round((float) $note, self::DECIMALES);
    }

    /**
     * Réglages de l'établissement courant, lus une fois par base.
     *
     * @return array{seuil_reussite: float, nombre_trimestres: int, nombre_sequences: int, mentions: array<string, float>}
     */
    private static function reglages(): array
    {
        $cle = DB::connection()->getDatabaseName();

        return self::$memo[$cle] ??= [
            'seuil_reussite' => self::borner(
                (float) Parametre::get(self::CLE_SEUIL_REUSSITE, (string) self::SEUIL_REUSSITE),
                0.0,
                (float) self::NOTE_MAXIMALE,
                self::SEUIL_REUSSITE,
            ),
            'nombre_trimestres' => (int) self::borner(
                (float) Parametre::get(self::CLE_NOMBRE_TRIMESTRES, (string) self::NOMBRE_TRIMESTRES),
                1.0,
                6.0,
                (float) self::NOMBRE_TRIMESTRES,
            ),
            'nombre_sequences' => (int) self::borner(
                (float) Parametre::get(self::CLE_NOMBRE_SEQUENCES, (string) self::NOMBRE_SEQUENCES),
                1.0,
                6.0,
                (float) self::NOMBRE_SEQUENCES,
            ),
            'mentions' => self::mentionsEnregistrees(),
        ];
    }

    /** @return array<string, float> */
    private static function mentionsEnregistrees(): array
    {
        $brut = json_decode(Parametre::get(self::CLE_MENTIONS, '') ?: '[]', true);

        if (! is_array($brut) || $brut === []) {
            return self::MENTIONS;
        }

        $mentions = [];
        foreach (self::MENTIONS as $libelle => $defaut) {
            $borne = $brut[$libelle] ?? $defaut;
            $mentions[$libelle] = is_numeric($borne)
                ? self::borner((float) $borne, 0.0, (float) self::NOTE_MAXIMALE, $defaut)
                : $defaut;
        }

        arsort($mentions);

        return $mentions;
    }

    private static function borner(float $valeur, float $min, float $max, float $defaut): float
    {
        return $valeur < $min || $valeur > $max ? $defaut : $valeur;
    }
}
