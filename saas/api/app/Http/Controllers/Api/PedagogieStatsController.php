<?php

namespace App\Http\Controllers\Api;

use App\Exports\ArrayExport;
use App\Http\Controllers\Api\Concerns\FiltreSystemeNotation;
use App\Http\Controllers\Controller;
use App\Models\AppelEleve;
use App\Models\Classe;
use App\Models\ClasseDiscipline;
use App\Models\Discipline;
use App\Models\LeconRealisee;
use App\Models\Parametre;
use App\Models\ProgressionLecon;
use App\Services\AnneeScolaire;
use App\Services\BaremeApc;
use App\Services\BaremeClassique;
use App\Services\ElevesEvalues;
use App\Services\PerimetreEncadrement;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Maatwebsite\Excel\Facades\Excel;

/**
 * Statistiques pédagogiques au grain **classe × matière**, calquées sur une
 * fiche de suivi : élèves évalués (par sexe), couverture du programme
 * (présentiel, digitalisé, heures, TP) tirée des fiches de progression
 * importées, assiduité des élèves et réussite (notes ≥ seuil, par sexe).
 *
 * Scopé au périmètre de l'utilisateur. Chaque ligne porte la structure de sa
 * classe (section, cycle, spécialité) : le front regroupe côté client. Toutes
 * les classes du périmètre et toutes leurs matières figurent, même à zéro.
 */
class PedagogieStatsController extends Controller
{
    use FiltreSystemeNotation;

    /** GET /api/stats/pedagogie?annee=&trimestre=&reference= */
    public function index(Request $request)
    {
        [$annee, $trimestre, $reference, $classeIds] = $this->parametres($request);
        $lignes = $this->calculer($annee, $trimestre, $reference, $classeIds);

        return response()->json([
            'annee_scolaire' => $annee,
            'trimestre' => $trimestre,
            'reference' => $reference,
            'lignes' => $lignes,
            // Élèves distincts par classe : base des vues de synthèse.
            'eleves_par_classe' => $this->elevesParClasse($annee, $trimestre, $classeIds),
            'disciplines' => $this->agregeParMatiere($lignes),
        ]);
    }

    /**
     * GET /api/stats/pedagogie/export?format=xlsx|pdf&…
     *
     * Le même tableau, exporté à plat (une colonne par indicateur) en Excel ou
     * en PDF paysage.
     */
    public function export(Request $request)
    {
        $request->validate(['format' => ['required', Rule::in(['xlsx', 'pdf'])]]);
        [$annee, $trimestre, $reference, $classeIds] = $this->parametres($request);
        $lignes = $this->calculer($annee, $trimestre, $reference, $classeIds);

        $nom = "stats-pedagogie-T{$trimestre}";
        $refLibelle = $reference === 'annuel' ? "à l'année" : 'au trimestre';

        if ($request->input('format') === 'xlsx') {
            return Excel::download(new ArrayExport($this->enTetesExport(), $this->lignesExport($lignes)), "{$nom}.xlsx");
        }

        return Pdf::loadView('pdf.stats-pedagogie', [
            'lignes' => $lignes,
            'annee' => $annee,
            'trimestre' => $trimestre,
            'reference' => $refLibelle,
        ])->setPaper('a4', 'landscape')->download("{$nom}.pdf");
    }

    /** Paramètres communs à la lecture et à l'export. */
    private function parametres(Request $request): array
    {
        $request->validate([
            'annee' => ['nullable', 'string'],
            'trimestre' => ['nullable', 'integer', 'between:1,'.BaremeApc::nombreTrimestres()],
            'reference' => ['nullable', Rule::in(['trimestre', 'annuel'])],
            ...$this->reglesSysteme(),
        ]);

        $annee = AnneeScolaire::normalise($request->input('annee')) ?? AnneeScolaire::courante();
        $trimestre = (int) ($request->input('trimestre') ?: 1);
        $reference = $request->input('reference') === 'annuel' ? 'annuel' : 'trimestre';

        // null = aucune restriction (accès total / périmètre non structuré).
        $classeIds = $this->filtrerParSysteme($request, PerimetreEncadrement::classeIds($request->user()));

        return [$annee, $trimestre, $reference, $classeIds];
    }

