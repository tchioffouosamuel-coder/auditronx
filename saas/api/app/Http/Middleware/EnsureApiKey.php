<?php

namespace App\Http\Middleware;

use App\Models\ApiKey;
use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Garde des routes `/api/v1` ouvertes aux clés API d'intégration.
 *
 * S'exécute APRÈS `tenant` (IdentifieEtablissement) : la clé est cherchée dans
 * la base de l'établissement courant. Elle authentifie la requête pour le compte
 * (`User`) au nom duquel la clé a été créée — le périmètre de ce compte
 * s'applique donc normalement aux contrôleurs — et refuse si le scope requis par
 * la route n'est pas accordé.
 *
 * Usage : `->middleware('api-key:eleves:read')`.
 */
class EnsureApiKey
{
    public function handle(Request $request, Closure $next, string $scope): Response
    {
        $presentee = $request->header('X-Api-Key');

        if (! $presentee) {
            return $this->refus(401, 'cle_absente', 'Clé API absente : fournissez l’en-tête X-Api-Key.');
        }

        $cle = ApiKey::resoudre($presentee);

        if (! $cle) {
            return $this->refus(401, 'cle_invalide', 'Clé API invalide.');
        }

        if ($cle->estRevoquee()) {
            return $this->refus(401, 'cle_revoquee', 'Cette clé API a été révoquée.');
        }

        if ($cle->estExpiree()) {
            return $this->refus(401, 'cle_expiree', 'Cette clé API a expiré.');
        }

        if (! $cle->couvre($scope)) {
            return $this->refus(403, 'scope_insuffisant', "Cette clé n’a pas le scope requis « {$scope} ».");
        }

        $compte = $cle->user;
        if (! $compte instanceof User) {
            return $this->refus(401, 'cle_sans_compte', 'Le compte associé à cette clé n’existe plus.');
        }

        // Observabilité : dernière utilisation, sans toucher aux timestamps.
        $cle->forceFill(['derniere_utilisation_at' => now()])->saveQuietly();

        // La requête est traitée au nom du compte porteur : les contrôleurs
        // retrouvent leur User (périmètre, filtres) sans changement.
        Auth::setUser($compte);
        $request->setUserResolver(fn () => $compte);

        return $next($request);
    }

    private function refus(int $status, string $erreur, string $message): Response
    {
        return response()->json(['message' => $message, 'erreur' => $erreur], $status);
    }
}
