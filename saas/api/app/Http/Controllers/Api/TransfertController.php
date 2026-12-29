<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Traits\AccessiblesClasses;
use App\Models\Inscription;
use App\Models\Transfert;
use App\Services\AnneeScolaire;
use App\Services\PerimetreEncadrement;
use App\Tenancy\TenantManager;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Transferts vers un autre établissement.
 *
 * Le départ désactive l'inscription de l'année : l'élève sort des listes et des
 * effectifs, mais garde ses notes et ses bulletins.
 */
class TransfertController extends Controller
{
    use AccessiblesClasses;

    /** GET /api/transferts?annee= */
    public function index(Request $request)
    {
        $annee = AnneeScolaire::normalise($request->string('annee')->toString()) ?? AnneeScolaire::courante();
        $classeIds = PerimetreEncadrement::classeIds($request->user());

        return response()->json(
            Transfert::with('inscription.eleve')
                ->where('annee_scolaire', $annee)
                ->when($classeIds !== null, fn ($q) => $q->whereIn('classe_id', $classeIds))
                ->orderByDesc('numero')
                ->get()
                ->map(fn (Transfert $transfert) => $this->presente($transfert))
        );
    }

    /** POST /api/transferts */
    public function store(Request $request, TenantManager $tenants)
    {
        $data = $request->validate([
            'inscription_id' => ['required', 'integer', 'exists:inscriptions,id'],
            'etablissement_destination' => ['required', 'string', 'max:255'],
            'date_depart' => ['required', 'date_format:Y-m-d'],
            'motif' => ['nullable', 'string', 'max:255'],
        ]);

        $code = mb_strtoupper((string) ($tenants->courant()?->code ?? 'DOC'));
        $auteur = $request->user()?->name ?? $request->user()?->nom;

        // Trois essais : deux enregistrements simultanés peuvent s'interbloquer
        // sur les verrous de l'inscription et du dernier numéro.
        $transfert = DB::transaction(function () use ($data, $request, $code, $auteur) {
            $inscription = Inscription::whereKey($data['inscription_id'])->lockForUpdate()->firstOrFail();
            $this->assertPeutAccederClasse($request->user(), $inscription->classe_id);

            if (! $inscription->actif) {
                throw ValidationException::withMessages([
                    'inscription_id' => "Cet élève n'a plus d'inscription active : il est déjà parti.",
                ]);
            }

            $annee = $inscription->annee_scolaire;
            $numero = 1 + (int) Transfert::where('annee_scolaire', $annee)
                ->orderByDesc('numero')
                ->lockForUpdate()
                ->value('numero');

            $inscription->update(['actif' => false]);

            return Transfert::create([
                ...$data,
                'annee_scolaire' => $annee,
                'numero' => $numero,
                'reference' => sprintf('%s-CT-%s-%04d', $code, str_replace('/', '-', $annee), $numero),
                'classe_id' => $inscription->classe_id,
                'nom_complet' => $inscription->eleve->nom_complet,
                'matricule' => $inscription->eleve->matricule_national ?: $inscription->eleve->matricule,
                'classe' => $inscription->classe->nom ?: $inscription->classe->code,
                'enregistre_par' => $auteur,
            ]);
        }, 3);

        return response()->json($this->presente($transfert), 201);
    }

    /** DELETE /api/transferts/{transfert} — annule le départ et réactive l'inscription. */
    public function destroy(Request $request, Transfert $transfert)
    {
        if ($transfert->classe_id !== null) {
            $this->assertPeutAccederClasse($request->user(), $transfert->classe_id);
        } else {
            abort_if(PerimetreEncadrement::classeIds($request->user()) !== null, 403);
        }
        abort_if($transfert->annule_le !== null, 422, 'Ce transfert est déjà annulé.');

        DB::transaction(function () use ($transfert) {
            $transfert->update(['annule_le' => now()]);
            $transfert->inscription?->update(['actif' => true]);
        });

        return response()->json($this->presente($transfert));
    }

    /** @return array<string, mixed> */
    private function presente(Transfert $transfert): array
    {
        $eleve = $transfert->inscription?->eleve;

        return [
            ...$transfert->only([
                'id', 'numero', 'reference', 'nom_complet', 'matricule', 'classe',
                'etablissement_destination', 'motif', 'enregistre_par',
            ]),
            'annee' => $transfert->annee_scolaire,
            'date_depart' => $transfert->date_depart->toDateString(),
            'annule' => $transfert->annule_le !== null,
            // Null si la fiche a été supprimée : le certificat ne s'imprime plus.
            'eleve' => $eleve === null ? null : [
                'nom_complet' => $eleve->nom_complet,
                'sexe' => $eleve->sexe,
                'date_naissance' => $eleve->date_naissance?->toDateString(),
                'lieu_naissance' => $eleve->lieu_naissance,
                'matricule' => $eleve->matricule_national ?: $eleve->matricule,
                'classe' => $transfert->classe,
            ],
        ];
    }
}
