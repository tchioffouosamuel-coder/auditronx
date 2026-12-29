<?php

namespace App\Services;

use App\Models\Classe;
use App\Models\ClasseDiscipline;
use App\Models\Inscription;
use App\Models\NoteDiscipline;
use Illuminate\Support\Collection;

/**
 * Saisie des notes de l'ancien système (classique) : ce qu'il y a à remplir,
 * et où on en est. Pendant classique de SaisieNotes (APC).
 *
 * Une grille = une classe, une matière, un trimestre, une séquence : une note
 * /20 par élève. L'avancement, lui, se lit par matière sur l'ensemble des
 * séquences du trimestre — c'est ce qui dit, avant le conseil, quelle colonne
 * manque encore.
 */
class SaisieNotesClassique
{
    /**
     * Les matières de la classe, ordonnées, chargées de leur discipline et de
     * l'enseignant chargé.
     *
     * @return Collection<int, ClasseDiscipline>
     */
    public static function matieres(Classe $classe): Collection
    {
        return $classe->matieres()
            ->with(['discipline:id,code,nom', 'enseignant:id,nom'])
            ->orderBy('ordre')->orderBy('id')
            ->get();
    }

    /**
     * La grille d'une matière pour une séquence : un élève par ligne, sa note
     * /20 et son appréciation.
     *
     * @return array<string, mixed>
     */
    public static function grille(
        Classe $classe,
        ClasseDiscipline $matiere,
        int $trimestre,
        int $sequence,
        string $anneeScolaire,
    ): array {
        $inscriptions = SaisieNotes::inscriptions($classe, $anneeScolaire);

        $notes = NoteDiscipline::where('classe_discipline_id', $matiere->id)
            ->where('trimestre', $trimestre)
            ->where('sequence', $sequence)
            ->whereIn('inscription_id', $inscriptions->pluck('id'))
            ->get()
            ->keyBy('inscription_id');

        return [
            'matiere' => self::resumeMatiere($matiere),
            'trimestre' => $trimestre,
            'sequence' => $sequence,
            'annee_scolaire' => $anneeScolaire,
            'bareme' => [
                'note_maximale' => BaremeClassique::NOTE_MAXIMALE,
                'seuil_reussite' => BaremeClassique::seuilReussite(),
                'mentions' => BaremeClassique::mentions(),
            ],
            'eleves' => $inscriptions->map(function (Inscription $inscription) use ($notes) {
                $note = $notes->get($inscription->id);

                return [
                    'inscription_id' => $inscription->id,
                    // Lue sous ce nom par l'application mobile.
                    'matricule' => $inscription->eleve?->matricule_national,
                    'nom_complet' => $inscription->eleve?->nom_complet,
                    'note' => $note?->note,
                    'appreciation' => $note?->appreciation,
                    'verrouillee' => (bool) $note?->estVerrouillee(),
                ];
            })->all(),
        ];
    }

    /**
     * Où en est la saisie d'une classe, matière par matière et séquence par
     * séquence, pour un trimestre.
     *
     * @return array<string, mixed>
     */
    public static function avancement(
        Classe $classe,
        int $trimestre,
        string $anneeScolaire,
        ?callable $perimetre = null,
    ): array {
        $matieres = self::matieres($classe);
        if ($perimetre !== null) {
            $matieres = $matieres->filter($perimetre)->values();
        }

        $effectif = SaisieNotes::inscriptions($classe, $anneeScolaire)->count();
        $sequences = range(1, BaremeClassique::nombreSequences());

        // Un seul passage : les notes saisies par (matière, séquence).
        $comptes = NoteDiscipline::query()
            ->whereIn('classe_discipline_id', $matieres->pluck('id'))
            ->where('trimestre', $trimestre)
            ->whereNotNull('note')
            ->selectRaw('classe_discipline_id, sequence, count(*) as total')
            ->groupBy('classe_discipline_id', 'sequence')
            ->get();

        $matieresAvancement = $matieres->map(function (ClasseDiscipline $matiere) use ($comptes, $effectif, $sequences) {
            $parSequence = [];
            $saisies = 0;
            foreach ($sequences as $seq) {
                $n = (int) ($comptes->first(
                    fn ($c) => $c->classe_discipline_id === $matiere->id && (int) $c->sequence === $seq,
                )?->total ?? 0);
                $saisies += $n;
                $parSequence[] = [
                    'sequence' => $seq,
                    'saisies' => $n,
                    'attendus' => $effectif,
                    'complet' => $effectif > 0 && $n >= $effectif,
                ];
            }
            $attendus = $effectif * count($sequences);

            return [
                ...self::resumeMatiere($matiere),
                'par_sequence' => $parSequence,
                'saisies' => $saisies,
                'attendus' => $attendus,
                'complet' => $attendus > 0 && $saisies >= $attendus,
            ];
        })->all();

        return [
            'classe' => $classe->only(['id', 'code', 'nom', 'niveau']),
            'trimestre' => $trimestre,
            'annee_scolaire' => $anneeScolaire,
            'effectif' => $effectif,
            'nombre_sequences' => BaremeClassique::nombreSequences(),
            'matieres' => $matieresAvancement,
            'matieres_completes' => count(array_filter($matieresAvancement, fn ($m) => $m['complet'])),
            'prete' => $matieresAvancement !== [] && $effectif > 0
                && count(array_filter($matieresAvancement, fn ($m) => $m['complet'])) === count($matieresAvancement),
        ];
    }

    /** @return array<string, mixed> */
    private static function resumeMatiere(ClasseDiscipline $matiere): array
    {
        return [
            'classe_discipline_id' => $matiere->id,
            'discipline_id' => $matiere->discipline_id,
            'code' => $matiere->discipline?->code,
            'nom' => $matiere->discipline?->nom,
            'coefficient' => $matiere->coefficient,
            'enseignant_id' => $matiere->enseignant_id,
            'enseignant' => $matiere->enseignant?->nom,
        ];
    }
}
