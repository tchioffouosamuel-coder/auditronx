<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Eleve;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

/**
 * Photo de la fiche élève (§bulletins APC).
 *
 * La fiche portait déjà `photo_path`, jamais alimenté : ce contrôleur ouvre le
 * téléversement et la suppression. Les fichiers vont sur le disque
 * `public_direct` — comme les photos de pointage ([AttendanceRecorder]) — qui
 * écrit sous `public/tenants/{code}` sans `storage:link` (indisponible en
 * prod), et se trouve donc déjà cloisonné par établissement par le
 * [TenantManager]. L'URL servie est exposée par l'accesseur `photo_url` de
 * [Eleve].
 *
 * Le nom de fichier est bâti sur l'identifiant interne de l'élève, non sur son
 * matricule : l'id ne change jamais, là où un matricule corrigé laisserait un
 * fichier orphelin. Une seule photo par élève, écrasée à chaque envoi.
 */
class ElevePhotoController extends Controller
{
    /** Dossier des photos d'élèves, sous la racine du disque public de l'établissement. */
    private const DOSSIER = 'eleves-photos';

    /** POST /api/eleves/{eleve}/photo */
    public function store(Request $request, Eleve $eleve)
    {
        $request->validate([
            // 10 Mo : même plafond que la prise de vue mobile. Le recadrage et
            // la compression se font côté client avant l'envoi.
            'photo' => ['required', 'image', 'mimes:jpeg,jpg,png', 'max:10240'],
        ], [
            'photo.required' => 'Veuillez sélectionner une photo.',
            'photo.image' => 'Le fichier doit être une image.',
            'photo.mimes' => 'Formats acceptés : JPG, PNG.',
            'photo.max' => 'La photo ne doit pas dépasser 10 Mo.',
        ]);

        $disque = Storage::disk('public_direct');

        // L'ancienne photo est retirée avant d'écrire la nouvelle. Le chemin
        // est reconstruit plutôt que lu dans `photo_path` pour nettoyer aussi
        // un éventuel résidu laissé sous une autre extension.
        $this->supprimeFichier($eleve);

        $chemin = self::DOSSIER.'/'.$eleve->id.'.jpg';
        $disque->put($chemin, file_get_contents($request->file('photo')->getRealPath()));

        $eleve->forceFill([
            'photo_path' => $chemin,
            'photo_updated_at' => now(),
        ])->save();

        return response()->json([
            'photo_path' => $eleve->photo_path,
            'photo_url' => $eleve->fresh()->photo_url,
        ]);
    }

    /** DELETE /api/eleves/{eleve}/photo */
    public function destroy(Eleve $eleve)
    {
        $this->supprimeFichier($eleve);

        $eleve->forceFill([
            'photo_path' => null,
            'photo_updated_at' => null,
        ])->save();

        return response()->json(status: 204);
    }

    /** Retire le fichier photo de l'élève du disque, s'il existe. */
    private function supprimeFichier(Eleve $eleve): void
    {
        if (! $eleve->photo_path) {
            return;
        }

        $disque = Storage::disk('public_direct');

        if ($disque->exists($eleve->photo_path)) {
            $disque->delete($eleve->photo_path);
        }
    }
}
