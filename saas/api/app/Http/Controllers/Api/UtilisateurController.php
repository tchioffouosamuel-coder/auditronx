<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;

/**
 * Comptes backoffice (`User`) et leur accréditation.
 *
 * C'est par ici que la Direction crée les comptes de l'équipe — dont ceux de la
 * « Conception » (accès technique). Réservé, comme les accréditations, aux
 * comptes à accès total (middleware `accreditation-admin`) : donner une
 * accréditation, c'est donner un périmètre, et seul un rôle qui voit tout peut
 * en décider.
 */
class UtilisateurController extends Controller
{
    public function index()
    {
        return response()->json(
            // `groupe` sert à l'écran à masquer la suppression d'un compte à
            // accès total (voir estAccesTotal / la protection dans destroy).
            // Tous les comptes : backoffice ET enseignants liés (ces derniers
            // repérés côté écran par `enseignant_id`, pour les distinguer et
            // protéger leur suppression — ils se gèrent sous Personnel).
            User::with('accreditation:id,label,groupe')
                ->orderBy('name')
                ->get(['id', 'name', 'email', 'accreditation_id', 'enseignant_id']),
        );
    }

    public function store(Request $request)
    {
        $data = $this->valide($request);
        $data['password'] = Hash::make($data['password']);

        $user = User::create($data);

        return response()->json($user->load('accreditation:id,label'), 201);
    }

    public function show(User $utilisateur)
    {
        return response()->json($utilisateur->load('accreditation:id,label'));
    }

    public function update(Request $request, User $utilisateur)
    {
        $data = $this->valide($request, $utilisateur);

        // Mot de passe vide à l'édition : on garde l'actuel plutôt que de le
        // remplacer par un hash de chaîne vide.
        if (empty($data['password'])) {
            unset($data['password']);
        } else {
            $data['password'] = Hash::make($data['password']);
        }

        $utilisateur->update($data);

        return response()->json($utilisateur->load('accreditation:id,label'));
    }

    public function destroy(Request $request, User $utilisateur)
    {
        // Se supprimer soi-même fermerait la session en cours et pourrait
        // retirer le dernier compte à accès total.
        abort_if(
            $request->user()?->id === $utilisateur->id,
            422,
            'Vous ne pouvez pas supprimer votre propre compte.',
        );

        // Un compte administrateur (accès total) est protégé : l'écran masque
        // déjà l'action, l'API la refuse aussi. Pour le retirer, on lui ôte
        // d'abord l'accès total.
        abort_if(
            $utilisateur->accreditation?->estAccesTotal() ?? false,
            422,
            "Un compte administrateur ne peut pas être supprimé. Retirez-lui d'abord l'accès total.",
        );

        $utilisateur->delete();

        return response()->json(status: 204);
    }

    /** @return array<string, mixed> */
    private function valide(Request $request, ?User $utilisateur = null): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($utilisateur?->id)],
            // Requis à la création, facultatif à l'édition (vide = inchangé).
            'password' => [$utilisateur ? 'nullable' : 'required', 'string', 'min:8'],
            'accreditation_id' => ['nullable', 'integer', 'exists:accreditations,id'],
        ]);
    }
}