    /**
     * Construit les lignes (classe × matière) avec tous les indicateurs.
     *
     * @param  array<int, int>|null  $classeIds
     * @return array<int, array<string, mixed>>
     */
    private function calculer(string $annee, int $trimestre, string $reference, ?array $classeIds): array
    {
        $progression = $this->progression($annee, $trimestre, $reference, $classeIds);
        $evaluation = $this->evaluation($annee, $trimestre, $classeIds);
        $assiduite = $this->assiduite($annee, $trimestre, $classeIds);

        $classes = Classe::with('specialiteApc.section')
            ->when($classeIds !== null, fn ($q) => $q->whereIn('id', $classeIds))
            ->orderBy('nom')
            ->get();

        // Paires (classe, matière) à faire figurer : matières rattachées (pivot
        // classique + maquette APC), plus toute paire portant déjà une donnée.
        $paires = $this->pairesClasseMatiere($classes->pluck('id')->all());
        foreach (array_merge(array_keys($progression), array_keys($evaluation), $assiduite->keys()->all()) as $cle) {
            if (! str_contains((string) $cle, ':')) {
                continue;
            }
            [$classeId, $disciplineId] = array_map('intval', explode(':', (string) $cle));
            $paires[$classeId][$disciplineId] = true;
        }

        $disciplineIds = collect($paires)->flatMap(fn ($set) => array_keys($set))->unique()->values();
        $disciplines = Discipline::whereIn('id', $disciplineIds)
            ->with('departements:id,code,nom')
            ->get(['id', 'code', 'nom'])
            ->keyBy('id');

        $lignes = [];
        foreach ($classes as $classe) {
            $set = $paires[$classe->id] ?? [];
            if ($set === []) {
                continue;
            }

            $structure = $this->structure($classe);

            foreach ($disciplines->only(array_keys($set))->sortBy('nom') as $discipline) {
                $cle = $classe->id.':'.$discipline->id;

                $lignes[] = array_merge([
                    'classe_id' => $classe->id,
                    'classe' => $classe->nom ?: $classe->code,
                    'niveau' => $classe->niveau,
                    ...$structure,
                    'discipline_id' => $discipline->id,
                    'code' => $discipline->code,
                    'nom' => $discipline->nom,
                    // Département(s) de la matière : clé de regroupement « par
                    // département », distincte de la spécialité (portée par la classe).
                    'departement' => $discipline->departements->isNotEmpty()
                        ? $discipline->departements->pluck('nom')->join(', ')
                        : 'Hors département',
                ], $this->indicateurs($progression[$cle] ?? null, $evaluation[$cle] ?? null, $assiduite->get($cle)));
            }
        }

        return $lignes;
    }

    /**
     * Section, cycle et spécialité d'une classe : les clés de regroupement.
     *
     * @return array{section: string, cycle: string, specialite: string}
     */
    private function structure(Classe $classe): array
    {
        $specialite = $classe->specialiteApc;

        return [
            'section' => $specialite?->section?->nom ?: 'Sans section',
            'cycle' => $classe->cycle ? 'Cycle '.$classe->cycle : 'Sans cycle',
            'specialite' => $specialite
                ? trim(($specialite->code ? $specialite->code.' — ' : '').$specialite->nom)
                : ($classe->specialite ?: 'Sans spécialité'),
        ];
    }

    /**
     * Élèves distincts par classe, avec la structure de la classe : une classe
     * notée peut n'avoir aucune matière rattachée, donc aucune ligne.
     *
     * @param  array<int, int>|null  $classeIds
     * @return array<int, array<string, mixed>>
     */
    private function elevesParClasse(string $annee, int $trimestre, ?array $classeIds): array
    {
        $comptes = collect(ElevesEvalues::parClasse($annee, $trimestre, $classeIds))->keyBy('classe_id');

        return Classe::with('specialiteApc.section')->whereIn('id', $comptes->keys())->get()
            ->map(fn (Classe $classe) => $comptes[$classe->id] + $this->structure($classe))
            ->values()
            ->all();
    }

