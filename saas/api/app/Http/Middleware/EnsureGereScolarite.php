<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Réserve les écritures de scolarité (classes, élèves, inscriptions,
 * responsables, transferts, certificats) aux comptes dont l'accréditation gère
 * la scolarité.
 *
 * Englobe `backoffice` : seul un compte d'administration (User) peut passer, et
 * seulement si son accréditation porte `gere_scolarite`. Un rôle purement
 * pédagogique (section « Générale » : des matières et des enseignants, aucune
 * classe) est ainsi bloqué à la création même d'une classe ou d'un élève — ce
 * que le périmètre, qui ne filtre que l'existant, ne garantissait pas.
 */
class EnsureGereScolarite
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        abort_unless($user instanceof User, 403, 'Réservé aux administrateurs.');

        $accreditation = $user->accreditation;

        abort_if(
            $accreditation && ! $accreditation->gereScolarite(),
            403,
            "Votre accréditation ne couvre pas la gestion de la scolarité (classes, élèves, inscriptions).",
        );

        return $next($request);
    }
}
