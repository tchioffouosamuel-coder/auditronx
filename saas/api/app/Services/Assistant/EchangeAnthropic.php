<?php

namespace App\Services\Assistant;

use Anthropic\Client;
use Anthropic\Core\Exceptions\AnthropicException;
use Anthropic\Core\Exceptions\APIStatusException;
use GuzzleHttp\Client as GuzzleClient;
use Illuminate\Support\Facades\Log;

/** Claude, par le SDK PHP officiel. */
class EchangeAnthropic implements Echange
{
    private Client $client;

    /** @var array<int, array<string, mixed>> */
    private array $messages;

    /**
     * @param  array<string, mixed>  $modele
     * @param  array{stable: string, contexte: string}  $consignes
     * @param  array<int, array<string, mixed>>  $outils
     * @param  array<int, array{role: string, texte: string}>  $historique
     */
    public function __construct(
        string $cle,
        private readonly array $modele,
        private readonly array $consignes,
        private readonly array $outils,
        array $historique,
        private readonly int $jetonsMax,
        int $delai,
    ) {
        $this->client = new Client(apiKey: $cle, requestOptions: [
            'transporter' => app()->makeWith(GuzzleClient::class, ['config' => ['timeout' => $delai]]),
            'maxRetries' => 1,
        ]);

        $this->messages = array_map(
            fn (array $m) => ['role' => $m['role'], 'content' => $this->contenu($m)],
            $historique,
        );
    }

    public function envoyer(): ReponseModele
    {
        // Certains modèles peuvent décliner une demande anodine : Anthropic la
        // rejoue alors lui-même sur un modèle de secours.
        $secours = ! empty($this->modele['secours_refus']);

        try {
            $reponse = $this->client->beta->messages->create(
                maxTokens: $this->jetonsMax,
                messages: $this->messages,
                model: $this->modele['id'],
                cacheControl: ['type' => 'ephemeral'],
                fallbacks: $secours ? 'default' : null,
                outputConfig: ['effort' => $this->modele['effort']],
                system: [
                    // Partie commune à tous les comptes : mise en cache avec les outils.
                    ['type' => 'text', 'text' => $this->consignes['stable'], 'cacheControl' => ['type' => 'ephemeral']],
                    ['type' => 'text', 'text' => $this->consignes['contexte']],
                ],
                tools: array_map(fn (array $o) => [
                    'name' => $o['nom'],
                    'description' => $o['description'],
                    'inputSchema' => $o['schema'],
                ], $this->outils),
                betas: $secours ? ['server-side-fallback-2026-07-01'] : null,
            );
        } catch (AnthropicException $e) {
            // Ni le message ni la requête : ils contiennent des données d'élèves.
            Log::warning('Assistant : Anthropic indisponible', [
                'modele' => $this->modele['id'],
                'erreur' => $e::class,
                'statut' => $e instanceof APIStatusException ? $e->status : null,
            ]);

            throw new FournisseurIndisponible('Anthropic', previous: $e);
        }

        $texte = [];
        $appels = [];
        foreach ($reponse->content as $bloc) {
            if ($bloc->type === 'text') {
                $texte[] = $bloc->text;
            } elseif ($bloc->type === 'tool_use') {
                $appels[] = ['id' => $bloc->id, 'nom' => $bloc->name, 'arguments' => (array) $bloc->input];
            }
        }

        $this->messages[] = ['role' => 'assistant', 'content' => $reponse->content];

        return new ReponseModele(
            match ($reponse->stopReason) {
                'end_turn', 'stop_sequence' => ReponseModele::TERMINE,
                'tool_use' => ReponseModele::OUTILS,
                'refusal' => ReponseModele::REFUS,
                default => ReponseModele::TRONQUE,
            },
            trim(implode("\n", $texte)),
            $appels,
            [
                'entree' => $reponse->usage->inputTokens,
                'cache_lu' => (int) $reponse->usage->cacheReadInputTokens,
                'cache_ecrit' => (int) $reponse->usage->cacheCreationInputTokens,
                'sortie' => $reponse->usage->outputTokens,
            ],
        );
    }

    public function ajouterResultats(array $resultats): void
    {
        $this->messages[] = ['role' => 'user', 'content' => array_map(fn (array $r) => [
            'type' => 'tool_result',
            'toolUseID' => $r['id'],
            'content' => $r['contenu'],
            'isError' => $r['erreur'],
        ], $resultats)];
    }

    private function contenu(array $message): string|array
    {
        $images = $message['images'] ?? [];
        if ($images === []) return $message['texte'];

        return [
            ['type' => 'text', 'text' => $message['texte']],
            ...array_map(fn (array $image) => [
                'type' => 'image',
                'source' => [
                    'type' => 'base64',
                    'media_type' => $image['mime'],
                    'data' => $image['contenu'],
                ],
            ], $images),
        ];
    }
}
