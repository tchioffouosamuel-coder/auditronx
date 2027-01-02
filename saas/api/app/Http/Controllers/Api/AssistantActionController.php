<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Traits\AccessiblesClasses;
use App\Models\AssistantConversation;
use App\Models\AssistantMessage;
use App\Models\Classe;
use App\Models\ClasseDiscipline;
use App\Models\Enseignant;
use App\Models\User;
use App\Support\Audit;
use App\Tenancy\TenantManager;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Exécute, après confirmation explicite, une action préparée par l'assistant. */
class AssistantActionController extends Controller
{
    use AccessiblesClasses;

    public function __construct(private readonly TenantManager $tenants) {}

    public function decider(Request $request, int $message, int $action)
    {
        $this->exigeAccesAssistant($request);
        $data = $request->validate(['decision' => ['required', 'in:confirmer,annuler']]);

        [$assistantMessage, $resultat] = DB::transaction(function () use ($request, $message, $action, $data) {
            $conversation = AssistantConversation::query()
                ->where('user_id', $request->user()->id)
                ->whereHas('messages', fn ($q) => $q->whereKey($message))
                ->firstOrFail();
            $assistantMessage = $conversation->messages()
                ->whereKey($message)->where('role', AssistantMessage::ASSISTANT)
                ->lockForUpdate()->firstOrFail();
            $actions = $assistantMessage->actions ?? [];
            abort_unless(array_key_exists($action, $actions), 404, 'Action introuvable.');
            $proposition = $actions[$action];

            if (($proposition['statut'] ?? null) !== 'en_attente') {
                abort(409, 'Cette action a déjà été traitée.');
            }

            if ($data['decision'] === 'annuler') {
                $proposition['statut'] = 'annulee';
                $proposition['traitee_le'] = now()->toIso8601String();
                $actions[$action] = $proposition;
                $assistantMessage->actions = array_values($actions);
                $assistantMessage->save();

                return [$assistantMessage, 'Aucune modification n’a été effectuée.'];
            }

            abort_unless(($proposition['type'] ?? null) === 'affecter_enseignant_matiere', 422, 'Type d’action non pris en charge.');
            $ligne = ClasseDiscipline::query()->lockForUpdate()->findOrFail($proposition['classe_discipline_id']);
            abort_unless((int) $ligne->classe_id === (int) $proposition['classe_id']
                && (int) $ligne->discipline_id === (int) $proposition['discipline_id'], 409, 'La matière de cette classe a changé depuis la proposition.');
            $this->assertPeutAccederClasse($request->user(), (int) $ligne->classe_id);
            $classe = Classe::findOrFail($ligne->classe_id);
            abort_unless($classe->systeme_notation === Classe::SYSTEME_CLASSIQUE, 422, 'Cette affectation concerne une classe classique.');
            $enseignant = Enseignant::findOrFail($proposition['enseignant_id_apres']);

            if ((int) ($ligne->enseignant_id ?? 0) !== (int) ($proposition['enseignant_id_avant'] ?? 0)) {
                abort(409, 'L’enseignant de cette matière a déjà changé. Rechargez la conversation avant de réessayer.');
            }

            $ligne->enseignant_id = $enseignant->id;
            $ligne->save();
            Audit::enregistrer('assistant.affectation_confirmee', $ligne, [
                'enseignant_id' => [
                    'avant' => $proposition['enseignant_id_avant'],
                    'apres' => $enseignant->id,
                ],
            ], [
                'assistant_message_id' => $assistantMessage->id,
                'classe_id' => $classe->id,
                'discipline_id' => $ligne->discipline_id,
                'confirmation_explicite' => true,
            ]);
            $proposition['statut'] = 'confirmee';
            $proposition['traitee_le'] = now()->toIso8601String();
            $actions[$action] = $proposition;
            $assistantMessage->actions = array_values($actions);
            $assistantMessage->save();

            return [$assistantMessage, "Affectation enregistrée : {$enseignant->nom} est affecté à {$ligne->discipline()->value('nom')} en {$classe->nom}."];
        });

        return response()->json([
            'message' => $assistantMessage->only(['id', 'actions']),
            'resultat' => $resultat,
        ]);
    }

    private function exigeAccesAssistant(Request $request): void
    {
        $user = $request->user();
        abort_unless($user instanceof User && $this->tenants->exigeCourant()->assistantAutorise((int) $user->id), 403, 'L’assistant IA n’est pas autorisé pour ce compte.');
    }
}
