<?php

namespace App\Services\Assistant;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * GPT, Gemini et DeepSeek : tous trois exposent l'API « chat completions ».
 * Leurs écarts tiennent dans `config/assistant.php`.
 */
class EchangeCompatibleOpenAI implements Echange
{
    /** @var array<int, array<string, mixed>> */
    private array $messages;

    /**
     * @param  array<string, mixed>  $fournisseur
     * @param  array<string, mixed>  $modele
     * @param  array{stable: string, contexte: string}  $consignes
     * @param  array<int, array<string, mixed>>  $outils
     * @param  array<int, array{role: string, texte: string}>  $historique
     */
    public function __construct(
        private readonly array $fournisseur,
        private readonly array $modele,
        array $consignes,
        private readonly array $outils,
        array $historique,
        private readonly int $jetonsMax,
        private readonly int $delai,
    ) {
        // Partie stable en tête : ces fournisseurs mettent le préfixe en cache.
        $this->messages = [
            ['role' => 'system', 'content' => $consignes['stable']."\n\n".$consignes['contexte']],
            ...array_map(fn (array $m) => ['role' => $m['role'], 'content' => $this->contenu($m)], $historique),
        ];
    }

    public function envoyer(): ReponseModele
    {
        try {
            $http = Http::withToken($this->fournisseur['cle'])
                ->acceptJson()
                ->connectTimeout(10)
                ->timeout($this->delai)
                ->post($this->fournisseur['url'].'/chat/completions', [
                    'model' => $this->modele['id'],
                    'messages' => $this->messages,
                    'tools' => array_map(fn (array $o) => ['type' => 'function', 'function' => [
                        'name' => $o['nom'],
                        'description' => $o['description'],
                        'parameters' => $o['schema'],
                    ]], $this->outils),
                    $this->fournisseur['champ_jetons'] => $this->jetonsMax,
                    ...$this->fournisseur['options'],
                ]);
        } catch (ConnectionException $e) {
            throw $this->indisponible(null, $e);
        }

        $message = $http->json('choices.0.message');
        if (! $http->successful() || ! is_array($message)) {
            throw $this->indisponible($http->status());
        }

        // Renvoyé tel quel au tour suivant : Gemini y joint des signatures.
        $this->messages[] = $message;

        $appels = array_map(fn (array $a) => [
            'id' => (string) ($a['id'] ?? ''),
            'nom' => (string) ($a['function']['name'] ?? ''),
            'arguments' => $this->arguments((string) ($a['function']['arguments'] ?? '')),
        ], $message['tool_calls'] ?? []);

        $motif = $http->json('choices.0.finish_reason');

        return new ReponseModele(
            match (true) {
                $motif === 'content_filter' || ! empty($message['refusal']) => ReponseModele::REFUS,
                $motif === 'length' => ReponseModele::TRONQUE,
                $appels !== [] => ReponseModele::OUTILS,
                default => ReponseModele::TERMINE,
            },
            trim((string) ($message['content'] ?? '')),
            $appels,
            $this->usage($http->json('usage') ?? []),
        );
    }

    public function ajouterResultats(array $resultats): void
    {
        foreach ($resultats as $r) {
            $this->messages[] = ['role' => 'tool', 'tool_call_id' => $r['id'], 'content' => $r['contenu']];
        }
    }

    private function contenu(array $message): string|array
    {
        $images = $message['images'] ?? [];
        if ($images === []) return $message['texte'];

        return [
            ['type' => 'text', 'text' => $message['texte']],
            ...array_map(fn (array $image) => [
                'type' => 'image_url',
                'image_url' => ['url' => 'data:'.$image['mime'].';base64,'.$image['contenu']],
            ], $images),
        ];
    }

    /** @return array<string, mixed>|null */
    private function arguments(string $json): ?array
    {
        if (trim($json) === '') {
            return [];
        }

        $arguments = json_decode($json, true);

        return is_array($arguments) ? $arguments : null;
    }

    /**
     * @param  array<string, mixed>  $u
     * @return array{entree: int, cache_lu: int, cache_ecrit: int, sortie: int}
     */
    private function usage(array $u): array
    {
        $entree = (int) ($u['prompt_tokens'] ?? 0);
        $cache = (int) ($u['prompt_tokens_details']['cached_tokens'] ?? $u['prompt_cache_hit_tokens'] ?? 0);

        return [
            'entree' => max(0, $entree - $cache),
            'cache_lu' => $cache,
            'cache_ecrit' => 0,
            // La réflexion est facturée en sortie, mais n'est pas toujours
            // comptée dans `completion_tokens` : le total fait foi.
            'sortie' => max((int) ($u['completion_tokens'] ?? 0), (int) ($u['total_tokens'] ?? 0) - $entree),
        ];
    }

    private function indisponible(?int $statut, ?\Throwable $cause = null): FournisseurIndisponible
    {
        // Ni le corps ni la requête : ils contiennent des données d'élèves.
        Log::warning('Assistant : fournisseur indisponible', [
            'fournisseur' => $this->fournisseur['libelle'],
            'modele' => $this->modele['id'],
            'statut' => $statut,
        ]);

        return new FournisseurIndisponible($this->fournisseur['libelle'], previous: $cause);
    }
}