    /** En-têtes à plat de l'export. */
    private function enTetesExport(): array
    {
        return [
            'Classe', 'Code', 'Matière',
            'Évalués F', 'Évalués G', 'Évalués T',
            'Présentiel LP', 'Présentiel LF', 'Présentiel %',
            'Digitalisé LP', 'Digitalisé LF', 'Digitalisé %',
            'Heures HP', 'Heures HF', 'Heures %',
            'TP TPP', 'TP TPF', 'TP %',
            '% Assid.',
            'Notes ≥ seuil F', 'Notes ≥ seuil G', 'Notes ≥ seuil T',
        ];
    }

    /**
     * Aplatit les lignes pour l'export (une valeur par colonne).
     *
     * @param  array<int, array<string, mixed>>  $lignes
     * @return array<int, array<int, mixed>>
     */
    private function lignesExport(array $lignes): array
    {
        return array_map(fn ($l) => [
            $l['classe'], $l['code'], $l['nom'],
            $l['eleves']['f'], $l['eleves']['g'], $l['eleves']['t'],
            $l['presentiel']['prevues'], $l['presentiel']['faites'], $l['presentiel']['taux'],
            $l['digitalise']['prevues'], $l['digitalise']['faites'], $l['digitalise']['taux'],
            $l['heures']['prevues'], $l['heures']['faites'], $l['heures']['taux'],
            $l['tp']['prevues'], $l['tp']['faites'], $l['tp']['taux'],
            $l['assiduite']['taux'],
            $l['reussite']['f'], $l['reussite']['g'], $l['reussite']['t'],
        ], $lignes);
    }

    /** Assemble les indicateurs d'une ligne (couverture, évalués, assiduité, réussite). */
    private function indicateurs(?array $prog, ?array $eval, ?object $assi): array
    {
        $prog ??= [];
        $couv = fn (string $k) => [
            'prevues' => round($prog[$k]['prevues'] ?? 0, 1),
            'faites' => round($prog[$k]['faites'] ?? 0, 1),
            'taux' => ($prog[$k]['prevues'] ?? 0) > 0
                ? (int) round(100 * ($prog[$k]['faites'] ?? 0) / $prog[$k]['prevues'])
                : null,
        ];

        $f = (int) ($eval['evalues_f'] ?? 0);
        $g = (int) ($eval['evalues_g'] ?? 0);
        $rf = (int) ($eval['reussis_f'] ?? 0);
        $rg = (int) ($eval['reussis_g'] ?? 0);

        $pointages = (int) ($assi->pointages ?? 0);
        $absences = (int) ($assi->absences ?? 0);

        return [
            'eleves' => ['f' => $f, 'g' => $g, 't' => $f + $g],
            'presentiel' => $couv('presentiel'),
            'digitalise' => $couv('digitalise'),
            'heures' => $couv('heures'),
            'tp' => $couv('tp'),
            'assiduite' => [
                'pointages' => $pointages,
                'absences' => $absences,
                'taux' => $pointages > 0 ? (int) round(100 * ($pointages - $absences) / $pointages) : null,
            ],
            'reussite' => ['f' => $rf, 'g' => $rg, 't' => $rf + $rg],
        ];
    }

