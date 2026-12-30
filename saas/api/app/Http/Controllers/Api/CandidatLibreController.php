<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\CandidatLibre;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Candidats libres (§photos & carte scolaire).
 *
 * Fiche autonome (aucune classe) : il n'y a pas de périmètre d'encadrement à
 * appliquer, contrairement aux élèves. Lecture ouverte à tout compte
 * authentifié, écriture réservée au backoffice de scolarité (middleware de
 * route). Réponses JSON directes, comme le reste du chantier (pas de Resource).
 */
class CandidatLibreController extends Controller
{
    public function index(Request $request)
    {
        $candidats = CandidatLibre::query()
            ->when($request->filled('q'), function ($q) use ($request) {
                $recherche = '%'.$request->string('q')->toString().'%';
                $q->where(fn ($w) => $w->where('nom', 'like', $recherche)
                    ->orWhere('prenoms', 'like', $recherche)
                    ->orWhere('numero_candidat', 'like', $recherche));
            })
            ->orderBy('nom')
            ->orderBy('prenoms')
            ->paginate(50);

        return response()->json($candidats);
    }

    public function store(Request $request)
    {
        $candidat = CandidatLibre::create($this->valide($request));

        return response()->json($candidat, 201);
    }

    public function show(CandidatLibre $candidatLibre)
    {
        return response()->json($candidatLibre);
    }

    public function update(Request $request, CandidatLibre $candidatLibre)
    {
        $candidatLibre->update($this->valide($request));

        return response()->json($candidatLibre);
    }

    public function destroy(CandidatLibre $candidatLibre)
    {
        // La photo part avec la fiche : on la retire du disque avant de
        // supprimer l'enregistrement, pour ne pas laisser de fichier orphelin.
        if ($candidatLibre->photo_path) {
            $disque = \Illuminate\Support\Facades\Storage::disk('public_direct');
            if ($disque->exists($candidatLibre->photo_path)) {
                $disque->delete($candidatLibre->photo_path);
            }
        }

        $candidatLibre->delete();

        return response()->json(status: 204);
    }

    /** @return array<string, mixed> */
    private function valide(Request $request): array
    {
        // Même tolérance de format que les élèves : la date peut arriver au
        // format camerounais (16/08/2010), normalisée en ISO avant validation.
        $request->merge(['date_naissance' => self::dateIso($request->input('date_naissance'))]);

        return $request->validate([
            'numero_candidat' => ['nullable', 'string', 'max:50'],
            'nom' => ['required', 'string', 'max:255'],
            'prenoms' => ['nullable', 'string', 'max:255'],
            'sexe' => ['nullable', Rule::in(CandidatLibre::SEXES)],
            'date_naissance' => ['nullable', 'date'],
            'lieu_naissance' => ['nullable', 'string', 'max:255'],
            'telephone' => ['nullable', 'string', 'max:30'],
            'examen' => ['nullable', 'string', 'max:255'],
            'serie' => ['nullable', 'string', 'max:255'],
        ]);
    }

    /**
     * Normalise une date vers `Y-m-d`. Accepte l'ISO tel quel et les formats
     * jour-premier séparés par `/`, `-` ou `.`. Rend la valeur inchangée sinon
     * — la règle `date` tranchera. (Reprise d'[EleveController::dateIso].)
     */
    private static function dateIso(mixed $valeur): mixed
    {
        if (! is_string($valeur) || trim($valeur) === '') {
            return $valeur;
        }

        $valeur = trim($valeur);

        if (preg_match('#^(\d{1,2})[/.\-](\d{1,2})[/.\-](\d{4})$#', $valeur, $m)) {
            $date = \DateTimeImmutable::createFromFormat('!d-m-Y', "{$m[1]}-{$m[2]}-{$m[3]}");
            $erreurs = \DateTimeImmutable::getLastErrors();

            if ($date !== false && (! $erreurs || ($erreurs['warning_count'] === 0 && $erreurs['error_count'] === 0))) {
                return $date->format('Y-m-d');
            }
        }

        return $valeur;
    }
}
