<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\EmploiDuTemps;
use App\Models\Enseignant;
use App\Models\LeconRealisee;
use App\Models\Presence;
use App\Services\AnneeScolaire;
use App\Services\PointageParametre;
use Carbon\Carbon;
use Illuminate\Http\Request;

class CoursEnseignantController extends Controller
{
    public function index(Request $request)
    {
        $enseignant = $this->enseignant($request);
        $date = Carbon::parse($request->query('date', now()));
        $present = Presence::where('enseignant_id', $enseignant->id)
            ->where('date', $date->toDateString())
            ->whereNotNull('heure_arrivee')
            ->exists();

        $cours = EmploiDuTemps::with(['classe', 'discipline'])
            ->where('enseignant_id', $enseignant->id)
            ->where('jour', $date->isoWeekday())
            ->orderBy('heure_debut')
            ->get();

        // Leçons déclarées ce jour, par cours : d'un côté celles du programme
        // (progression_lecon_id → achevée), de l'autre les saisies manuelles.
        $realisees = LeconRealisee::where('enseignant_id', $enseignant->id)
            ->where('date', $date->toDateString())
            ->whereIn('emploi_du_temps_id', $cours->pluck('id'))
            ->get();

        $parProgression = [];
        $manuelles = [];
        foreach ($realisees as $r) {
            if ($r->progression_lecon_id) {
                $parProgression[$r->emploi_du_temps_id][$r->progression_lecon_id] = (bool) $r->achevee;
            } else {
                $manuelles[$r->emploi_du_temps_id][] = [
                    'id' => $r->id,
                    'titre' => $r->titre,
                    'achevee' => (bool) $r->achevee,
                ];
            }
        }

        return response()->json([
            'date' => $date->toDateString(),
            'present' => $present,
            // Quand le pointage est facultatif, l'app enseignant ne verrouille
            // plus l'appel / le cahier de texte derrière la présence du jour.
            'pointage_requis' => PointageParametre::requis(),
            'cours' => $cours->map(fn (EmploiDuTemps $cours) => [
                'emploi_du_temps_id' => $cours->id,
                'classe' => $cours->classe->nom,
                'discipline' => $cours->discipline->nom,
                'heure_debut' => $cours->heure_debut,
                'heure_fin' => $cours->heure_fin,
                'lecons' => $cours->discipline->programmes()
                    ->where('classe_id', $cours->classe_id)
                    ->where('annee_scolaire', AnneeScolaire::pour($date))
                    ->with('lecons')
                    ->first()?->lecons->map(fn ($lecon) => [
                        'id' => $lecon->id,
                        'ordre' => $lecon->ordre,
                        'titre' => $lecon->unite_enseignement,
                        'unite_apprentissage' => $lecon->unite_apprentissage,
                        'duree' => $lecon->duree,
                        'faite' => isset($parProgression[$cours->id][$lecon->id]),
                        'achevee' => $parProgression[$cours->id][$lecon->id] ?? false,
                    ])->values() ?? collect(),
                // Leçons/activités hors fiche de progression, saisies à la main.
                'lecons_manuelles' => $manuelles[$cours->id] ?? [],
            ]),
        ]);
    }

    /** Coche/décoche une leçon du programme comme faite ce jour. */
    public function toggleLecon(Request $request)
    {
        $data = $request->validate([
            'emploi_du_temps_id' => ['required', 'exists:emploi_du_temps,id'],
            'progression_lecon_id' => ['required', 'exists:progression_lecons,id'],
            'date' => ['required', 'date'],
        ]);
        $enseignant = $this->enseignant($request);
        $date = Carbon::parse($data['date']);
        $this->assertPresence($enseignant, $date);
        $cours = $this->coursDeLEnseignant($data['emploi_du_temps_id'], $enseignant);

        $lecon = LeconRealisee::where([
            'enseignant_id' => $enseignant->id,
            'emploi_du_temps_id' => $cours->id,
            'progression_lecon_id' => $data['progression_lecon_id'],
            'date' => $date->toDateString(),
        ])->first();

        if ($lecon) {
            $lecon->delete();

            return response()->json(['faite' => false, 'achevee' => false]);
        }

        $lecon = LeconRealisee::create([
            'enseignant_id' => $enseignant->id,
            'emploi_du_temps_id' => $cours->id,
            'progression_lecon_id' => $data['progression_lecon_id'],
            'date' => $date->toDateString(),
        ]);

        return response()->json(['faite' => true, 'achevee' => false, 'id' => $lecon->id]);
    }