    /**
     * Couverture du programme par (classe, discipline), au trimestre, depuis les
     * fiches de progression : présentiel / digitalisé (leçons), heures et TP,
     * chacun en prévu et réalisé.
     *
     * @param  array<int, int>|null  $classeIds
     * @return array<string, array<string, array{prevues: float, faites: float}>>
     */
    private function progression(string $annee, int $trimestre, string $reference, ?array $classeIds): array
    {
        $lecons = ProgressionLecon::query()
            ->join('programmes as p', 'p.id', '=', 'progression_lecons.programme_id')
            ->where('p.annee_scolaire', $annee)
            // « Par rapport à l'année » : toutes les leçons de l'année sont au
            // dénominateur ; sinon on se limite au trimestre choisi.
            ->when($reference !== 'annuel', fn ($q) => $q->where('progression_lecons.trimestre', $trimestre))
            ->when($classeIds !== null, fn ($q) => $q->whereIn('p.classe_id', $classeIds))
            ->get([
                'progression_lecons.id as id',
                'p.classe_id as classe_id',
                'p.discipline_id as discipline_id',
                'progression_lecons.pratique as pratique',
                'progression_lecons.digitalisee as digitalisee',
                'progression_lecons.duree as duree',
            ]);

        if ($lecons->isEmpty()) {
            return [];
        }

        $realisees = LeconRealisee::whereIn('progression_lecon_id', $lecons->pluck('id'))
            ->distinct()
            ->pluck('progression_lecon_id')
            ->flip();

        $out = [];
        foreach ($lecons as $lecon) {
            $cle = $lecon->classe_id.':'.$lecon->discipline_id;
            $faite = $realisees->has($lecon->id);
            $digital = (bool) $lecon->digitalisee;
            $tp = (bool) $lecon->pratique;

            $out[$cle] ??= $this->zeroCouverture();

            $bucket = $digital ? 'digitalise' : 'presentiel';
            $out[$cle][$bucket]['prevues']++;
            if ($tp) {
                $out[$cle]['tp']['prevues']++;
            }
            if ($faite) {
                $out[$cle][$bucket]['faites']++;
                if ($tp) {
                    $out[$cle]['tp']['faites']++;
                }
            }
        }

        // Les heures ne viennent plus de la durée déclarée des leçons (souvent
        // vide) : HP = volume horaire de l'emploi du temps × semaines du
        // trimestre ; HF = durée des séances où une leçon a été validée.
        $this->injecterHeures($out, $trimestre, $reference, $classeIds);

        return $out;
    }

    /** @return array<string, array{prevues: float, faites: float}> */
    private function zeroCouverture(): array
    {
        return [
            'presentiel' => ['prevues' => 0, 'faites' => 0],
            'digitalise' => ['prevues' => 0, 'faites' => 0],
            'heures' => ['prevues' => 0, 'faites' => 0],
            'tp' => ['prevues' => 0, 'faites' => 0],
        ];
    }

    /**
     * Calcule les heures prévues (HP) et faites (HF) par (classe, discipline) :
     * - HP : volume horaire hebdomadaire de l'emploi du temps × nombre de
     *   semaines du trimestre (paramétrable, défaut 12) ;
     * - HF : durée des séances effectivement tenues = jours où au moins une
     *   leçon du trimestre a été validée (une séance comptée une fois).
     *
     * @param  array<string, array<string, mixed>>  $out
     * @param  array<int, int>|null  $classeIds
     */
    private function injecterHeures(array &$out, int $trimestre, string $reference, ?array $classeIds): void
    {
        $semaines = max(1, (int) Parametre::get('pedagogie.semaines_trimestre', 12));

        $edt = DB::table('emploi_du_temps')
            ->when($classeIds !== null, fn ($q) => $q->whereIn('classe_id', $classeIds))
            ->get(['classe_id', 'discipline_id', 'heure_debut', 'heure_fin']);
        foreach ($edt as $c) {
            $cle = $c->classe_id.':'.$c->discipline_id;
            $out[$cle] ??= $this->zeroCouverture();
            $out[$cle]['heures']['prevues'] += $this->dureeCreneau($c->heure_debut, $c->heure_fin) * $semaines;
        }

        $sessions = DB::table('lecons_realisees as lr')
            ->join('emploi_du_temps as e', 'e.id', '=', 'lr.emploi_du_temps_id')
            ->leftJoin('progression_lecons as pl', 'pl.id', '=', 'lr.progression_lecon_id')
            // Trimestre de la séance = trimestre de la leçon validée (les leçons
            // manuelles, sans trimestre, ne comptent qu'en vue annuelle).
            ->when($reference !== 'annuel', fn ($q) => $q->where('pl.trimestre', $trimestre))
            ->when($classeIds !== null, fn ($q) => $q->whereIn('e.classe_id', $classeIds))
            ->distinct()
            ->get(['e.classe_id', 'e.discipline_id', 'lr.emploi_du_temps_id', 'lr.date', 'e.heure_debut', 'e.heure_fin']);
        foreach ($sessions as $s) {
            $cle = $s->classe_id.':'.$s->discipline_id;
            $out[$cle] ??= $this->zeroCouverture();
            $out[$cle]['heures']['faites'] += $this->dureeCreneau($s->heure_debut, $s->heure_fin);
        }
    }

    /** Durée d'un créneau "H:i → H:i" en heures décimales. */
    private function dureeCreneau(?string $debut, ?string $fin): float
    {
        $d = $this->minutes($debut);
        $f = $this->minutes($fin);

        return $f > $d ? ($f - $d) / 60 : 0;
    }

