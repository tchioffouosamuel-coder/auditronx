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
 * Relevé de notes annuel d'un module : la trace écrite que l'enseignant garde
 * de ses notes.
 *
 * Une page par module : N°, matricule national, nom, puis pour chacun des trois
 * trimestres ses deux évaluations et la note sur 100 qu'elles font, enfin la
 * moyenne annuelle. Deux versions du même document :
 *
 * - **vierge** : la liste d'appel seule, cases vides, à imprimer et remplir à
 *   la main pendant l'année ;
 * - **rempli** : les notes saisies dans l'application, à signer et classer.
 *
 * Le mode `$sansModule` produit une seule page « modèle » : module, crédit et
 * enseignant restent vides (à compléter au stylo), seule la liste des élèves de
 * la classe est imprimée. C'est la feuille qu'on tire quand la matière n'est
 * pas (encore) dans la maquette.
 *
 * Comme le bulletin, la vue ne calcule rien : chaque trimestre apporte ses
 * deux évaluations et la note sur 100 qu'elles font, et la moyenne annuelle
 * est celle des trimestres complets.
 */
class ReleveNotes
{
    /**
     * @param  Collection<int, ClasseModule>  $lignes
     */
    public static function pdf(Classe $classe, Collection $lignes, string $anneeScolaire, bool $vierge, bool $sansModule = false): DocumentPdf
    {
        return Pdf::loadView('pdf.releve-notes', self::donnees($classe, $lignes, $anneeScolaire, $vierge, $sansModule))
            ->setPaper('a4', 'landscape');
    }

