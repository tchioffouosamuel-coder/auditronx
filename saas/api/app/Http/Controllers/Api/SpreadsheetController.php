<?php

namespace App\Http\Controllers\Api;

use App\Exports\ArrayExport;
use App\Exports\EmploisWorkbookExport;
use App\Http\Controllers\Controller;
use App\Imports\ArrayImport;
use App\Models\Classe;
use App\Models\Discipline;
use App\Models\EmploiDuTemps;
use App\Models\Enseignant;
use App\Models\PeriodeCours;
use App\Models\Programme;
use App\Models\ProgressionLecon;
use App\Support\Classeur;
use App\Services\ReferentielPersonnel;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Maatwebsite\Excel\Facades\Excel;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Template / export / import XLSX génériques pour les entités principales
 * (§4.2) : personnel, classes, disciplines, emplois du temps. Une seule
 * définition de colonnes par entité (voir profile()) pilote les trois
 * actions, pour éviter de dupliquer le mapping colonnes<->modèle.
 */
class SpreadsheetController extends Controller
{
    /** @return array{headings: array<int, string>, export: callable, import: callable} */
    private function profile(string $entity): array
    {
        $enseignantsParNom = null;
        $periodes = null;

        return match ($entity) {
            'personnel' => [
                'headings' => ['nom', 'matricule', 'email', 'fonction', 'section', 'grade', 'Numéro de téléphone', 'heures dues', 'abattement', 'date de prise de service'],
                'export' => fn() => Enseignant::orderBy('nom')->get()->map(fn(Enseignant $e) => [
                    $e->nom,
                    $e->matricule,
                    $e->email,
                    $e->fonction,
                    $e->section,
                    $e->grade,
                    $e->tel,
                    $e->heures_dues,
                    $e->abattement,
                    $e->date_prise_service?->format('d/m/Y'),
                ])->all(),
                'import' => function (array $row) {
                    $nom = trim((string) ($row['nom'] ?? ''));
                    $matricule = trim((string) ($row['matricule'] ?? ''));
                    if ($nom === '' || $matricule === '') {
                        return 'nom et matricule requis';
                    }

                    $service = $this->champsService($row);
                    $controle = Validator::make($service, Enseignant::REGLES_SERVICE);
                    if ($controle->fails()) {
                        return 'heures dues, abattement ou date de prise de service invalides (date attendue : JJ/MM/AAAA)';
                    }

                    $enseignant = Enseignant::firstOrNew([
                        'matricule' => $matricule,
                        'nom' => $nom,
                    ]);

                    $section = $this->blankToNull($row['section'] ?? null);
                    if ($section !== null && $section !== $enseignant->section && ! ReferentielPersonnel::section($section)) {
                        return "section « {$section} » inconnue : utilisez une section de l’établissement";
                    }

                    $enseignant->fill([
                        'nom' => $nom,
                        'email' => $this->blankToNull($row['email'] ?? null),
                        'fonction' => $this->blankToNull($row['fonction'] ?? null),
                        'section' => $section,
                        'grade' => $this->blankToNull($row['grade'] ?? null),
                        'tel' => $this->blankToNull($row['tel'] ?? $row['numero_de_telephone'] ?? $row['telephone'] ?? null),
                        ...$service,
                    ]);

                    // Le fichier d'import ne porte pas de mot de passe : sans
                    // cette valeur d'amorçage, chaque ligne nouvelle produisait
                    // une fiche incapable d'activer l'app mobile. On ne touche
                    // jamais au mot de passe d'une fiche existante, qu'un
                    // réimport écraserait sinon à chaque passage.
                    if (! $enseignant->exists) {
                        $enseignant->password = Enseignant::MOT_DE_PASSE_PAR_DEFAUT;
                    }

                    $enseignant->save();

                    return null;
                },
            ],
            'classes' => [
                'headings' => ['nom', 'code', 'niveau', 'option', 'specialite', 'effectif'],
                'export' => fn() => Classe::orderBy('nom')->get()->map(fn(Classe $c) => [
                    $c->nom,
                    $c->code,
                    $c->niveau,
                    $c->option,
                    $c->specialite,
                    $c->effectif,
                ])->all(),
                'import' => function (array $row) {
                    $nom = trim((string) ($row['nom'] ?? ''));
                    $code = trim((string) ($row['code'] ?? ''));
                    if ($nom === '' || $code === '') {
                        return 'nom et code requis';
                    }

                    $specialite = $this->blankToNull($row['specialite'] ?? null);
                    // La colonne porte le code de la spécialité : on la
                    // rattache au référentiel quand ce code y existe, pour que
                    // la classe reçoive ses modules sans repasser par l'écran.
                    $specialiteId = $specialite === null ? null : \App\Models\Specialite::query()
                        ->whereRaw('lower(code) = ?', [mb_strtolower(trim($specialite), 'UTF-8')])
                        ->value('id');

                    $classe = Classe::updateOrCreate(
                        ['code' => $code],
                        [
                            'nom' => $nom,
                            'niveau' => $this->blankToNull($row['niveau'] ?? null),
                            'option' => $this->blankToNull($row['option'] ?? null),
                            'specialite' => $specialite,
                            ...($specialiteId !== null ? ['specialite_id' => $specialiteId] : []),
                            'effectif' => $row['effectif'] !== '' && $row['effectif'] !== null ? (int) $row['effectif'] : 0,
                        ]
                    );
                    \App\Services\MaquetteClasse::rattacherAutomatiquement($classe);

                    return null;
                },
            ],
            'disciplines' => [
                'headings' => ['nom', 'code', 'departement'],
                'export' => fn() => Discipline::orderBy('nom')->get()->map(fn(Discipline $d) => [
                    $d->nom,
                    $d->code,
                    $d->departement,
                ])->all(),
                'import' => function (array $row) {
                    $nom = trim((string) ($row['nom'] ?? ''));
                    $code = trim((string) ($row['code'] ?? ''));
                    if ($nom === '' || $code === '') {
                        return 'nom et code requis';
                    }

                    Discipline::updateOrCreate(
                        ['code' => $code],
                        [
                            'nom' => $nom,
                            'departement' => $this->blankToNull($row['departement'] ?? null),
                        ]
                    );

                    return null;
                },
            ],
            'emplois' => [
                'headings' => ['nom_enseignant', 'code_classe', 'code_discipline', 'jour', 'heure_debut', 'heure_fin', 'salle', 'type_cours'],
                'export' => fn() => EmploiDuTemps::with(['enseignant', 'classe', 'discipline'])->orderBy('jour')->get()
                    ->map(fn(EmploiDuTemps $e) => [
                        $e->enseignant?->nom,
                        $e->classe?->code,
                        $e->discipline?->code,
                        EmploiDuTemps::nomJour($e->jour) ?? $e->jour,
                        $e->heure_debut,
                        $e->heure_fin,
                        $e->salle,
                        $e->type_cours,
                    ])->all(),
                'import' => function (array $row) use (&$enseignantsParNom, &$periodes) {
                    $nomEnseignant = trim((string) ($row['nom_enseignant'] ?? ''));
                    $matricule = trim((string) ($row['matricule_enseignant'] ?? ''));
                    if ($nomEnseignant !== '') {
                        if ($enseignantsParNom === null) {
                            $enseignantsParNom = Enseignant::query()->get(['id', 'nom', 'matricule'])
                                ->groupBy(fn(Enseignant $enseignant) => $this->normalizeTeacherName((string) $enseignant->nom))
                                ->all();
                        }

                        $matchingTeachers = $enseignantsParNom[$this->normalizeTeacherName($nomEnseignant)] ?? collect();
                        if ($matchingTeachers->count() > 1) {
                            return "nom_enseignant « {$nomEnseignant} » ambigu : plusieurs enseignants portent ce nom (matricules : "
                                . $matchingTeachers->pluck('matricule')->filter()->implode(', ')
                                . ') — renommez-les ou utilisez la colonne matricule_enseignant';
                        }

                        $enseignantId = $matchingTeachers->first()?->id;
                    } else {
                        $enseignantId = $matricule === '' ? null : Enseignant::where('matricule', $matricule)->value('id');
                    }
                    $codeClasse = trim((string) ($row['code_classe'] ?? ''));
                    $codeDiscipline = trim((string) ($row['code_discipline'] ?? ''));
                    $classe = $codeClasse === '' ? null : Classe::where('code', $codeClasse)->first();
                    $discipline = $codeDiscipline === '' ? null : Discipline::where('code', $codeDiscipline)->first();
                    $jour = EmploiDuTemps::jourDepuisLibelle($row['jour'] ?? null);
                    $heureDebut = $this->normalizeTime($row['heure_debut'] ?? null);
                    $heureFin = $this->normalizeTime($row['heure_fin'] ?? null);
                    $periodes ??= $this->grillePeriodes();

                    $problemes = [];
                    if (! $enseignantId) {
                        $problemes[] = match (true) {
                            $nomEnseignant !== '' => "enseignant « {$nomEnseignant} » introuvable dans le personnel",
                            $matricule !== '' => "enseignant de matricule « {$matricule} » introuvable dans le personnel",
                            default => 'nom_enseignant manquant',
                        };
                    }
                    if (! $classe) {
                        $problemes[] = $codeClasse === '' ? 'code_classe manquant' : "classe « {$codeClasse} » introuvable";
                    }
                    if (! $discipline) {
                        $problemes[] = $codeDiscipline === '' ? 'code_discipline manquant' : "discipline « {$codeDiscipline} » introuvable";
                    }
                    if ($problemes !== []) {
                        return implode(' ; ', $problemes);
                    }

                    if ($jour === null) {
                        return 'jour doit être un jour de la semaine (' . implode(', ', EmploiDuTemps::NOMS_JOURS)
                            . ') (valeur reçue : « ' . $this->displayValue($row['jour'] ?? null) . ' »)';
                    }

                    if (! in_array($heureDebut, $periodes['debuts'], true)) {
                        return 'heure_debut doit être le début d\'une période de l\'établissement (valeur reçue : « '
                            . $this->displayValue($row['heure_debut'] ?? null) . ' »)';
                    }

                    if (! in_array($heureFin, $periodes['fins'], true) || $heureFin <= $heureDebut) {
                        return 'heure_fin doit être la fin d\'une période de l\'établissement et être après heure_debut (valeur reçue : « '
                            . $this->displayValue($row['heure_fin'] ?? null) . ' »)';
                    }

                    EmploiDuTemps::updateOrCreate(
                        [
                            'enseignant_id' => $enseignantId,
                            'classe_id' => $classe->id,
                            'jour' => $jour,
                            'heure_debut' => $heureDebut,
                        ],
                        [
                            'discipline_id' => $discipline->id,
                            'heure_fin' => $heureFin,
                            'salle' => $this->blankToNull($row['salle'] ?? null),
                            'type_cours' => $this->blankToNull($row['type_cours'] ?? null),
                        ]
                    );

                    return null;
                },
            ],
            'progressions' => [
                'headings' => [
                    'annee_scolaire',
                    'code_classe',
                    'code_discipline',
                    'trimestre',
                    'semaine_numero',
                    'periode',
                    'unite_apprentissage',
                    'unite_enseignement',
                    'theorique',
                    'pratique',
                    'duree',
                    'digitalisee',
                    'ordre',
                ],
                'export' => fn() => ProgressionLecon::with('programme.classe', 'programme.discipline')
                    ->orderBy('programme_id')->orderBy('ordre')->get()
                    ->map(fn(ProgressionLecon $lecon) => [
                        $lecon->programme->annee_scolaire,
                        $lecon->programme->classe->code,
                        $lecon->programme->discipline->code,
                        $lecon->trimestre,
                        $lecon->semaine_numero,
                        $lecon->periode,
                        $lecon->unite_apprentissage,
                        $lecon->unite_enseignement,
                        $lecon->theorique ? 1 : 0,
                        $lecon->pratique ? 1 : 0,
                        $lecon->duree,
                        $lecon->digitalisee ? 1 : 0,
                        $lecon->ordre,
                    ])->all(),
                'import' => function (array $row) {
                    $classe = Classe::where('code', trim((string) ($row['code_classe'] ?? '')))->first();
                    $discipline = Discipline::where('code', trim((string) ($row['code_discipline'] ?? '')))->first();
                    $annee = trim((string) ($row['annee_scolaire'] ?? ''));
                    $uniteEnseignement = trim((string) ($row['unite_enseignement'] ?? ''));
                    $ordre = $row['ordre'] ?? null;

                    if (! $classe || ! $discipline || $annee === '' || $uniteEnseignement === '' || ! is_numeric($ordre)) {
                        return 'classe/matiere introuvable, annee, unite_enseignement ou ordre manquant';
                    }

                    $programme = Programme::updateOrCreate(
                        ['classe_id' => $classe->id, 'discipline_id' => $discipline->id, 'annee_scolaire' => $annee],
                        ['nb_seances_prevues' => 0]
                    );

                    ProgressionLecon::updateOrCreate(
                        ['programme_id' => $programme->id, 'ordre' => (int) $ordre],
                        [
                            'trimestre' => $this->integerOrNull($row['trimestre'] ?? null),
                            'semaine_numero' => $this->integerOrNull($row['semaine_numero'] ?? null),
                            'periode' => $this->blankToNull($row['periode'] ?? null),
                            'unite_apprentissage' => $this->blankToNull($row['unite_apprentissage'] ?? null),
                            'unite_enseignement' => $uniteEnseignement,
                            'theorique' => $this->toBool($row['theorique'] ?? false),
                            'pratique' => $this->toBool($row['pratique'] ?? false),
                            'duree' => $this->blankToNull($row['duree'] ?? null),
                            'digitalisee' => $this->toBool($row['digitalisee'] ?? false),
                        ]
                    );
                    $programme->update(['nb_seances_prevues' => $programme->lecons()->count()]);

                    return null;
                },
            ],
            default => abort(404, "Entité inconnue : {$entity}"),
        };
    }

