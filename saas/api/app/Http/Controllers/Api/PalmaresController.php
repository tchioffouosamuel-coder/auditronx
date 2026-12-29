<?php

namespace App\Http\Controllers\Api;

use App\Exports\ArrayExport;
use App\Http\Controllers\Api\Concerns\FiltreSystemeNotation;
use App\Http\Controllers\Controller;
use App\Models\Discipline;
use App\Models\Inscription;
use App\Services\AnneeScolaire;
use App\Services\BaremeApc;
use App\Services\EnteteEtablissement;
use App\Services\MoyennesEleves;
use App\Services\PerimetreEncadrement;
use App\Services\WordWriter;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Maatwebsite\Excel\Facades\Excel;

/**
 * Palmarès (tableau d'honneur) configurable : classement des élèves par moyenne
 * générale ou par matière, pour une classe ou tout le périmètre, en un
 * classement global ou par classe, limité aux N premières places.
 */
class PalmaresController extends Controller
{
    use FiltreSystemeNotation;

    /** GET /api/stats/palmares?annee=&trimestre=&classe=&discipline=&top=&presentation= */
    public function index(Request $request)
    {
        return response()->json($this->palmares($request));
    }

    /** GET /api/stats/palmares/export?format=xlsx|pdf|docx&… */
    public function export(Request $request)
    {
        $request->validate(['format' => ['required', Rule::in(['xlsx', 'pdf', 'docx'])]]);
        $data = $this->palmares($request);
        $nom = 'palmares-T'.$data['trimestre'];

        if ($request->input('format') === 'xlsx') {
            $rows = [];
            foreach ($data['groupes'] as $groupe) {
                $rows[] = [$groupe['titre']];
                foreach ($groupe['eleves'] as $e) {
                    $rows[] = [$e['rang'], $e['eleve'], $e['classe'], $e['sexe'], $e['moyenne'], $e['moyenne_sur_100']];
                }
                $rows[] = [];
            }

            return Excel::download(new ArrayExport(['Rang', 'Élève', 'Classe', 'Sexe', 'Moyenne /20', 'Moyenne /100'], $rows), "{$nom}.xlsx");
        }

        if ($request->input('format') === 'docx') {
            return $this->exportWord($data, $nom);
        }

        return Pdf::loadView('pdf.palmares-stats', ['data' => $data])->download("{$nom}.pdf");
    }

    /**
     * Palmarès en Word (.docx) : un document retouchable, comme les autres
     * exports Word de l'application. Un intertitre puis un tableau bordé par
     * groupe (système de notation / classe selon la présentation choisie).
     */
    private function exportWord(array $data, string $nom)
    {
        $document = WordWriter::paysage()
            ->enteteEtablissement(app(EnteteEtablissement::class)->colonnes())
            ->titre('Palmarès des élèves')
            ->sousTitre($data['critere'].' — Trimestre '.$data['trimestre'].' — '.$data['annee_scolaire']);

        $entetes = ['Rang', 'Élève', 'Classe', 'Sexe', 'Moyenne /20', 'Moyenne /100'];
        $largeurs = [6, 34, 20, 8, 16, 16];

        foreach ($data['groupes'] as $groupe) {
            $lignes = array_map(
                fn (array $e) => [$e['rang'], $e['eleve'], $e['classe'], $e['sexe'], $e['moyenne'], $e['moyenne_sur_100']],
                $groupe['eleves'],
            );

            $document->intertitre($groupe['titre'])->tableau($entetes, $lignes, $largeurs);
        }

        return $document->telecharger("{$nom}.docx");
    }