    /**
     * @param  Collection<int, ClasseModule>  $lignes
     * @return array<string, mixed>
     */
    public static function donnees(Classe $classe, Collection $lignes, string $anneeScolaire, bool $vierge, bool $sansModule = false): array
    {
        // Le modèle à compléter est par nature vierge : aucune note à charger.
        $vierge = $vierge || $sansModule;

        $classe->loadMissing('specialiteApc:id,code,nom');
        $inscriptions = SaisieNotes::inscriptions($classe, $anneeScolaire);
        $repartition = BaremeApc::repartition();
        $trimestres = range(1, BaremeApc::nombreTrimestres());

        $notes = $vierge ? collect() : NoteModule::query()
            ->whereIn('classe_module_id', $lignes->pluck('id'))
            ->whereIn('trimestre', $trimestres)
            ->whereIn('inscription_id', $inscriptions->pluck('id'))
            ->get()
            ->groupBy('classe_module_id');

        $pages = $sansModule
            ? [self::pageModele($inscriptions, $trimestres)]
            : $lignes->map(function (ClasseModule $ligne) use ($inscriptions, $notes, $vierge, $trimestres) {
            $parInscription = ($notes[$ligne->id] ?? collect())->groupBy('inscription_id');

            $eleves = $inscriptions->values()->map(function (Inscription $inscription, int $rang) use ($parInscription, $trimestres) {
                $notesParTrimestre = ($parInscription[$inscription->id] ?? collect())->keyBy('trimestre');
                $evaluations = [];
                $notesTrimestres = [];

                foreach ($trimestres as $trimestre) {
                    $note = $notesParTrimestre->get($trimestre);
                    // Les deux évaluations du trimestre, puis la note sur 100
                    // qu'elles font : c'est la colonne que lit le conseil.
                    $evaluations[] = [
                        'uea' => self::format($note?->moyenne_uea),
                        'integratrice' => self::format($note?->note_integratrice),
                        'note' => self::format($note?->note_finale),
                        'sous_seuil' => $note?->note_finale !== null && ! BaremeApc::estValidee($note->note_finale),
                    ];
                    $notesTrimestres[] = $note?->note_finale;
                }

                $trimestresNotes = collect($notesTrimestres)->filter(fn ($note) => $note !== null);
                $moyenneAnnuelle = $trimestresNotes->isEmpty()
                    ? null
                    : BaremeApc::arrondir($trimestresNotes->avg());

                return [
                    'numero' => $rang + 1,
                    // Le matricule **national** : c'est celui qui suit l'élève
                    // hors de l'établissement, et le relevé est la pièce qu'on
                    // joint à un dossier. Il manque sur une part des listes
                    // (élèves pas encore immatriculés) : la case reste alors
                    // vide plutôt que de recevoir le matricule interne, qui se
                    // lirait comme un numéro national faux. Le nom identifie
                    // la ligne entre-temps.
                    'matricule' => $inscription->eleve?->matricule_national ?? '',
                    'nom' => $inscription->eleve?->nom_complet,
                    'evaluations' => $evaluations,
                    'moyenne_annuelle' => self::format($moyenneAnnuelle),
                    'moyenne_annuelle_brute' => $moyenneAnnuelle,
                    'sous_seuil' => $moyenneAnnuelle !== null && ! BaremeApc::estValidee($moyenneAnnuelle),
                ];
            });

            $moyennesAnnuelles = $eleves->pluck('moyenne_annuelle_brute')->filter(fn ($note) => $note !== null);
            $eleves = $eleves->map(function (array $eleve) {
                unset($eleve['moyenne_annuelle_brute']);

                return $eleve;
            });

            return [
                'code' => $ligne->module?->code,
                'intitule' => $ligne->module?->intitule,
                'credit' => $ligne->credit,
                'enseignant' => $ligne->enseignant?->nom,
                'eleves' => $eleves->all(),
                'statistiques' => $vierge ? null : [
                    'notes' => $moyennesAnnuelles->count(),
                    'moyenne' => self::format($moyennesAnnuelles->isEmpty() ? null : BaremeApc::arrondir($moyennesAnnuelles->avg())),
                    'validees' => $moyennesAnnuelles->filter(fn ($note) => BaremeApc::estValidee($note))->count(),
                    'plus_haute' => self::format($moyennesAnnuelles->max()),
                    'plus_basse' => self::format($moyennesAnnuelles->min()),
                ],
            ];
        })->values()->all();

        return [
            'titre' => 'Relevé de notes annuel',
            'vierge' => $vierge,
            'sans_module' => $sansModule,
            'classe' => [
                'code' => $classe->code,
                'nom' => $classe->nom,
                'niveau' => $classe->niveau,
                'specialite' => $classe->specialiteApc?->nom ?: ($classe->specialiteApc?->code ?? $classe->specialite),
            ],
            'annee' => AnneeScolaire::affichage($anneeScolaire),
            'effectif' => $inscriptions->count(),
            'trimestres' => $trimestres,
            'bareme' => [
                'uea' => $repartition['uea'],
                'integratrice' => $repartition['integratrice'],
                'seuil' => self::format(BaremeApc::seuilReussite()),
            ],
            'pages' => $pages,
            'edite_le' => now()->format('d/m/Y'),
        ];
    }

    /**
     * La page « modèle » : la liste des élèves de la classe, cases vides, sans
     * aucune information de module ni d'enseignant (à compléter à la main).
     *
     * @param  Collection<int, Inscription>  $inscriptions
     * @param  array<int, int>  $trimestres
     * @return array<string, mixed>
     */
    private static function pageModele(Collection $inscriptions, array $trimestres): array
    {
        $casesVides = array_map(fn () => [
            'uea' => '', 'integratrice' => '', 'note' => '', 'sous_seuil' => false,
        ], $trimestres);

        $eleves = $inscriptions->values()->map(fn (Inscription $inscription, int $rang) => [
            'numero' => $rang + 1,
            'matricule' => $inscription->eleve?->matricule_national ?? '',
            'nom' => $inscription->eleve?->nom_complet,
            'evaluations' => $casesVides,
            'moyenne_annuelle' => '',
            'sous_seuil' => false,
        ])->all();

        return [
            'code' => null,
            'intitule' => null,
            'credit' => null,
            'enseignant' => null,
            'eleves' => $eleves,
            'statistiques' => null,
        ];
    }

    public static function nomFichier(Classe $classe, ?ClasseModule $ligne, string $anneeScolaire, bool $vierge, bool $sansModule = false): string
    {
        return Str::slug(implode('-', array_filter([
            $sansModule ? 'releve-modele-vierge' : ($vierge ? 'releve-vierge' : 'releve-notes'),
            $classe->code,
            $ligne?->module?->code,
            'annuel',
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
