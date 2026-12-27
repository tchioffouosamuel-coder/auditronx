<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AppelEleve;
use App\Services\AnneeScolaire;
use App\Services\BaremeApc;
use App\Services\CycleNiveau;
use App\Services\PerimetreEncadrement;
use App\Services\TrimestresOuverts;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Tableau de bord du Surveillant Général (vie scolaire, Art. 37) : bilan
 * journalier d'assiduité des élèves et statistiques disciplinaires par
 * section / cycle / classe. Tout est scopé au périmètre du SG via
 * PerimetreEncadrement (les classes qui lui sont confiées ; null = accès total).
 *
 * Le volet enseignants du bilan journalier n'est pas ici : il est déjà rendu,
 * scopé au même périmètre, par DashboardController (GET /dashboard?date=), que
 * l'écran appelle en parallèle.
 */
class SurveillanceController extends Controller
{
    private const STATUTS = ['absent', 'renvoye', 'retard'];

    /** GET /api/surveillance/journee?date= — bilan du jour, côté élèves. */
    public function journee(Request $request)
    {
        $request->validate(['date' => ['nullable', 'date']]);
        $date = $request->input('date') ?: now()->toDateString();
        $classeIds = PerimetreEncadrement::classeIds($request->user());

        $lignes = DB::table('appels_eleves')
            ->join('emploi_du_temps', 'emploi_du_temps.id', '=', 'appels_eleves.emploi_du_temps_id')
            ->join('inscriptions', 'inscriptions.id', '=', 'appels_eleves.inscription_id')
            ->join('eleves', 'eleves.id', '=', 'inscriptions.eleve_id')
            ->join('classes', 'classes.id', '=', 'emploi_du_temps.classe_id')
            ->where('appels_eleves.date', $date)
            ->whereIn('appels_eleves.statut', self::STATUTS)
            ->when($classeIds !== null, fn ($q) => $q->whereIn('emploi_du_temps.classe_id', $classeIds))
            ->groupBy(
                'appels_eleves.statut',
                'appels_eleves.inscription_id',
                'eleves.nom',
                'eleves.prenoms',
                'classes.nom',
            )
            ->selectRaw(
                "appels_eleves.statut as statut, eleves.nom as nom, eleves.prenoms as prenoms, "
                ."classes.nom as classe, count(*) as seances, "
                ."min(case when appels_eleves.justifie then 1 else 0 end) as justifie, "
                ."min(appels_eleves.motif) as motif"
            )
            ->get();

        $parStatut = fn (string $statut) => $lignes
            ->where('statut', $statut)
            ->map(fn ($l) => [
                'eleve' => trim($l->nom.' '.(string) $l->prenoms),
                'classe' => $l->classe,
                'seances' => (int) $l->seances,
                'justifie' => (bool) $l->justifie,
                'motif' => $l->motif,
            ])
            ->sortBy('eleve')
            ->values();

        $absents = $parStatut('absent');
        $retards = $parStatut('retard');
        $renvois = $parStatut('renvoye');

        return response()->json([
            'date' => $date,
            'compteurs' => [
                'absents' => $absents->count(),
                'retards' => $retards->count(),
                'renvois' => $renvois->count(),
            ],
            'absents' => $absents,
            'retards' => $retards,
            'renvois' => $renvois,
        ]);
    }

