<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Traits\AccessiblesClasses;
use App\Models\AppelEleve;
use App\Models\AppelPris;
use App\Models\EmploiDuTemps;
use App\Models\Enseignant;
use App\Models\Ferie;
use App\Models\Inscription;
use App\Services\AnneeScolaire;
use App\Services\GrilleHoraire;
use App\Services\SaisieNotes;
use App\Services\TrimestresOuverts;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Appel des élèves pendant un cours : une séance = un créneau d'emploi du temps
 * à une date. L'enseignant marque présent / absent / retard / renvoyé, avec un
 * motif pour l'absence.
 *
 * Le cumul des créneaux manqués alimente le bloc CONDUITE du bulletin (voir
 * CumulAppels et CalculBulletin) ; la saisie manuelle par trimestre
 * (AbsencesPage) reste prioritaire. L'enseignant ne saisit que sur ses propres
 * créneaux ; le back-office sur tous.
 */
class AppelEleveController extends Controller
{
    use AccessiblesClasses;

    /** GET /mes-cours-du-jour/appel?emploi_du_temps_id=&date= — la feuille d'appel. */
    public function feuille(Request $request)
    {
        $request->validate([
            'emploi_du_temps_id' => ['required', 'integer', 'exists:emploi_du_temps,id'],
            'date' => ['nullable', 'date'],
        ]);

        $cours = EmploiDuTemps::with(['classe', 'discipline'])->findOrFail($request->integer('emploi_du_temps_id'));
        $this->autoriser($request, $cours);

        $date = Carbon::parse($request->input('date', now()));
        $annee = AnneeScolaire::pour($date);

        $inscriptions = SaisieNotes::inscriptions($cours->classe, $annee);
        $appels = AppelEleve::query()
            ->where('emploi_du_temps_id', $cours->id)
            ->where('date', $date->toDateString())
            ->get()
            ->keyBy('inscription_id');

        return response()->json([
            'emploi_du_temps_id' => $cours->id,
            'date' => $date->toDateString(),
            // Libellé du jour férié / vacances si la date en est un (sinon null) :
            // le front avertit et demande confirmation avant d'enregistrer, sans
            // bloquer (rattrapages, cours exceptionnels).
            'ferie' => Ferie::query()->where('date', $date->toDateString())->value('libelle'),
            'classe' => $cours->classe->nom,
            'discipline' => $cours->discipline?->nom,
            'heure_debut' => $cours->heure_debut,
            'heure_fin' => $cours->heure_fin,
            // Nombre de périodes manquées par un absent sur ce créneau (pauses
            // déduites) : ce qui sera cumulé au bulletin.
            'periodes' => GrilleHoraire::periodesEntre($cours->heure_debut, $cours->heure_fin),
            'motifs' => AppelEleve::MOTIFS_JUSTIFIES,
            'eleves' => $inscriptions->map(fn (Inscription $i) => [
                'inscription_id' => $i->id,
                'nom_complet' => $i->eleve?->nom_complet,
                'matricule' => $i->eleve?->matricule_national,
                'statut' => $appels->get($i->id)?->statut ?? AppelEleve::STATUT_PRESENT,
                'motif' => $appels->get($i->id)?->motif,
                'remarque' => $appels->get($i->id)?->remarque,
            ])->values(),
        ]);
    }