    /**
     * Colonnes de service présentes dans le classeur. Un fichier d'avant ces
     * colonnes ne les porte pas : il ne doit pas effacer ce qui est enregistré.
     */
    private function champsService(array $row): array
    {
        $champs = [];

        foreach (['heures_dues' => 'heures_dues', 'abattement' => 'abattement', 'date_de_prise_de_service' => 'date_prise_service'] as $colonne => $champ) {
            if (array_key_exists($colonne, $row)) {
                $valeur = $this->blankToNull($row[$colonne]);
                $champs[$champ] = $champ === 'date_prise_service' ? $this->normalizeDate($valeur) : $valeur;
            }
        }

        return $champs;
    }

    /** « 05/09/2021 », « 2021-09-05 » ou date Excel -> « 2021-09-05 » ; toute autre saisie est rendue telle quelle, à refuser. */
    private function normalizeDate(?string $valeur): ?string
    {
        if ($valeur !== null && is_numeric($valeur) && (float) $valeur > 10000) {
            return ExcelDate::excelToDateTimeObject((float) $valeur)->format('Y-m-d');
        }

        if ($valeur !== null && preg_match('#^(\d{1,2})[/.-](\d{1,2})[/.-](\d{4})$#', $valeur, $m) === 1) {
            return sprintf('%04d-%02d-%02d', $m[3], $m[2], $m[1]);
        }

        return $valeur;
    }

