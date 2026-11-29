<?php

namespace App\Services;

use App\Models\Classe;
use App\Models\ClasseModule;
use App\Models\Inscription;
use App\Models\NoteModule;
use Barryvdh\DomPDF\Facade\Pdf;
use Barryvdh\DomPDF\PDF as DocumentPdf;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Relevé de notes trimestriel d'un module : la trace écrite que l'enseignant
 * garde de ses notes.
 *
 * Une page par module : N°, matricule, nom, puis pour chaque séquence ses deux
 * volets (UEA, épreuve intégratrice) et sa note sur 100, et enfin la note
 * trimestrielle. Deux versions du même document :
 *
 * - **vierge** : la liste d'appel seule, cases vides, à imprimer et remplir à
 *   la main pendant le trimestre ;
 * - **rempli** : les notes saisies dans l'application, à signer et classer.
 *
 * Comme le bulletin, la vue ne calcule rien : les notes de séquence et la
 * note trimestrielle sont celles du modèle, mises en forme ici.
 */
class ReleveNotes
{
    /**
     * @param  Collection<int, ClasseModule>  $lignes
     */
    public static function pdf(Classe $classe, Collection $lignes, int $trimestre, string $anneeScolaire, bool $vierge): DocumentPdf
    {
        return Pdf::loadView('pdf.releve-notes', self::donnees($classe, $lignes, $trimestre, $anneeScolaire, $vierge))
            ->setPaper('a4', 'portrait');
    }

    /**
     * @param  Collection<int, ClasseModule>  $lignes
     * @return array<string, mixed>
     */
    public static function donnees(Classe $classe, Collection $lignes, int $trimestre, string $anneeScolaire, bool $vierge): array
    {
        $classe->loadMissing('specialiteApc:id,code,nom');
        $inscriptions = SaisieNotes::inscriptions($classe, $anneeScolaire);
        $repartition = BaremeApc::repartition();

        $notes = $vierge ? collect() : NoteModule::query()
            ->whereIn('classe_module_id', $lignes->pluck('id'))
            ->where('trimestre', $trimestre)
            ->whereIn('inscription_id', $inscriptions->pluck('id'))
            ->get()
            ->groupBy('classe_module_id');

        $pages = $lignes->map(function (ClasseModule $ligne) use ($inscriptions, $notes, $vierge) {
            $parInscription = ($notes[$ligne->id] ?? collect())->keyBy('inscription_id');

            $eleves = $inscriptions->values()->map(function (Inscription $inscription, int $rang) use ($parInscription) {
                $note = $parInscription->get($inscription->id);

                return [
                    'numero' => $rang + 1,
                    'matricule' => $inscription->eleve?->matricule,
                    'nom' => $inscription->eleve?->nom_complet,
                    'seq1_uea' => self::format($note?->seq1_uea),
                    'seq1_integratrice' => self::format($note?->seq1_integratrice),
                    'seq1_note' => self::format($note?->noteSequence(1)),
                    'seq2_uea' => self::format($note?->seq2_uea),
                    'seq2_integratrice' => self::format($note?->seq2_integratrice),
                    'seq2_note' => self::format($note?->noteSequence(2)),
                    'note_trimestre' => self::format($note?->note_finale),
                    'sous_seuil' => $note?->note_finale !== null && ! BaremeApc::estValidee($note->note_finale),
                ];
            });

            $finales = $parInscription->pluck('note_finale')->filter(fn ($note) => $note !== null);

            return [
                'code' => $ligne->module?->code,
                'intitule' => $ligne->module?->intitule,
                'credit' => $ligne->credit,
                'enseignant' => $ligne->enseignant?->nom,
                'eleves' => $eleves->all(),
                'statistiques' => $vierge ? null : [
                    'notes' => $finales->count(),
                    'moyenne' => self::format($finales->isEmpty() ? null : BaremeApc::arrondir($finales->avg())),
                    'validees' => $finales->filter(fn ($note) => BaremeApc::estValidee($note))->count(),
                    'plus_haute' => self::format($finales->max()),
                    'plus_basse' => self::format($finales->min()),
                ],
            ];
        })->values()->all();

        return [
            'titre' => 'Relevé de notes — Trimestre '.$trimestre,
            'vierge' => $vierge,
            'classe' => [
                'code' => $classe->code,
                'nom' => $classe->nom,
                'niveau' => $classe->niveau,
                'specialite' => $classe->specialiteApc?->nom ?: ($classe->specialiteApc?->code ?? $classe->specialite),
            ],
            'trimestre' => $trimestre,
            'annee' => AnneeScolaire::affichage($anneeScolaire),
            'effectif' => $inscriptions->count(),
            'bareme' => [
                'uea' => $repartition['uea'],
                'integratrice' => $repartition['integratrice'],
                'seuil' => self::format(BaremeApc::seuilReussite()),
            ],
            'pages' => $pages,
            'edite_le' => now()->format('d/m/Y'),
        ];
    }

    public static function nomFichier(Classe $classe, ?ClasseModule $ligne, int $trimestre, string $anneeScolaire, bool $vierge): string
    {
        return Str::slug(implode('-', array_filter([
            $vierge ? 'releve-vierge' : 'releve-notes',
            $classe->code,
            $ligne?->module?->code,
            'T'.$trimestre,
            AnneeScolaire::affichage($anneeScolaire),
        ]))).'.pdf';
    }

    /** Virgule décimale, sans décimale inutile : « 87 », « 86,5 », « 52,75 ». */
    private static function format(float|int|null $note): string
    {
        if ($note === null) {
            return '';
        }

        $texte = rtrim(rtrim(number_format((float) $note, 2, ',', ''), '0'), ',');

        return $texte === '' ? '0' : $texte;
    }
}
