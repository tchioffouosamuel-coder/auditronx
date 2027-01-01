<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AssistantConsommation;
use App\Models\AssistantConversation;
use App\Models\AssistantMessage;
use App\Services\Assistant\Assistant;
use App\Services\Assistant\CatalogueModeles;
use App\Services\Assistant\FournisseurIndisponible;
use App\Support\Audit;
use App\Tenancy\TenantManager;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Assistant IA (backoffice, lecture seule). Une conversation n'est visible que
 * de son auteur.
 */
class AssistantController extends Controller
{
    public function __construct(
        private readonly CatalogueModeles $modeles,
        private readonly TenantManager $tenants,
    ) {}

    /** GET /api/assistant — état, modèles disponibles et conversations. */
    public function index(Request $request)
    {
        if (! $this->estActif()) {
            return response()->json(['actif' => false]);
        }

        $mois = AssistantConsommation::duMois();

        return response()->json([
            'actif' => true,
            'modele_defaut' => $this->modeles->defaut(),
            'modeles' => collect($this->modeles->disponibles())->map(fn (array $m, string $code) => [
                'code' => $code,
                'libelle' => $m['libelle'],
                'fournisseur' => config("assistant.fournisseurs.{$m['fournisseur']}.libelle"),
            ])->values(),
            'demandes' => $mois->demandes,
            'demandes_max' => config('assistant.limites.demandes_par_mois'),
            'conversations' => $this->miennes($request)->latest('updated_at')->limit(50)->get(['id', 'titre', 'updated_at']),
        ]);
    }

    /** GET /api/assistant/conversations/{id} */
    public function show(Request $request, int $conversation)
    {
        $this->exigeActif();

        return response()->json($this->miennes($request)
            ->with('messages:id,conversation_id,role,contenu,documents,modele,created_at')
            ->findOrFail($conversation));
    }

    /** DELETE /api/assistant/conversations/{id} */
    public function destroy(Request $request, int $conversation)
    {
        $this->exigeActif();
        $this->miennes($request)->findOrFail($conversation)->delete();

        return response()->json(status: 204);
    }

    /** POST /api/assistant/messages {message, conversation_id?, modele?} */
    public function store(Request $request, Assistant $assistant)
    {
        $this->exigeActif();

        $data = $request->validate([
            'message' => ['required', 'string', 'max:4000'],
            'conversation_id' => ['nullable', 'integer'],
            'modele' => ['nullable', 'string', Rule::in(array_keys($this->modeles->disponibles()))],
        ]);
        $limites = config('assistant.limites');

        $cle = 'assistant:'.$this->tenants->exigeCourant()->code.':'.$request->user()->id;
        abort_unless(
            RateLimiter::attempt($cle, $limites['demandes_par_minute'], fn () => true),
            429,
            'Trop de demandes à la suite : patientez une minute.',
        );

        $conversation = isset($data['conversation_id'])
            ? $this->miennes($request)->findOrFail($data['conversation_id'])
            : null;

        abort_unless(
            AssistantConsommation::reserver($limites['demandes_par_mois'], $limites['cout_par_mois_usd']),
            429,
            'Le quota mensuel de l’assistant est atteint pour votre établissement.',
        );

        $conversation ??= AssistantConversation::create([
            'user_id' => $request->user()->id,
            'titre' => Str::limit(Str::squish($data['message']), 80),
        ]);
        $conversation->messages()->create(['role' => AssistantMessage::UTILISATEUR, 'contenu' => $data['message']]);
        $conversation->touch();

        // Plusieurs appels au modèle peuvent s'enchaîner.
        set_time_limit($limites['duree_secondes'] + 2 * $limites['delai_appel_secondes'] + 30);

        try {
            $reponse = $assistant->repondre($request, $conversation, $data['modele'] ?? $this->modeles->defaut());
        } catch (FournisseurIndisponible $e) {
            return response()->json([
                'message' => "Le service {$e->getMessage()} ne répond pas. Réessayez dans un instant ou choisissez un autre modèle.",
                'conversation_id' => $conversation->id,
            ], 503);
        }

        // Le journal retient qui a consulté quoi, pas le texte de la conversation.
        Audit::enregistrer('assistant.demande', null, [], [
            'conversation_id' => $conversation->id,
            'modele' => $reponse->modele,
            'outils' => array_column($reponse->outils ?? [], 'nom'),
        ], 200);

        return response()->json([
            'conversation' => $conversation->only(['id', 'titre', 'updated_at']),
            'message' => $reponse->only(['id', 'role', 'contenu', 'documents', 'modele', 'created_at']),
        ]);
    }

    private function miennes(Request $request)
    {
        return AssistantConversation::query()->where('user_id', $request->user()->id);
    }

    /** Établissement autorisé, et au moins une clé de fournisseur configurée. */
    private function estActif(): bool
    {
        $autorises = array_map('strtoupper', config('assistant.etablissements'));
        $code = strtoupper($this->tenants->exigeCourant()->code);

        return (in_array('*', $autorises, true) || in_array($code, $autorises, true))
            && $this->modeles->disponibles() !== [];
    }

    private function exigeActif(): void
    {
        abort_unless($this->estActif(), 403, 'L’assistant n’est pas activé pour cet établissement.');
    }
}