    private function blankToNull(mixed $value): ?string
    {
        $value = is_string($value) ? trim($value) : $value;

        return $value === '' || $value === null ? null : (string) $value;
    }

    /**
     * « 7:30 », « 07:30:00 » ou « 07h30 » -> « 07:30 ». Le séparateur « h »
     * est accepté parce que c'est ainsi que les périodes s'affichent dans
     * l'application (« P1 · 07h30–08h10 ») et donc ce que l'utilisateur
     * recopie dans le classeur.
     */
    private function normalizeTime(mixed $value): ?string
    {
        $value = $this->blankToNull($value);
        if ($value === null || preg_match('/^(\d{1,2})[:h](\d{2})(?::\d{2})?$/i', $value, $matches) !== 1) {
            return null;
        }

        return sprintf('%02d:%02d', (int) $matches[1], (int) $matches[2]);
    }

    /**
     * Heures proposées à l'import comme au modèle : celles des périodes de
     * l'établissement (écran Configuration). La grille figée du modèle ne sert
     * que de secours si la table est vide — un classeur sans aucune heure
     * proposée serait impossible à remplir.
     *
     * @return array{debuts: array<int, string>, fins: array<int, string>}
     */
    private function grillePeriodes(): array
    {
        $periodes = PeriodeCours::grille();

        $trier = function (array $heures): array {
            $heures = array_values(array_unique(array_filter($heures)));
            sort($heures);

            return $heures;
        };

        $debuts = $trier($periodes->pluck('heure_debut')->all());
        $fins = $trier($periodes->pluck('heure_fin')->all());

        return $debuts === [] || $fins === []
            ? ['debuts' => EmploiDuTemps::HEURES_DEBUT, 'fins' => EmploiDuTemps::HEURES_FIN]
            : ['debuts' => $debuts, 'fins' => $fins];
    }

