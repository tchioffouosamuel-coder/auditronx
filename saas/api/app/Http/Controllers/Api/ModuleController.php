<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Module;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Référentiel APC : les modules d'une spécialité, par niveau et par bloc.
 *
 * Le gros de la saisie se fait par import du classeur de l'organisation
 * pédagogique (ReferentielApcController) ; ces routes servent à corriger ce
 * que le classeur ne porte pas — les crédits, surtout, absents du document —
 * et à renommer les codes fabriqués à l'import.
 */
class ModuleController extends Controller
{
    public function index(Request $request)
    {
        $modules = Module::with('specialite:id,code,nom')
            ->when($request->filled('specialite_id'), fn ($q) => $q->where('specialite_id', $request->integer('specialite_id')))
            ->when($request->filled('niveau'), fn ($q) => $q->where('niveau', $request->string('niveau')->toString()))
            ->when($request->filled('bloc'), fn ($q) => $q->where('bloc', $request->string('bloc')->toString()))
            ->ordreBulletin()
            ->paginate(200);

        return response()->json($modules);
    }

    /** Blocs du bulletin, dans l'ordre d'impression — alimente les listes déroulantes. */
    public function blocs()
    {
        return response()->json(
            collect(Module::BLOCS)->map(fn (string $libelle, string $cle) => [
                'valeur' => $cle,
                'libelle' => $libelle,
            ])->values()
        );
    }

    public function store(Request $request)
    {
        return response()->json(Module::create($this->valide($request)), 201);
    }

    public function show(Module $module)
    {
        return response()->json($module->load('specialite:id,code,nom'));
    }

    public function update(Request $request, Module $module)
    {
        $module->update($this->valide($request, $module));

        return response()->json($module->load('specialite:id,code,nom'));
    }

    public function destroy(Module $module)
    {
        $module->delete();

        return response()->json(status: 204);
    }

    /**
     * POST /api/modules/bulk-delete — supprime plusieurs modules d'un coup.
     *
     * La liste de sélection de l'écran Référentiel : cocher quarante lignes
     * fabriquées à l'import et les retirer sans quarante confirmations.
     */
    public function bulkDelete(Request $request)
    {
        $data = $request->validate([
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['integer', 'exists:modules,id'],
        ]);

        $supprimes = Module::whereIn('id', $data['ids'])->delete();

        return response()->json(['supprimes' => $supprimes]);
    }

    /**
     * POST /api/modules/bulk-update — pose la même valeur d'une colonne sur
     * plusieurs modules (crédit, niveau, spécialité, bloc…).
     *
     * Deux colonnes entrent dans la clé d'unicité d'un module (spécialité +
     * niveau, pour un code donné) : les déplacer en masse peut faire entrer en
     * collision deux codes jusque-là séparés. On le détecte avant d'écrire et
     * on refuse la bascule entière en nommant les codes fautifs, plutôt que de
     * laisser la base rejeter la requête à mi-chemin ou créer des doublons.
     */
    public function bulkUpdate(Request $request)
    {
        $champs = [
            'specialite_id' => ['required', 'integer', 'exists:specialites,id'],
            'niveau' => ['required', 'string', 'max:50'],
            'bloc' => ['required', 'string', Rule::in(array_keys(Module::BLOCS))],
            'volume_horaire' => ['nullable', 'integer', 'min:0', 'max:9999'],
            'credit' => ['nullable', 'integer', 'min:0', 'max:999'],
            'ordre' => ['nullable', 'integer', 'min:0', 'max:999'],
            'discipline_id' => ['nullable', 'integer', 'exists:disciplines,id'],
        ];

        $data = $request->validate([
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['integer', 'exists:modules,id'],
            'champ' => ['required', 'string', Rule::in(array_keys($champs))],
            // La valeur est validée selon la colonne visée ; `present` autorise
            // le vide pour les colonnes nullable (effacer un crédit, un VH).
            'valeur' => array_merge(['present'], $champs[$request->input('champ')] ?? []),
        ]);

        $champ = $data['champ'];
        $valeur = $data['valeur'] === '' ? null : $data['valeur'];

        if (in_array($champ, ['specialite_id', 'niveau'], true)) {
            if ($conflit = $this->collisionsBulk($data['ids'], $champ, $valeur)) {
                return response()->json([
                    'message' => $conflit,
                    'errors' => ['valeur' => [$conflit]],
                ], 422);
            }
        }

        $modifies = Module::whereIn('id', $data['ids'])->update([$champ => $valeur]);

        return response()->json(['modifies' => $modifies]);
    }