    private function minutes(?string $heure): int
    {
        if (! $heure || ! preg_match('/(\d{1,2}):(\d{2})/', $heure, $m)) {
            return 0;
        }

        return (int) $m[1] * 60 + (int) $m[2];
    }

    /**
     * Élèves évalués (ayant une note) et réussite (moyenne ≥ seuil), par
     * (classe, discipline) et par sexe. Combine notes APC (modules) et classique
     * (matières) ; chaque élève relève d'un seul système.
     *
     * @param  array<int, int>|null  $classeIds
     * @return array<string, array{evalues_f:int, evalues_g:int, reussis_f:int, reussis_g:int}>
     */
    private function evaluation(string $annee, int $trimestre, ?array $classeIds): array
    {
        $out = [];
        $ajoute = function (string $cle, string $sexe, float $moyenne, float $seuil) use (&$out) {
            $out[$cle] ??= ['evalues_f' => 0, 'evalues_g' => 0, 'reussis_f' => 0, 'reussis_g' => 0];
            $suffixe = $sexe === 'F' ? 'f' : 'g';
            $out[$cle]['evalues_'.$suffixe]++;
            if ($moyenne >= $seuil) {
                $out[$cle]['reussis_'.$suffixe]++;
            }
        };

        $seuilApc = BaremeApc::seuilReussite();
        DB::table('notes_modules as nm')
            ->join('classe_module as cm', 'cm.id', '=', 'nm.classe_module_id')
            ->join('modules as m', 'm.id', '=', 'cm.module_id')
            ->join('inscriptions as i', 'i.id', '=', 'nm.inscription_id')
            ->join('eleves as e', 'e.id', '=', 'i.eleve_id')
            ->whereNotNull('m.discipline_id')
            ->where('nm.trimestre', $trimestre)
            ->whereNotNull('nm.note_finale')
            ->where('i.annee_scolaire', $annee)
            ->when($classeIds !== null, fn ($q) => $q->whereIn('cm.classe_id', $classeIds))
            ->groupBy('i.id', 'cm.classe_id', 'm.discipline_id', 'e.sexe')
            ->selectRaw('cm.classe_id as classe_id, m.discipline_id as discipline_id, e.sexe as sexe, avg(nm.note_finale) as moyenne')
            ->get()
            ->each(fn ($r) => $ajoute($r->classe_id.':'.$r->discipline_id, (string) $r->sexe, (float) $r->moyenne, $seuilApc));

        $seuilClassique = BaremeClassique::seuilReussite();
        DB::table('notes_disciplines as nd')
            ->join('classe_discipline as cd', 'cd.id', '=', 'nd.classe_discipline_id')
            ->join('inscriptions as i', 'i.id', '=', 'nd.inscription_id')
            ->join('eleves as e', 'e.id', '=', 'i.eleve_id')
            ->where('nd.trimestre', $trimestre)
            ->where('i.annee_scolaire', $annee)
            ->when($classeIds !== null, fn ($q) => $q->whereIn('cd.classe_id', $classeIds))
            ->groupBy('i.id', 'cd.classe_id', 'cd.discipline_id', 'e.sexe')
            ->selectRaw('cd.classe_id as classe_id, cd.discipline_id as discipline_id, e.sexe as sexe, avg(nd.note) as moyenne')
            ->get()
            ->each(fn ($r) => $ajoute($r->classe_id.':'.$r->discipline_id, (string) $r->sexe, (float) $r->moyenne, $seuilClassique));

        return $out;
    }

