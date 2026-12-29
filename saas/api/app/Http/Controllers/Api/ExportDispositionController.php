<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ExportDisposition;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Dispositions d'export réutilisables : la sélection ordonnée de colonnes
 * qu'un utilisateur enregistre pour la retrouver au prochain export d'une
 * liste. Partagées entre les postes de l'établissement (table tenant), à côté
 * du modèle prédéfini que le client propose toujours.
 *
 * Volontairement minces : le format du fichier (Excel / PDF / Word) et la
 * génération sont entièrement côté client ; le serveur ne garde que la
 * disposition des colonnes.
 */
class ExportDispositionController extends Controller
{
    /** GET /api/export-dispositions?contexte=eleves — les dispositions d'un contexte. */
    public function index(Request $request): JsonResponse
    {
        $contexte = $request->string('contexte')->toString();

        $dispositions = ExportDisposition::query()
            ->when($contexte !== '', fn ($q) => $q->where('contexte', $contexte))
            ->orderBy('nom')
            ->get(['id', 'contexte', 'nom', 'colonnes', 'updated_at']);

        return response()->json($dispositions);
    }

    /**
     * POST /api/export-dispositions — enregistre (ou remplace) une disposition.
     *
     * La clé métier est (contexte, nom) : réenregistrer sous un nom existant
     * met à jour la disposition plutôt que d'en empiler une seconde identique.
     */
    public function store(Request $request): JsonResponse
    {
        $data = $this->valide($request);

        $disposition = ExportDisposition::updateOrCreate(
            ['contexte' => $data['contexte'], 'nom' => $data['nom']],
            ['colonnes' => $data['colonnes']],
        );

        return response()->json($disposition, $disposition->wasRecentlyCreated ? 201 : 200);
    }

    /** PUT /api/export-dispositions/{disposition} — renomme ou redéfinit les colonnes. */
    public function update(Request $request, ExportDisposition $disposition): JsonResponse
    {
        $disposition->update($this->valide($request));

        return response()->json($disposition);
    }

    /** DELETE /api/export-dispositions/{disposition}. */
    public function destroy(ExportDisposition $disposition): JsonResponse
    {
        $disposition->delete();

        return response()->json(status: 204);
    }

    /** @return array{contexte: string, nom: string, colonnes: array<int, string>} */
    private function valide(Request $request): array
    {
        return $request->validate([
            'contexte' => ['required', 'string', 'max:64'],
            'nom' => ['required', 'string', 'max:120'],
            'colonnes' => ['required', 'array', 'min:1'],
            'colonnes.*' => ['string', 'max:64'],
        ]);
    }
}
