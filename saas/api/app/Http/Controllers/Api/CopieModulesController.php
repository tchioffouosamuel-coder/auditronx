<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Central\Etablissement;
use App\Models\Specialite;
use App\Models\User;
use App\Services\CopieModules;
use App\Tenancy\TenantManager;
use Illuminate\Http\Request;

/**
 * Copie des modules d'une spécialité vers d'autres établissements.
 *
 * Double verrou, côté serveur : réservé au tenant LTM (l'établissement qui
 * tient le référentiel de référence) et à l'accréditation 1 (la Direction).
 * Masquer l'entrée de menu ne suffit pas — l'API reste joignable directement.
 */
class CopieModulesController extends Controller
{
    public function __construct(
        private readonly TenantManager $tenants,
        private readonly CopieModules $copie,
    ) {}

    /** GET /api/specialites/etablissements-cibles — annuaire des cibles possibles. */
    public function etablissements(Request $request)
    {
        $this->garde($request);

        $courant = strtoupper((string) $this->tenants->courant()?->code);

        return response()->json(
            Etablissement::where('statut', Etablissement::STATUT_ACTIF)
                ->orderBy('nom')
                ->get(['code', 'nom'])
                ->reject(fn (Etablissement $e) => strtoupper((string) $e->code) === $courant)
                ->values(),
        );
    }

    /** POST /api/specialites/{specialite}/copier-modules */
    public function copier(Request $request, Specialite $specialite)
    {
        $this->garde($request);

        $data = $request->validate([
            'etablissements' => ['required', 'array', 'min:1'],
            'etablissements.*' => ['string'],
        ]);

        return response()->json([
            'specialite' => $specialite->only(['id', 'code', 'nom']),
            'resultats' => $this->copie->copier($specialite, $data['etablissements']),
        ]);
    }

    private function garde(Request $request): void
    {
        abort_unless(
            strtoupper((string) $this->tenants->courant()?->code) === 'LTM',
            403,
            'La copie des modules est réservée à l’établissement LTM.',
        );

        $user = $request->user();
        abort_unless(
            $user instanceof User && (int) $user->accreditation_id === 1,
            403,
            'Réservé à la Direction (accréditation 1).',
        );
    }
}