    private function palmares(Request $request): array
    {
        $request->validate([
            'annee' => ['nullable', 'string'],
            'trimestre' => ['nullable', 'integer', 'between:1,'.BaremeApc::nombreTrimestres()],
            'classe' => ['nullable', 'integer', 'exists:classes,id'],
            'discipline' => ['nullable', 'integer', 'exists:disciplines,id'],
            'top' => ['nullable', 'integer', 'between:1,500'],
            'presentation' => ['nullable', Rule::in(['global', 'classe'])],
            ...$this->reglesSysteme(),
        ]);

        $annee = AnneeScolaire::normalise($request->input('annee')) ?? AnneeScolaire::courante();
        $trimestre = (int) ($request->input('trimestre') ?: 1);
        $top = (int) ($request->input('top') ?: 10);
        $presentation = $request->input('presentation') === 'classe' ? 'classe' : 'global';
        $disciplineId = $request->filled('discipline') ? (int) $request->input('discipline') : null;

        // Périmètre, éventuellement restreint au système de notation choisi
        // puis à une classe précise.
        $classeIds = $this->filtrerParSysteme($request, PerimetreEncadrement::classeIds($request->user()));
        if ($request->filled('classe')) {
            $choisie = (int) $request->input('classe');
            $classeIds = $classeIds === null ? [$choisie] : array_values(array_intersect($classeIds, [$choisie]));
        }

        $moyennes = $disciplineId
            ? MoyennesEleves::parDiscipline($annee, $trimestre, $disciplineId, $classeIds)
            : MoyennesEleves::generales($annee, $trimestre, $classeIds);

        $eleves = Inscription::query()
            ->with(['eleve:id,nom,prenoms,sexe', 'classe:id,nom,code,systeme_notation'])
            ->where('annee_scolaire', $annee)
            ->where('actif', true)
            ->when($classeIds !== null, fn ($q) => $q->whereIn('classe_id', $classeIds))
            ->get()
            ->filter(fn (Inscription $i) => isset($moyennes[$i->id]))
            ->map(fn (Inscription $i) => [
                'eleve' => trim(($i->eleve?->nom ?? '').' '.($i->eleve?->prenoms ?? '')),
                'classe' => $i->classe?->nom ?: $i->classe?->code ?: '—',
                'sexe' => $i->eleve?->sexe === 'F' ? 'F' : 'G',
                'systeme' => $i->classe?->systeme_notation === 'apc' ? 'apc' : 'classique',
                'moyenne' => round($moyennes[$i->id], 2),
                // Échelle /100 : native en APC (la /20 affichée vient d'un /100
                // ramené par ×0,2), simple remise à l'échelle en classique.
                'moyenne_sur_100' => round($moyennes[$i->id] * 5, 2),
            ])
            ->values();

        $classement = fn ($liste) => $liste
            ->sortByDesc('moyenne')
            ->values()
            ->take($top)
            ->map(fn ($e, $i) => ['rang' => $i + 1] + $e)
            ->all();

        // Sous-groupes selon la présentation (général ou par classe).
        $sousGroupes = fn ($liste) => $presentation === 'classe'
            ? $liste->groupBy('classe')
                ->map(fn ($grp, $nom) => ['titre' => (string) $nom, 'eleves' => $classement($grp)])
                ->sortKeys()->values()->all()
            : [['titre' => 'Classement général', 'eleves' => $classement($liste)]];

        // Palmarès scindé par système de notation (APC /100 vs classique /20 ne
        // se comparent pas), sauf si un système est déjà imposé par le filtre.
        $systemeImpose = in_array($request->input('systeme'), ['apc', 'classique'], true);
        if ($systemeImpose) {
            $groupes = $sousGroupes($eleves);
        } else {
            $groupes = [];
            foreach ([['apc', 'APC (/100)'], ['classique', 'Classique (/20)']] as [$cle, $label]) {
                $liste = $eleves->where('systeme', $cle)->values();
                if ($liste->isEmpty()) {
                    continue;
                }
                foreach ($sousGroupes($liste) as $g) {
                    $groupes[] = ['titre' => $g['titre'].' — '.$label, 'eleves' => $g['eleves']];
                }
            }
        }

        return [
            'annee_scolaire' => $annee,
            'trimestre' => $trimestre,
            'top' => $top,
            'critere' => $disciplineId ? (Discipline::find($disciplineId)?->nom ?? 'Matière') : 'Moyenne générale',
            'presentation' => $presentation,
            'groupes' => $groupes,
        ];
    }
}
