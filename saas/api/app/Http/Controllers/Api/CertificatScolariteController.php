<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Traits\AccessiblesClasses;
use App\Models\CertificatScolarite;
use App\Models\Inscription;
use App\Services\AnneeScolaire;
use App\Services\PerimetreEncadrement;
use App\Tenancy\TenantManager;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Certificats de scolarité : numérotation et registre. Le PDF est composé dans
 * le navigateur, à partir de ce que renvoie [store].
 */
class CertificatScolariteController extends Controller
{
    use AccessiblesClasses;

    /** GET /api/certificats-scolarite?annee= — le registre d'une année. */
    public function index(Request $request)
    {
        $annee = AnneeScolaire::normalise($request->string('annee')->toString()) ?? AnneeScolaire::courante();
        $classeIds = PerimetreEncadrement::classeIds($request->user());

        return response()->json(
            CertificatScolarite::query()
                ->where('annee_scolaire', $annee)
                ->when($classeIds !== null, fn ($q) => $q->whereIn('classe_id', $classeIds))
                ->orderByDesc('numero')
                ->get()
        );
    }

    /**
     * POST /api/certificats-scolarite
     *
     * Attribue un numéro à chaque inscription, dans l'ordre reçu. Une
     * inscription déjà servie garde le sien : réimprimer ne crée pas un second
     * certificat.
     */
    public function store(Request $request, TenantManager $tenants)
    {
        $data = $request->validate([
            'inscription_ids' => ['required', 'array', 'min:1', 'max:500'],
            'inscription_ids.*' => ['integer', 'distinct'],
            'delivre_le' => ['nullable', 'date_format:Y-m-d'],
        ]);

        $inscriptions = Inscription::with(['eleve', 'classe'])
            ->whereIn('id', $data['inscription_ids'])
            ->where('actif', true)
            ->get()
            ->keyBy('id');

        if ($inscriptions->count() !== count($data['inscription_ids'])) {
            throw ValidationException::withMessages([
                'inscription_ids' => "Un des élèves n'a plus d'inscription active : aucun certificat n'a été délivré.",
            ]);
        }

        foreach ($inscriptions->pluck('classe_id')->unique() as $classeId) {
            $this->assertPeutAccederClasse($request->user(), (int) $classeId);
        }

        $code = mb_strtoupper((string) ($tenants->courant()?->code ?? 'DOC'));
        $delivreLe = $data['delivre_le'] ?? now()->toDateString();
        $auteur = $request->user()?->name ?? $request->user()?->nom;

        // Trois essais : deux délivrances simultanées peuvent s'interbloquer
        // sur le verrou qui protège le dernier numéro.
        $certificats = DB::transaction(function () use ($data, $inscriptions, $code, $delivreLe, $auteur) {
            $prochains = [];
            foreach ($inscriptions->pluck('annee_scolaire')->unique()->sort() as $annee) {
                $prochains[$annee] = 1 + (int) CertificatScolarite::where('annee_scolaire', $annee)
                    ->orderByDesc('numero')
                    ->lockForUpdate()
                    ->value('numero');
            }

            $existants = CertificatScolarite::whereIn('inscription_id', $data['inscription_ids'])
                ->get()
                ->keyBy('inscription_id');

            return array_map(function (int $id) use ($inscriptions, $existants, &$prochains, $code, $delivreLe, $auteur) {
                if ($certificat = $existants->get($id)) {
                    $certificat->increment('impressions');

                    return $certificat;
                }

                $inscription = $inscriptions[$id];
                $annee = $inscription->annee_scolaire;
                $numero = $prochains[$annee]++;

                return CertificatScolarite::create([
                    'annee_scolaire' => $annee,
                    'numero' => $numero,
                    'reference' => sprintf('%s-CS-%s-%04d', $code, str_replace('/', '-', $annee), $numero),
                    'inscription_id' => $inscription->id,
                    'classe_id' => $inscription->classe_id,
                    'nom_complet' => $inscription->eleve->nom_complet,
                    'matricule' => $inscription->eleve->matricule_national ?: $inscription->eleve->matricule,
                    'classe' => $inscription->classe->nom ?: $inscription->classe->code,
                    'delivre_le' => $delivreLe,
                    'delivre_par' => $auteur,
                ]);
            }, array_map('intval', $data['inscription_ids']));
        }, 3);

        return response()->json([
            'certificats' => array_map(function (CertificatScolarite $certificat) use ($inscriptions) {
                $inscription = $inscriptions[$certificat->inscription_id];
                $eleve = $inscription->eleve;

                return [
                    'reference' => $certificat->reference,
                    'annee' => $certificat->annee_scolaire,
                    // La fiche actuelle, et non la copie du registre : une
                    // naissance corrigée doit l'être sur la réimpression.
                    'eleve' => [
                        'nom_complet' => $eleve->nom_complet,
                        'sexe' => $eleve->sexe,
                        'date_naissance' => $eleve->date_naissance?->toDateString(),
                        'lieu_naissance' => $eleve->lieu_naissance,
                        'matricule' => $eleve->matricule_national ?: $eleve->matricule,
                        'classe' => $inscription->classe->nom ?: $inscription->classe->code,
                    ],
                ];
            }, $certificats),
        ]);
    }
}
