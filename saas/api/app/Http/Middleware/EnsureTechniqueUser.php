<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Réserve une route aux détails techniques (appareils, bornes, points QR,
 * firmwares, WiFi des bornes) : un compte admin (User) dont l'accréditation
 * porte le drapeau `acces_technique`.
 *
 * Plus strict que `backoffice` : la Direction (accès total) n'y passe pas sans
 * le drapeau. Seule l'accréditation « Conception » l'ouvre. L'enregistrement
 * côté serveur est indispensable — masquer l'entrée de menu ne protège rien,
 * l'API reste joignable directement.
 */
class EnsureTechniqueUser
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        abort_unless(
            $user instanceof User && $user->accreditation?->aAccesTechnique(),
            403,
            'Réservé aux accréditations techniques (Conception).',
        );

        return $next($request);
    }
}
