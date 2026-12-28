<?php

namespace App\Http\Controllers\Api;

use App\Exports\ArrayExport;
use App\Http\Controllers\Api\Concerns\FiltreSystemeNotation;
use App\Http\Controllers\Controller;
use App\Models\Inscription;
use App\Services\AnneeScolaire;
use App\Services\BaremeApc;
use App\Services\BaremeClassique;
use App\Services\MoyennesEleves;
use App\Services\PerimetreEncadrement;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Maatwebsite\Excel\Facades\Excel;

/**
 * Statistiques des résultats : un tableau de bord par période (effectif,
 * participation, réussite, moyennes min/max/générale, par sexe), décliné au
 * global, par cycle, par niveau et par classe ; plus le classement des classes
 * et le palmarès des 10 meilleurs / 10 plus faibles élèves.
 *
 * La moyenne générale d'un élève est pondérée : par crédit (modules APC) ou par
 * coefficient (matières classiques). Le seuil de passage est celui de la config.
 */
class ResultatsStatsController extends Controller
{
    use FiltreSystemeNotation;

    /** GET /api/stats/resultats?annee=&trimestre= */
    public function index(Request $request)
    {
        [$annee, $trimestre, $classeIds] = $this->parametres($request);

        return response()->json($this->bilan($annee, $trimestre, $classeIds));
    }

    /** GET /api/stats/resultats/export?format=xlsx|pdf&… */
    public function export(Request $request)
    {
        $request->validate(['format' => ['required', Rule::in(['xlsx', 'pdf'])]]);
        [$annee, $trimestre, $classeIds] = $this->parametres($request);
        $bilan = $this->bilan($annee, $trimestre, $classeIds);
        $nom = "resultats-T{$trimestre}";

        if ($request->input('format') === 'xlsx') {
            $sections = [
                ['Global', [['Total', $bilan['global']]]],
                ['Par cycle', $this->paires($bilan['par_cycle'])],
                ['Par niveau', $this->paires($bilan['par_niveau'])],
                ['Par classe', $this->paires($bilan['par_classe'])],
            ];
            $rows = [];
            foreach ($sections as [$titre, $groupes]) {
                $rows[] = [$titre];
                foreach ($groupes as [$nomGroupe, $b]) {
                    $rows[] = $this->ligneExport($nomGroupe, $b);
                }
                $rows[] = [];
            }

            return Excel::download(new ArrayExport($this->enTetesExport(), $rows), "{$nom}.xlsx");
        }

        return Pdf::loadView('pdf.stats-resultats', [
            'bilan' => $bilan,
            'annee' => $annee,
            'trimestre' => $trimestre,
        ])->setPaper('a4', 'landscape')->download("{$nom}.pdf");
    }

    /** @return array<int, array{0:string,1:array}> */
    private function paires(array $groupes): array
    {
        return array_map(fn ($g) => [$g['groupe'], $g], $groupes);
    }

    private function enTetesExport(): array
    {
        return [
            'Groupe',
            'Effectif F', 'Effectif G', 'Effectif T',
            'Évalués F', 'Évalués G', 'Évalués T',
            'Participation % T', 'Moy ≥ seuil T', 'Réussite % T',
            'Min /20 T', 'Max /20 T', 'Moy. gén. /20 T',
        ];
    }

    private function ligneExport(string $nom, array $b): array
    {
        return [
            $nom,
            $b['effectif']['f'], $b['effectif']['g'], $b['effectif']['t'],
            $b['evalues']['f'], $b['evalues']['g'], $b['evalues']['t'],
            $b['participation']['t'], $b['moy_sup']['t'], $b['reussite']['t'],
            $b['min']['t'], $b['max']['t'], $b['moyenne']['t'],
        ];
    }

    private function parametres(Request $request): array
    {
        $request->validate([
            'annee' => ['nullable', 'string'],
            'trimestre' => ['nullable', 'integer', 'between:1,'.BaremeApc::nombreTrimestres()],
            ...$this->reglesSysteme(),
        ]);

        $annee = AnneeScolaire::normalise($request->input('annee')) ?? AnneeScolaire::courante();
        $trimestre = (int) ($request->input('trimestre') ?: 1);
        $classeIds = $this->filtrerParSysteme($request, PerimetreEncadrement::classeIds($request->user()));

        return [$annee, $trimestre, $classeIds];
    }