    private function displayValue(mixed $value): string
    {
        return $value === null || $value === '' ? 'vide' : (string) $value;
    }


    private function normalizeTeacherName(string $name): string
    {
        $normalizedName = preg_replace('/\s+/u', ' ', trim($name)) ?? trim($name);

        return mb_strtolower($normalizedName, 'UTF-8');
    }

    private function emploisWorkbook(bool $template): EmploisWorkbookExport
    {
        $classes = Classe::orderBy('nom')->get();
        $rowsByClasse = [];

        if (! $template) {
            EmploiDuTemps::with(['enseignant', 'classe', 'discipline'])
                ->orderBy('classe_id')->orderBy('jour')->orderBy('heure_debut')
                ->get()
                ->each(function (EmploiDuTemps $emploi) use (&$rowsByClasse): void {
                    $rowsByClasse[$emploi->classe_id][] = [
                        $emploi->enseignant?->nom,
                        $emploi->classe?->code,
                        $emploi->discipline?->code,
                        EmploiDuTemps::nomJour($emploi->jour) ?? $emploi->jour,
                        substr((string) $emploi->heure_debut, 0, 5),
                        substr((string) $emploi->heure_fin, 0, 5),
                        $emploi->salle,
                        $emploi->type_cours,
                    ];
                });
        }

        $periodes = $this->grillePeriodes();

        return new EmploisWorkbookExport(
            $classes->map(fn(Classe $classe) => [
                'id' => $classe->id,
                'code' => $classe->code,
            ])->all(),
            Enseignant::orderBy('nom')->pluck('nom')->all(),
            Discipline::orderBy('nom')->pluck('code')->all(),
            $periodes['debuts'],
            $periodes['fins'],
            $rowsByClasse,
        );
    }