    /**
     * Le message de collision si déplacer la sélection sur `$champ = $valeur`
     * amènerait deux modules à partager le triplet (spécialité, niveau, code),
     * sinon `null`. On compare la sélection à elle-même et au reste de la base.
     *
     * @param  array<int, int>  $ids
     */
    private function collisionsBulk(array $ids, string $champ, mixed $valeur): ?string
    {
        $cibles = Module::whereIn('id', $ids)->get(['id', 'specialite_id', 'niveau', 'code']);

        // Triplet d'arrivée de chaque module sélectionné.
        $apres = $cibles->map(fn (Module $m) => [
            'id' => $m->id,
            'specialite_id' => $champ === 'specialite_id' ? (int) $valeur : $m->specialite_id,
            'niveau' => $champ === 'niveau' ? (string) $valeur : $m->niveau,
            'code' => $m->code,
        ]);

        $cle = fn (array $t) => $t['specialite_id'].'|'.mb_strtolower(trim($t['niveau'])).'|'.mb_strtolower(trim($t['code']));

        // Collisions à l'intérieur de la sélection.
        $doublons = $apres->groupBy($cle)->filter(fn ($g) => $g->count() > 1);
        if ($doublons->isNotEmpty()) {
            $codes = $doublons->flatten(1)->pluck('code')->unique()->implode(', ');
            return "Déplacement impossible : plusieurs modules sélectionnés porteraient le même code (« {$codes} ») dans la même spécialité et le même niveau.";
        }

        // Collisions avec un module hors sélection.
        foreach ($apres as $t) {
            $existe = Module::where('specialite_id', $t['specialite_id'])
                ->whereRaw('lower(niveau) = ?', [mb_strtolower(trim($t['niveau']))])
                ->whereRaw('lower(code) = ?', [mb_strtolower(trim($t['code']))])
                ->whereNotIn('id', $ids)
                ->exists();

            if ($existe) {
                return "Déplacement impossible : le code « {$t['code']} » existe déjà dans la spécialité et le niveau visés.";
            }
        }

        return null;
    }

    /** @return array<string, mixed> */
    private function valide(Request $request, ?Module $module = null): array
    {
        $data = $request->validate([
            'specialite_id' => ['required', 'integer', 'exists:specialites,id'],
            'niveau' => ['required', 'string', 'max:50'],
            'code' => [
                'required',
                'string',
                'max:50',
                // Un même code vit légitimement dans plusieurs spécialités et
                // sur plusieurs niveaux : l'unicité ne vaut qu'à l'intérieur
                // d'un couple spécialité/niveau.
                Rule::unique('modules', 'code')
                    ->where('specialite_id', $request->integer('specialite_id'))
                    ->where('niveau', $request->string('niveau')->toString())
                    ->ignore($module?->id),
            ],
            'intitule' => ['required', 'string', 'max:255'],
            'bloc' => ['required', 'string', Rule::in(array_keys(Module::BLOCS))],
            'volume_horaire' => ['nullable', 'integer', 'min:0', 'max:9999'],
            'credit' => ['nullable', 'integer', 'min:0', 'max:999'],
            'ordre' => ['nullable', 'integer', 'min:0', 'max:999'],
            'discipline_id' => ['nullable', 'integer', 'exists:disciplines,id'],
        ]);

        $data['ordre'] = $data['ordre'] ?? 0;

        return $data;
    }
}
