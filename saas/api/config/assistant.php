<?php

/*
 * Assistant IA (lecture seule).
 *
 * Un modèle n'est proposé que si la clé de son fournisseur est renseignée dans
 * le .env du serveur : « disponible » = « clé présente ». Les clés ne quittent
 * jamais le serveur.
 *
 * Renseigner une clé revient à autoriser l'envoi de données scolaires à ce
 * fournisseur : ne renseigner que ceux que l'établissement accepte.
 */

$liste = static fn (?string $valeur): array => array_values(array_filter(array_map('trim', explode(',', (string) $valeur))));

return [

    // Établissements autorisés (codes séparés par des virgules, `*` = tous).
    // Vide par défaut : l'assistant est éteint partout.
    'etablissements' => $liste(env('ASSISTANT_ETABLISSEMENTS')),

    'modele_defaut' => env('ASSISTANT_MODELE_DEFAUT', 'claude-sonnet'),

    // Modèles essayés dans l'ordre si celui choisi est en panne. Liste
    // explicite et vide par défaut : sans cela, une panne enverrait les données
    // à un fournisseur que personne n'a choisi.
    'repli' => $liste(env('ASSISTANT_REPLI')),

    'limites' => [
        'demandes_par_mois' => (int) env('ASSISTANT_DEMANDES_PAR_MOIS', 1500),
        'cout_par_mois_usd' => (float) env('ASSISTANT_COUT_PAR_MOIS_USD', 50),
        'demandes_par_minute' => (int) env('ASSISTANT_DEMANDES_PAR_MINUTE', 6),
        'tours' => 8,                  // appels au modèle par demande
        'duree_secondes' => 120,       // au-delà, aucun nouvel appel
        'delai_appel_secondes' => 60,
        'jetons_sortie' => 8000,
        'caracteres_resultat' => 24000, // par résultat d'outil
        'messages_historique' => 12,
    ],

    'fournisseurs' => [
        'anthropic' => [
            'libelle' => 'Anthropic',
            'pilote' => 'anthropic',
            'cle' => env('ANTHROPIC_API_KEY'),
        ],
        'openai' => [
            'libelle' => 'OpenAI',
            'pilote' => 'openai',
            'cle' => env('OPENAI_API_KEY'),
            'url' => 'https://api.openai.com/v1',
            'champ_jetons' => 'max_completion_tokens',
            'options' => ['store' => false],
        ],
        'gemini' => [
            'libelle' => 'Google',
            'pilote' => 'openai',
            'cle' => env('GEMINI_API_KEY'),
            'url' => 'https://generativelanguage.googleapis.com/v1beta/openai',
            'champ_jetons' => 'max_tokens',
            'options' => [],
        ],
        'deepseek' => [
            'libelle' => 'DeepSeek',
            'pilote' => 'openai',
            'cle' => env('DEEPSEEK_API_KEY'),
            'url' => 'https://api.deepseek.com',
            'champ_jetons' => 'max_tokens',
            // Réflexion coupée : sinon DeepSeek exige qu'on lui renvoie son
            // raisonnement de tous les tours passés, que l'on ne conserve pas.
            'options' => ['thinking' => ['type' => 'disabled']],
        ],
    ],

    /*
     * Prix en dollars par million de jetons, relevés le 01/01/2027. Ils ne
     * servent qu'au suivi et au plafond : la facture du fournisseur fait foi.
     * Changer un `id` impose de revoir ses prix.
     */
    'modeles' => [
        'claude-sonnet' => [
            'libelle' => 'Claude Sonnet 5.6',
            'fournisseur' => 'anthropic',
            'id' => 'claude-sonnet-5-6',
            'effort' => 'medium',
            'secours_refus' => true,
            'prix' => ['entree' => 2, 'cache_lu' => 0.10, 'cache_ecrit' => 2.50, 'sortie' => 10],
        ],
        'claude-haiku' => [
            'libelle' => 'Claude Haiku 5.5',
            'fournisseur' => 'anthropic',
            'id' => 'claude-haiku-5-5',
            'effort' => 'medium',
            'prix' => ['entree' => 0.10, 'cache_lu' => 0.01, 'cache_ecrit' => 0.125, 'sortie' => 0.50],
        ],
        'claude-opus' => [
            'libelle' => 'Claude Opus 5.6',
            'fournisseur' => 'anthropic',
            'id' => 'claude-opus-5-6',
            'effort' => 'medium',
            'secours_refus' => true,
            'prix' => ['entree' => 4, 'cache_lu' => 0.20, 'cache_ecrit' => 5, 'sortie' => 20],
        ],
        'gpt-sol' => [
            'libelle' => 'GPT-6.2 Sol',
            'fournisseur' => 'openai',
            'id' => 'gpt-6.2-sol',
            'prix' => ['entree' => 2, 'cache_lu' => 0.10, 'sortie' => 10],
        ],
        'gpt-luna' => [
            'libelle' => 'GPT-6 Luna',
            'fournisseur' => 'openai',
            'id' => 'gpt-6-luna',
            'prix' => ['entree' => 0.10, 'cache_lu' => 0.01, 'sortie' => 0.50],
        ],
        'gemini-hydrogen' => [
            'libelle' => 'Gemini 4 Hydrogen',
            'fournisseur' => 'gemini',
            'id' => 'gemini-4-hydrogen',
            'prix' => ['entree' => 1.50, 'cache_lu' => 0.075, 'sortie' => 7.50],
        ],
        'gemini-flash-lite' => [
            'libelle' => 'Gemini 3.5 Flash-Lite',
            'fournisseur' => 'gemini',
            'id' => 'gemini-3.5-flash-lite',
            'prix' => ['entree' => 0.30, 'cache_lu' => 0.03, 'sortie' => 2.50],
        ],
        // DeepSeek : tarif des heures pleines, le plus élevé des deux.
        'deepseek-flash' => [
            'libelle' => 'DeepSeek Flash',
            'fournisseur' => 'deepseek',
            'id' => 'deepseek-flash',
            'prix' => ['entree' => 0.30, 'cache_lu' => 0.006, 'sortie' => 1.20],
        ],
        'deepseek-pro' => [
            'libelle' => 'DeepSeek V4 Pro',
            'fournisseur' => 'deepseek',
            'id' => 'deepseek-v4-pro',
            'prix' => ['entree' => 1.32, 'cache_lu' => 0.044, 'sortie' => 3.96],
        ],
    ],
];