    /**
     * GET /api/surveillance/disciplinaire?annee=&trimestre=&dimension=section|cycle|classe
     * Absences, retards et sanctions des élèves sur le trimestre, groupés.
     */
    public function disciplinaire(Request $request)
    {
        $request->validate([
            'annee' => ['nullable', 'string'],
            'trimestre' => ['nullable', 'integer', 'between:1,'.BaremeApc::nombreTrimestres()],
            'dimension' => ['nullable', 'in:section,cycle,classe'],
        ]);

        $annee = AnneeScolaire::normalise($request->input('annee')) ?? AnneeScolaire::courante();
        $trimestre = (int) ($request->input('trimestre') ?: max(TrimestresOuverts::ouverts($annee) ?: [1]));
        $dimension = $request->input('dimension') ?: 'section';

        // null = aucune restriction ; une liste vide = aucune classe visible.
        $classeIds = PerimetreEncadrement::classeIds($request->user());

        $cle = $this->exprCle($dimension);
        $libelle = $this->exprLibelle($dimension);

        $groupes = [];
        $accumule = function (string $cle, string $libelle, array $valeurs) use (&$groupes, $dimension) {
            // SQL regroupe par niveau ; les niveaux d'un même cycle se cumulent ici.
            if ($dimension === 'cycle') {
                $cycle = CycleNiveau::depuis($cle);
                $cle = (string) $cycle;
                $libelle = $cycle ? "Cycle $cycle" : 'Non rattaché';
            }
            $groupes[$cle] ??= ['cle' => $cle, 'libelle' => $libelle, 'absences' => 0, 'retards' => 0, 'sanctions' => 0, 'effectif' => 0];
            foreach ($valeurs as $k => $v) {
                $groupes[$cle][$k] += $v;
            }
        };

        // Absences + retards, depuis l'appel (séance par séance).
        DB::table('appels_eleves')
            ->join('emploi_du_temps', 'emploi_du_temps.id', '=', 'appels_eleves.emploi_du_temps_id')
            ->join('classes', 'classes.id', '=', 'emploi_du_temps.classe_id')
            ->leftJoin('specialites', 'specialites.id', '=', 'classes.specialite_id')
            ->leftJoin('sections', 'sections.id', '=', 'specialites.section_id')
            ->where('appels_eleves.annee_scolaire', $annee)
            ->where('appels_eleves.trimestre', $trimestre)
            ->whereIn('appels_eleves.statut', self::STATUTS)
            ->when($classeIds !== null, fn ($q) => $q->whereIn('emploi_du_temps.classe_id', $classeIds))
            ->groupBy('cle', 'libelle')
            ->selectRaw(
                "$cle as cle, $libelle as libelle, "
                ."sum(case when appels_eleves.statut in ('absent','renvoye') then 1 else 0 end) as absences, "
                ."sum(case when appels_eleves.statut = 'retard' then 1 else 0 end) as retards"
            )
            ->get()
            ->each(fn ($r) => $accumule((string) $r->cle, (string) $r->libelle, [
                'absences' => (int) $r->absences,
                'retards' => (int) $r->retards,
            ]));

        // Sanctions : élèves portant une sanction au trimestre (texte libre).
        DB::table('absences_eleves')
            ->join('inscriptions', 'inscriptions.id', '=', 'absences_eleves.inscription_id')
            ->join('classes', 'classes.id', '=', 'inscriptions.classe_id')
            ->leftJoin('specialites', 'specialites.id', '=', 'classes.specialite_id')
            ->leftJoin('sections', 'sections.id', '=', 'specialites.section_id')
            ->where('absences_eleves.annee_scolaire', $annee)
            ->where('absences_eleves.trimestre', $trimestre)
            ->whereNotNull('absences_eleves.sanctions')
            ->where('absences_eleves.sanctions', '<>', '')
            ->when($classeIds !== null, fn ($q) => $q->whereIn('inscriptions.classe_id', $classeIds))
            ->groupBy('cle', 'libelle')
            ->selectRaw("$cle as cle, $libelle as libelle, count(distinct absences_eleves.inscription_id) as sanctions")
            ->get()
            ->each(fn ($r) => $accumule((string) $r->cle, (string) $r->libelle, ['sanctions' => (int) $r->sanctions]));

        // Effectif par groupe : élèves réellement inscrits cette année-là, et
        // non le champ `classes.effectif`, saisi à la main et rarement tenu.
        DB::table('classes')
            ->leftJoin('inscriptions', fn ($j) => $j->on('inscriptions.classe_id', '=', 'classes.id')
                ->where('inscriptions.annee_scolaire', $annee)
                ->where('inscriptions.actif', true))
            ->leftJoin('specialites', 'specialites.id', '=', 'classes.specialite_id')
            ->leftJoin('sections', 'sections.id', '=', 'specialites.section_id')
            ->when($classeIds !== null, fn ($q) => $q->whereIn('classes.id', $classeIds))
            ->groupBy('cle', 'libelle')
            ->selectRaw("$cle as cle, $libelle as libelle, count(inscriptions.id) as effectif")
            ->get()
            ->each(fn ($r) => $accumule((string) $r->cle, (string) $r->libelle, ['effectif' => (int) $r->effectif]));

        $lignes = collect($groupes)
            ->sortByDesc(fn ($g) => $g['absences'] + $g['retards'])
            ->values();

        return response()->json([
            'annee_scolaire' => $annee,
            'trimestre' => $trimestre,
            'dimension' => $dimension,
            'groupes' => $lignes,
        ]);
    }

    private function exprCle(string $dimension): string
    {
        // Pas de concaténation (|| n'est pas portable MySQL) : chaque requête
        // ne porte que sur une dimension, la valeur brute suffit de clé.
        return match ($dimension) {
            'classe' => 'classes.id',
            'cycle' => "coalesce(classes.niveau, '')",
            default => 'coalesce(sections.id, 0)',
        };
    }

    private function exprLibelle(string $dimension): string
    {
        return match ($dimension) {
            'classe' => 'classes.nom',
            'cycle' => "coalesce(classes.niveau, '')",
            default => "coalesce(sections.nom, 'Non rattaché')",
        };
    }
}
