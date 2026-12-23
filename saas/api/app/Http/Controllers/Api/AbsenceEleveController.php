<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Traits\AccessiblesClasses;
use App\Models\AbsenceEleve;
use App\Models\Classe;
use App\Models\Inscription;
use App\Services\AnneeScolaire;
use App\Services\BaremeApc;
use App\Services\CumulAppels;
use App\Services\SaisieNotes;
use Illuminate\Http\Request;

/**
 * Saisie des absences des élèves (§bulletins APC, bloc CONDUITE), page
 * dédiée — à la manière des notes : une classe, un trimestre, une ligne par
 * élève (heures non justifiées / justifiées + sanctions).
 *
 * Ces heures sont **figées** sur le bulletin au calcul (voir CalculBulletin) :
 * on les saisit ici, avant ou après le calcul, et un (re)calcul les reporte
 * dans le bloc CONDUITE.
 */
class AbsenceEleveController extends Controller
{
    use AccessiblesClasses;

    /** GET /api/absences-eleves?classe_id=&trimestre=&annee= */
    public function index(Request $request)
    {
        [$classe, $annee, $trimestre] = $this->contexte($request);

        $inscriptions = SaisieNotes::inscriptions($classe, $annee);
        $absences = AbsenceEleve::query()
            ->whereIn('inscription_id', $inscriptions->pluck('id'))
            ->where('annee_scolaire', $annee)
            ->where('trimestre', $trimestre)
            ->get()
            ->keyBy('inscription_id');

        // Cumul (lecture seule) des appels par séance : ce que le bulletin
        // retiendra si aucune heure n'est saisie à la main sur la ligne.
        $cumul = CumulAppels::heures($inscriptions->pluck('id'), $annee, [$trimestre]);

        return response()->json([
            'classe' => $classe->only(['id', 'code', 'nom', 'niveau']),
            'annee_scolaire' => $annee,
            'trimestre' => $trimestre,
            'eleves' => $inscriptions->map(fn (Inscription $i) => [
                'inscription_id' => $i->id,
                'matricule' => $i->eleve?->matricule,
                'matricule_national' => $i->eleve?->matricule_national,
                'nom_complet' => $i->eleve?->nom_complet,
                'heures_non_justifiees' => $absences->get($i->id)?->heures_non_justifiees,
                'heures_justifiees' => $absences->get($i->id)?->heures_justifiees,
                'sanctions' => $absences->get($i->id)?->sanctions,
                'cumul_non_justifiees' => $cumul[$i->id][$trimestre]['nj'] ?? 0,
                'cumul_justifiees' => $cumul[$i->id][$trimestre]['j'] ?? 0,
            ])->values(),
        ]);
    }

    /**
     * PUT /api/absences-eleves — enregistre la saisie d'une classe pour un
     * trimestre. Une ligne entièrement vide efface la rangée (l'élève n'a pas
     * d'absence : rien à figer au bulletin).
     */
    public function bulk(Request $request)
    {
        [$classe, $annee, $trimestre] = $this->contexte($request);

        $valide = $request->validate([
            'absences' => ['present', 'array'],
            'absences.*.inscription_id' => ['required', 'integer'],
            'absences.*.heures_non_justifiees' => ['nullable', 'integer', 'between:0,999'],
            'absences.*.heures_justifiees' => ['nullable', 'integer', 'between:0,999'],
            'absences.*.sanctions' => ['nullable', 'string', 'max:255'],
        ]);

        // On n'écrit que pour les élèves réellement inscrits dans cette classe.
        $autorisees = SaisieNotes::inscriptions($classe, $annee)->pluck('id')->flip();

        foreach ($valide['absences'] as $ligne) {
            if (! $autorisees->has($ligne['inscription_id'])) {
                continue;
            }

            $nj = $ligne['heures_non_justifiees'] ?? null;
            $j = $ligne['heures_justifiees'] ?? null;
            $sanctions = trim((string) ($ligne['sanctions'] ?? ''));
            $sanctions = $sanctions === '' ? null : $sanctions;

            $cle = [
                'inscription_id' => $ligne['inscription_id'],
                'annee_scolaire' => $annee,
                'trimestre' => $trimestre,
            ];

            if ($nj === null && $j === null && $sanctions === null) {
                AbsenceEleve::query()->where($cle)->delete();

                continue;
            }

            AbsenceEleve::updateOrCreate($cle, [
                'heures_non_justifiees' => $nj,
                'heures_justifiees' => $j,
                'sanctions' => $sanctions,
            ]);
        }

        return $this->index($request);
    }

    /**
     * Classe, année et trimestre de la requête (query pour la lecture, corps
     * pour l'écriture — `input()` couvre les deux).
     *
     * @return array{0: Classe, 1: string, 2: int}
     */
    private function contexte(Request $request): array
    {
        $request->validate([
            'classe_id' => ['required', 'integer', 'exists:classes,id'],
            'trimestre' => ['required', 'integer', 'between:1,'.BaremeApc::nombreTrimestres()],
            'annee' => ['nullable', 'string'],
        ]);

        $annee = AnneeScolaire::normalise($request->input('annee')) ?? AnneeScolaire::courante();

        $classe = Classe::findOrFail($request->integer('classe_id'));
        // Surveillant général / censeur à portée structurée : limité à ses classes.
        $this->assertPeutAccederClasse($request->user(), $classe->id);

        return [$classe, $annee, (int) $request->input('trimestre')];
    }
}