    /** @param array<int, int>|null $classeIds */
    private function bilan(string $annee, int $trimestre, ?array $classeIds): array
    {
        // Seuil de passage ramené sur /20 selon le système : classique déjà /20,
        // APC converti (ex. 70/100 → 14/20). Appliqué classe par classe.
        $seuilClassique = BaremeClassique::seuilReussite();
        $seuilApc = BaremeApc::seuilReussite() * MoyennesEleves::APC_VERS_20;
        $moyennes = MoyennesEleves::generales($annee, $trimestre, $classeIds);

        $inscriptions = Inscription::query()
            ->with(['eleve:id,nom,prenoms,sexe', 'classe:id,nom,code,niveau,specialite_id,systeme_notation'])
            ->where('annee_scolaire', $annee)
            ->where('actif', true)
            ->when($classeIds !== null, fn ($q) => $q->whereIn('classe_id', $classeIds))
            ->get();

        // Un enregistrement par élève, avec sa moyenne (/20, ou null si non
        // évalué) et le seuil de passage de SON système (celui de sa classe).
        $eleves = $inscriptions->map(function (Inscription $i) use ($moyennes, $seuilApc, $seuilClassique) {
            $cycle = $i->classe?->cycle;
            $apc = $i->classe?->systeme_notation === 'apc';

            return [
                'inscription_id' => $i->id,
                'sexe' => $i->eleve?->sexe === 'F' ? 'F' : 'G',
                'moyenne' => $moyennes[$i->id] ?? null,
                'systeme' => $apc ? 'apc' : 'classique',
                'seuil' => $apc ? $seuilApc : $seuilClassique,
                'classe' => $i->classe?->nom ?: $i->classe?->code ?: '—',
                'niveau' => $i->classe?->niveau ?: 'Sans niveau',
                'cycle' => $cycle ? 'Cycle '.$cycle : 'Sans cycle',
                'eleve' => trim(($i->eleve?->nom ?? '').' '.($i->eleve?->prenoms ?? '')),
            ];
        });

        $parGroupe = fn (string $cle) => $eleves
            ->groupBy($cle)
            ->map(fn ($grp, $nom) => ['groupe' => (string) $nom] + $this->agrege($grp))
            ->sortKeys()
            ->values()
            ->all();

        // Classement des classes : par taux de réussite puis moyenne générale.
        $classement = collect($parGroupe('classe'))
            ->sortByDesc(fn ($g) => [$g['reussite']['t'] ?? -1, $g['moyenne']['t'] ?? -1])
            ->values()
            ->map(fn ($g, $i) => [
                'rang' => $i + 1,
                'classe' => $g['groupe'],
                'reussite' => $g['reussite'],
                'moyenne' => $g['moyenne'],
            ])
            ->all();

        $evalues = $eleves->filter(fn ($e) => $e['moyenne'] !== null)->sortByDesc('moyenne')->values();
        $palmares = fn ($liste) => $liste->take(10)->map(fn ($e) => [
            'eleve' => $e['eleve'],
            'sexe' => $e['sexe'],
            'moyenne' => round($e['moyenne'], 2),
            // /100 : natif en APC, remise à l'échelle en classique (×5).
            'moyenne_sur_100' => round($e['moyenne'] * 5, 2),
            'classe' => $e['classe'],
        ])->values()->all();

        // Palmarès (meilleurs / plus faibles) SCINDÉ par système de notation :
        // une moyenne APC (ramenée sur /20) et une moyenne classique ne se
        // comparent pas dans un même classement.
        $palmaresParSysteme = [];
        foreach ([['apc', 'APC (/100)'], ['classique', 'Classique (/20)']] as [$cle, $label]) {
            $liste = $evalues->where('systeme', $cle)->values();
            if ($liste->isEmpty()) {
                continue;
            }
            $palmaresParSysteme[] = [
                'systeme' => $cle,
                'label' => $label,
                'meilleurs' => $palmares($liste),
                'faibles' => $palmares($liste->reverse()->values()),
            ];
        }

        return [
            'annee_scolaire' => $annee,
            'trimestre' => $trimestre,
            'seuil' => $seuilClassique,
            'global' => $this->agrege($eleves),
            'par_cycle' => $parGroupe('cycle'),
            'par_niveau' => $parGroupe('niveau'),
            'par_classe' => $parGroupe('classe'),
            'classement' => $classement,
            'palmares' => $palmaresParSysteme,
        ];
    }

    /**
     * Agrège une collection d'élèves ({sexe, moyenne}) en effectif, évalués,
     * participation, réussite, min/max/moyenne — chacun par sexe (f, g, t).
     *
     * @param  \Illuminate\Support\Collection  $grp
     * @return array<string, mixed>
     */
    private function agrege($grp): array
    {
        // Réussite : chaque élève est comparé au seuil de SON système (porté par
        // la ligne), pas à un seuil global — APC et classique n'ont ni la même
        // échelle ni le même seuil.
        $bloc = fn ($items) => [
            'effectif' => $items->count(),
            'evalues' => $items->whereNotNull('moyenne')->count(),
            'moy_sup' => $items->filter(fn ($e) => $e['moyenne'] !== null && $e['moyenne'] >= $e['seuil'])->count(),
            'moyennes' => $items->pluck('moyenne')->filter(fn ($m) => $m !== null)->values(),
        ];

        $f = $bloc($grp->where('sexe', 'F'));
        $g = $bloc($grp->where('sexe', 'G'));
        $t = $bloc($grp);

        $pct = fn ($n, $d) => $d > 0 ? round(100 * $n / $d, 2) : null;
        $mapFgt = fn (callable $fn) => ['f' => $fn($f), 'g' => $fn($g), 't' => $fn($t)];

        return [
            'effectif' => $mapFgt(fn ($b) => $b['effectif']),
            'evalues' => $mapFgt(fn ($b) => $b['evalues']),
            'participation' => $mapFgt(fn ($b) => $pct($b['evalues'], $b['effectif'])),
            'moy_sup' => $mapFgt(fn ($b) => $b['moy_sup']),
            'reussite' => $mapFgt(fn ($b) => $pct($b['moy_sup'], $b['evalues'])),
            'min' => $mapFgt(fn ($b) => $b['moyennes']->isEmpty() ? null : round($b['moyennes']->min(), 2)),
            'max' => $mapFgt(fn ($b) => $b['moyennes']->isEmpty() ? null : round($b['moyennes']->max(), 2)),
            'moyenne' => $mapFgt(fn ($b) => $b['moyennes']->isEmpty() ? null : round($b['moyennes']->avg(), 2)),
        ];
    }

}
