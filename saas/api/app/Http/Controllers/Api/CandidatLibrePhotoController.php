<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\CandidatLibre;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

/**
 * Photo d'un candidat libre (§photos & carte scolaire).
 *
 * Même mécanique que la photo de fiche élève ([ElevePhotoController]) : disque
 * `public_direct` (cloisonné par établissement via [TenantManager]), fichier
 * nommé sur l'identifiant interne du candidat — l'id ne change jamais, là où un
 * numéro corrigé laisserait un fichier orphelin. Une seule photo par candidat,
 * écrasée à chaque envoi. L'URL servie est exposée par l'accesseur `photo_url`.
 */
class CandidatLibrePhotoController extends Controller
{
    /** Dossier des photos de candidats, sous la racine du disque public de l'établissement. */
    private const DOSSIER = 'candidats-libres-photos';

    /** POST /api/candidats-libres/{candidatLibre}/photo */
    public function store(Request $request, CandidatLibre $candidatLibre)
    {
        $request->validate([
            'photo' => ['required', 'image', 'mimes:jpeg,jpg,png', 'max:10240'],
        ], [
            'photo.required' => 'Veuillez sélectionner une photo.',
            'photo.image' => 'Le fichier doit être une image.',
            'photo.mimes' => 'Formats acceptés : JPG, PNG.',
            'photo.max' => 'La photo ne doit pas dépasser 10 Mo.',
        ]);

        $disque = Storage::disk('public_direct');

        $this->supprimeFichier($candidatLibre);

        $chemin = self::DOSSIER.'/'.$candidatLibre->id.'.jpg';
        $disque->put($chemin, file_get_contents($request->file('photo')->getRealPath()));

        $candidatLibre->forceFill([
            'photo_path' => $chemin,
            'photo_updated_at' => now(),
        ])->save();

        return response()->json([
            'photo_path' => $candidatLibre->photo_path,
            'photo_url' => $candidatLibre->fresh()->photo_url,
        ]);
    }

    /** DELETE /api/candidats-libres/{candidatLibre}/photo */
    public function destroy(CandidatLibre $candidatLibre)
    {
        $this->supprimeFichier($candidatLibre);

        $candidatLibre->forceFill([
            'photo_path' => null,
            'photo_updated_at' => null,
        ])->save();

        return response()->json(status: 204);
    }

    /** Retire le fichier photo du candidat du disque, s'il existe. */
    private function supprimeFichier(CandidatLibre $candidatLibre): void
    {
        if (! $candidatLibre->photo_path) {
            return;
        }

        $disque = Storage::disk('public_direct');

        if ($disque->exists($candidatLibre->photo_path)) {
            $disque->delete($candidatLibre->photo_path);
        }
    }
}