    private function integerOrNull(mixed $value): ?int
    {
        return $value === '' || $value === null || ! is_numeric($value) ? null : (int) $value;
    }

    private function toBool(mixed $value): bool
    {
        return in_array(strtolower(trim((string) $value)), ['1', 'oui', 'o', 'x', 'true', 'yes'], true);
    }

    /** GET /api/{entity}/template — fichier XLSX vierge avec les bons en-têtes. */
    public function template(string $entity): BinaryFileResponse
    {
        $profile = $this->profile($entity);

        if ($entity === 'emplois') {
            return Excel::download($this->emploisWorkbook(template: true), "{$entity}-modele.xlsx");
        }

        return Excel::download(new ArrayExport($profile['headings']), "{$entity}-modele.xlsx");
    }

    /** GET /api/{entity}/export — export XLSX des données actuelles. */
    public function export(string $entity): BinaryFileResponse
    {
        $profile = $this->profile($entity);

        if ($entity === 'emplois') {
            return Excel::download($this->emploisWorkbook(template: false), "{$entity}-export.xlsx");
        }

        return Excel::download(new ArrayExport($profile['headings'], ($profile['export'])()), "{$entity}-export.xlsx");
    }

    /** GET /api/spreadsheet/personnel/export-pdf — export PDF du personnel. */
    public function exportPersonnelPdf()
    {
        $personnel = Enseignant::orderBy('nom')->get();

        return Pdf::loadView('pdf.personnel', compact('personnel'))
            ->download('personnel.pdf');
    }

    /** POST /api/{entity}/import — import XLSX (créé ou met à jour par clé naturelle). */
    public function import(Request $request, string $entity): JsonResponse
    {
        $profile = $this->profile($entity);

        $request->validate(['file' => ['required', 'file', 'mimes:xlsx,xls,csv']]);

        $sheets = Excel::toArray(new ArrayImport, $request->file('file'));
        $importSheets = $entity === 'emplois' ? $sheets : [($sheets[0] ?? [])];
        $sheetNames = $entity === 'emplois' ? Classeur::nomsOnglets($request->file('file')->getRealPath()) : [];

        $importes = 0;
        $erreurs = [];

        foreach ($importSheets as $sheetIndex => $rows) {
            foreach ($rows as $index => $row) {
                if ($entity === 'emplois' && ! array_key_exists('nom_enseignant', $row) && ! array_key_exists('matricule_enseignant', $row)) {
                    continue;
                }

                // Ligne entièrement vide (fin de feuille) : on l'ignore silencieusement.
                if (count(array_filter($row, fn($v) => $v !== null && $v !== '')) === 0) {
                    continue;
                }

                $erreur = ($profile['import'])($row);
                if ($erreur) {
                    $erreurs[] = [
                        'ligne' => $index + 2,
                        ...($entity === 'emplois' ? [
                            'feuille' => $sheetIndex + 1,
                            'feuille_nom' => $sheetNames[$sheetIndex] ?? null,
                        ] : []),
                        'erreur' => $erreur,
                        // Contenu brut de la ligne, pour que l'utilisateur la retrouve sans ouvrir le fichier.
                        'valeurs' => array_filter($row, fn($v) => $v !== null && $v !== ''),
                    ];
                } else {
                    $importes++;
                }
            }
        }

        return response()->json(['importes' => $importes, 'erreurs' => $erreurs]);
    }
}
