<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ApiKey;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Gestion des clés API d'intégration (backoffice, accès total).
 *
 * Le secret complet n'est renvoyé qu'à la création et à la rotation — il n'est
 * jamais restocké ni relisible. Les clés agissent pour le compte qui les crée.
 */
class ApiKeyController extends Controller
{
    public function index()
    {
        return response()->json(
            ApiKey::with('user:id,name')
                ->orderByDesc('created_at')
                ->get(['id', 'user_id', 'nom', 'prefixe', 'scopes', 'derniere_utilisation_at', 'expire_le', 'revoquee_le', 'created_at'])
        );
    }

    public function store(Request $request)
    {
        $data = $this->valide($request);

        [$cle, $secret] = ApiKey::generer(
            $request->user(),
            $data['nom'],
            $data['scopes'],
            $this->codeTenant(),
            $data['expire_le'] ?? null,
        );

        // Le secret complet, montré UNE SEULE FOIS.
        return response()->json([
            'cle' => $cle->only(['id', 'nom', 'prefixe', 'scopes', 'expire_le', 'created_at']),
            'secret' => $secret,
        ], 201);
    }

    public function update(Request $request, ApiKey $apiKey)
    {
        $data = $request->validate([
            'nom' => ['sometimes', 'string', 'max:255'],
            'scopes' => ['sometimes', 'array', 'min:1'],
            'scopes.*' => [Rule::in(ApiKey::SCOPES)],
        ]);

        if (isset($data['scopes'])) {
            $data['scopes'] = array_values($data['scopes']);
        }

        $apiKey->update($data);

        return response()->json($apiKey->only(['id', 'nom', 'prefixe', 'scopes', 'expire_le', 'revoquee_le']));
    }

    /** POST /api/api-keys/{apiKey}/rotate — régénère le secret (renvoyé une seule fois). */
    public function rotate(ApiKey $apiKey)
    {
        $secret = $apiKey->regenerer($this->codeTenant());

        return response()->json([
            'cle' => $apiKey->only(['id', 'nom', 'prefixe', 'scopes']),
            'secret' => $secret,
        ]);
    }

    /** Révoque la clé (elle reste listée, barrée) plutôt que de l'effacer. */
    public function destroy(ApiKey $apiKey)
    {
        $apiKey->forceFill(['revoquee_le' => now()])->save();

        return response()->json(status: 204);
    }

    /** @return array<string, mixed> */
    private function valide(Request $request): array
    {
        return $request->validate([
            'nom' => ['required', 'string', 'max:255'],
            'scopes' => ['required', 'array', 'min:1'],
            'scopes.*' => [Rule::in(ApiKey::SCOPES)],
            'expire_le' => ['nullable', 'date', 'after:today'],
        ]);
    }

    /** Code de l'établissement courant (préfixe lisible de la clé). */
    private function codeTenant(): ?string
    {
        return app()->bound('auditron.etablissement')
            ? app('auditron.etablissement')->code
            : null;
    }
}