    /**
     * Assiduité par (classe, discipline) : pointages et absences (strict).
     *
     * @param array<int, int>|null $classeIds
     */
    private function assiduite(string $annee, int $trimestre, ?array $classeIds)
    {
        $absence = AppelEleve::STATUTS_ABSENCE;
        $placeholders = implode(',', array_fill(0, count($absence), '?'));

        return DB::table('appels_eleves')
            ->join('emploi_du_temps', 'emploi_du_temps.id', '=', 'appels_eleves.emploi_du_temps_id')
            ->where('appels_eleves.annee_scolaire', $annee)
            ->where('appels_eleves.trimestre', $trimestre)
            ->whereNotNull('emploi_du_temps.discipline_id')
            ->when($classeIds !== null, fn ($q) => $q->whereIn('emploi_du_temps.classe_id', $classeIds))
            ->selectRaw(
                "concat(emploi_du_temps.classe_id, ':', emploi_du_temps.discipline_id) as cle, count(*) as pointages, "
                ."sum(case when appels_eleves.statut in ($placeholders) then 1 else 0 end) as absences",
                $absence,
            )
            ->groupBy('emploi_du_temps.classe_id', 'emploi_du_temps.discipline_id')
            ->get()
            ->keyBy('cle');
    }

    /**
     * Vue agrégée par matière (vue d'ensemble, compat mobile) : cumule les
     * lignes et ne garde que les matières portant une donnée.
     *
     * @param  array<int, array<string, mixed>>  $lignes
     * @return array<int, array<string, mixed>>
     */
    private function agregeParMatiere(array $lignes): array
    {
        $parMatiere = [];
        foreach ($lignes as $l) {
            $id = $l['discipline_id'];
            $c = $parMatiere[$id] ?? [
                'discipline_id' => $id, 'code' => $l['code'], 'nom' => $l['nom'],
                'lp' => 0, 'lf' => 0, 'notes' => 0, 'reussis' => 0, 'pointages' => 0, 'absences' => 0,
            ];
            $c['lp'] += $l['presentiel']['prevues'] + $l['digitalise']['prevues'];
            $c['lf'] += $l['presentiel']['faites'] + $l['digitalise']['faites'];
            $c['notes'] += $l['eleves']['t'];
            $c['reussis'] += $l['reussite']['t'];
            $c['pointages'] += $l['assiduite']['pointages'];
            $c['absences'] += $l['assiduite']['absences'];
            $parMatiere[$id] = $c;
        }

        return collect($parMatiere)
            ->filter(fn ($m) => $m['lp'] > 0 || $m['notes'] > 0 || $m['pointages'] > 0)
            ->map(fn ($m) => [
                'discipline_id' => $m['discipline_id'],
                'code' => $m['code'],
                'nom' => $m['nom'],
                'recouvrement' => [
                    'realisees' => $m['lf'],
                    'planifiees' => $m['lp'],
                    'taux' => $m['lp'] > 0 ? (int) round($m['lf'] * 100 / $m['lp']) : null,
                ],
                'reussite' => [
                    'notes' => $m['notes'],
                    'reussis' => $m['reussis'],
                    'taux' => $m['notes'] > 0 ? (int) round($m['reussis'] * 100 / $m['notes']) : null,
                ],
                'assiduite' => [
                    'pointages' => $m['pointages'],
                    'absences' => $m['absences'],
                    'taux' => $m['pointages'] > 0 ? (int) round(100 * ($m['pointages'] - $m['absences']) / $m['pointages']) : null,
                ],
            ])
            ->sortBy('nom')
            ->values()
            ->all();
    }

    /**
     * Matières rattachées à chaque classe : classe_discipline (classique) et
     * disciplines des modules de la maquette (APC).
     *
     * @param  array<int, int>  $classeIds
     * @return array<int, array<int, bool>>  classe_id => [discipline_id => true]
     */
    private function pairesClasseMatiere(array $classeIds): array
    {
        if ($classeIds === []) {
            return [];
        }

        $paires = [];

        ClasseDiscipline::whereIn('classe_id', $classeIds)
            ->get(['classe_id', 'discipline_id'])
            ->each(function ($ligne) use (&$paires) {
                if ($ligne->discipline_id) {
                    $paires[$ligne->classe_id][$ligne->discipline_id] = true;
                }
            });

        DB::table('classe_module')
            ->join('modules', 'modules.id', '=', 'classe_module.module_id')
            ->whereIn('classe_module.classe_id', $classeIds)
            ->whereNotNull('modules.discipline_id')
            ->distinct()
            ->get(['classe_module.classe_id as classe_id', 'modules.discipline_id as discipline_id'])
            ->each(function ($ligne) use (&$paires) {
                $paires[$ligne->classe_id][$ligne->discipline_id] = true;
            });

        return $paires;
    }
}