    /**
     * Marque une leçon du programme comme achevée (ou non). « Achevée » implique
     * « faite » : la ligne est créée au besoin, et sa date fait foi comme date
     * de fin de la leçon.
     */
    public function acheverLecon(Request $request)
    {
        $data = $request->validate([
            'emploi_du_temps_id' => ['required', 'exists:emploi_du_temps,id'],
            'progression_lecon_id' => ['required', 'exists:progression_lecons,id'],
            'date' => ['required', 'date'],
            'achevee' => ['required', 'boolean'],
        ]);
        $enseignant = $this->enseignant($request);
        $date = Carbon::parse($data['date']);
        $this->assertPresence($enseignant, $date);
        $cours = $this->coursDeLEnseignant($data['emploi_du_temps_id'], $enseignant);

        $lecon = LeconRealisee::updateOrCreate(
            [
                'enseignant_id' => $enseignant->id,
                'emploi_du_temps_id' => $cours->id,
                'progression_lecon_id' => $data['progression_lecon_id'],
                'date' => $date->toDateString(),
            ],
            ['achevee' => $data['achevee']],
        );

        return response()->json(['faite' => true, 'achevee' => $lecon->achevee, 'id' => $lecon->id]);
    }

    /**
     * Saisit une leçon/activité qui ne figure pas dans la fiche de progression
     * (titre libre), déclarée faite ce jour pour ce cours.
     */
    public function ajouterLeconManuelle(Request $request)
    {
        $data = $request->validate([
            'emploi_du_temps_id' => ['required', 'exists:emploi_du_temps,id'],
            'date' => ['required', 'date'],
            'titre' => ['required', 'string', 'max:255'],
            'achevee' => ['nullable', 'boolean'],
        ]);
        $enseignant = $this->enseignant($request);
        $date = Carbon::parse($data['date']);
        $this->assertPresence($enseignant, $date);
        $cours = $this->coursDeLEnseignant($data['emploi_du_temps_id'], $enseignant);

        $lecon = LeconRealisee::create([
            'enseignant_id' => $enseignant->id,
            'emploi_du_temps_id' => $cours->id,
            'progression_lecon_id' => null,
            'titre' => trim($data['titre']),
            'date' => $date->toDateString(),
            'achevee' => (bool) ($data['achevee'] ?? false),
        ]);

        return response()->json([
            'id' => $lecon->id,
            'titre' => $lecon->titre,
            'achevee' => $lecon->achevee,
        ], 201);
    }

    /** Marque une leçon manuelle comme achevée (ou non). */
    public function acheverLeconManuelle(Request $request)
    {
        $data = $request->validate([
            'id' => ['required', 'integer', 'exists:lecons_realisees,id'],
            'achevee' => ['required', 'boolean'],
        ]);
        $lecon = $this->leconManuelleDeLEnseignant($request, (int) $data['id']);
        $lecon->update(['achevee' => $data['achevee']]);

        return response()->json(['id' => $lecon->id, 'achevee' => $lecon->achevee]);
    }

    /** Supprime une leçon manuelle. */
    public function supprimerLeconManuelle(Request $request)
    {
        $data = $request->validate(['id' => ['required', 'integer', 'exists:lecons_realisees,id']]);
        $this->leconManuelleDeLEnseignant($request, (int) $data['id'])->delete();

        return response()->json(status: 204);
    }

    private function leconManuelleDeLEnseignant(Request $request, int $id): LeconRealisee
    {
        $enseignant = $this->enseignant($request);
        $lecon = LeconRealisee::findOrFail($id);
        abort_unless(
            $lecon->enseignant_id === $enseignant->id && $lecon->progression_lecon_id === null,
            403,
            'Cette leçon ne vous appartient pas.',
        );

        return $lecon;
    }

    private function coursDeLEnseignant(int $emploiDuTempsId, Enseignant $enseignant): EmploiDuTemps
    {
        return EmploiDuTemps::where('id', $emploiDuTempsId)
            ->where('enseignant_id', $enseignant->id)
            ->firstOrFail();
    }

    private function assertPresence(Enseignant $enseignant, Carbon $date): void
    {
        abort_unless(
            ! PointageParametre::requis()
                || Presence::where('enseignant_id', $enseignant->id)
                    ->where('date', $date->toDateString())
                    ->whereNotNull('heure_arrivee')
                    ->exists(),
            403,
            'Présence requise pour déclarer une leçon.',
        );
    }

    private function enseignant(Request $request): Enseignant
    {
        abort_unless($request->user() instanceof Enseignant, 403, 'Authentification enseignant requise.');

        return $request->user();
    }
}