    /**
     * POST /mes-cours-du-jour/appel — enregistre l'appel d'une séance. Un élève
     * « présent » sans remarque n'est pas stocké (et une ligne antérieure est
     * effacée : correction d'appel), seules les absences et notes pèsent.
     */
    public function enregistrer(Request $request)
    {
        $data = $request->validate([
            'emploi_du_temps_id' => ['required', 'integer', 'exists:emploi_du_temps,id'],
            'date' => ['required', 'date'],
            'lignes' => ['present', 'array'],
            'lignes.*.inscription_id' => ['required', 'integer'],
            'lignes.*.statut' => ['required', Rule::in(AppelEleve::STATUTS)],
            'lignes.*.motif' => ['nullable', 'string', 'max:50'],
            'lignes.*.remarque' => ['nullable', 'string', 'max:255'],
        ]);

        $cours = EmploiDuTemps::with('classe')->findOrFail($request->integer('emploi_du_temps_id'));
        $this->autoriser($request, $cours);

        $date = Carbon::parse($data['date']);
        $annee = AnneeScolaire::pour($date);
        $trimestre = $this->trimestreCourant($annee);

        // On n'écrit que pour les élèves réellement inscrits dans cette classe.
        $autorisees = SaisieNotes::inscriptions($cours->classe, $annee)->pluck('id')->flip();

        foreach ($data['lignes'] as $ligne) {
            if (! $autorisees->has($ligne['inscription_id'])) {
                continue;
            }

            $statut = $ligne['statut'];
            $absence = in_array($statut, AppelEleve::STATUTS_ABSENCE, true);
            $motif = $absence ? (trim((string) ($ligne['motif'] ?? '')) ?: null) : null;
            $remarque = trim((string) ($ligne['remarque'] ?? '')) ?: null;

            $cle = [
                'emploi_du_temps_id' => $cours->id,
                'date' => $date->toDateString(),
                'inscription_id' => $ligne['inscription_id'],
            ];

            if ($statut === AppelEleve::STATUT_PRESENT && $remarque === null) {
                AppelEleve::query()->where($cle)->delete();

                continue;
            }

            AppelEleve::updateOrCreate($cle, [
                'annee_scolaire' => $annee,
                'trimestre' => $trimestre,
                'statut' => $statut,
                'motif' => $motif,
                'justifie' => AppelEleve::estJustifiee($statut, $motif),
                'remarque' => $remarque,
            ]);
        }

        // Marque la séance comme « appel fait » même si aucune ligne n'a été
        // écrite (classe tout-présente) : c'est ce qui colore la tuile.
        AppelPris::updateOrCreate([
            'emploi_du_temps_id' => $cours->id,
            'date' => $date->toDateString(),
        ]);

        return $this->feuille($request);
    }

    /**
     * GET /mes-cours-du-jour/appels-pris?classe_id=&date= — les ids de séances
     * de la classe dont l'appel a été fait ce jour-là. « Fait » = un marqueur
     * `appels_pris` (appels récents, y compris tout-présents) OU au moins une
     * ligne d'appel (historique, avant le marqueur).
     */
    public function seancesFaites(Request $request)
    {
        $request->validate([
            'classe_id' => ['required', 'integer', 'exists:classes,id'],
            'date' => ['required', 'date'],
        ]);

        $classeId = $request->integer('classe_id');
        $user = $request->user();

        $seances = EmploiDuTemps::query()->where('classe_id', $classeId);
        if ($user instanceof Enseignant) {
            $seances->where('enseignant_id', $user->id);
        } else {
            $this->assertPeutAccederClasse($user, $classeId);
        }
        $seanceIds = $seances->pluck('id');

        $date = Carbon::parse($request->input('date'))->toDateString();
        $faites = AppelPris::query()
            ->whereIn('emploi_du_temps_id', $seanceIds)
            ->where('date', $date)
            ->pluck('emploi_du_temps_id')
            ->merge(
                AppelEleve::query()
                    ->whereIn('emploi_du_temps_id', $seanceIds)
                    ->where('date', $date)
                    ->distinct()
                    ->pluck('emploi_du_temps_id')
            )
            ->unique()
            ->values();

        return response()->json(['faites' => $faites]);
    }

    /**
     * Le trimestre où tombe l'appel : le plus haut trimestre ouvert (le travail
     * en cours), à défaut le premier. Il n'existe pas de calendrier daté des
     * trimestres ; tout l'app s'indexe sur (année, trimestre).
     */
    private function trimestreCourant(string $annee): int
    {
        $ouverts = TrimestresOuverts::ouverts($annee);

        return $ouverts === [] ? 1 : max($ouverts);
    }

    /**
     * L'enseignant ne saisit que sur ses propres créneaux ; le back-office sur
     * les classes de son périmètre (toutes pour la Direction, un sous-ensemble
     * pour un surveillant général / censeur à portée structurée).
     */
    private function autoriser(Request $request, EmploiDuTemps $cours): void
    {
        $user = $request->user();

        if ($user instanceof Enseignant) {
            abort_unless((int) $cours->enseignant_id === (int) $user->id, 403, "Ce cours n'est pas le vôtre.");

            return;
        }

        $this->assertPeutAccederClasse($user, (int) $cours->classe_id);
    }
}
