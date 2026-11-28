<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Resend, Postmark, AWS, and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'key' => env('POSTMARK_API_KEY'),
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    /*
     * Registre national des élèves (cartescolaire.cm) — consulté en lecture
     * seule pour retrouver le matricule national d'un élève à la saisie
     * (cf. App\Services\MatriculeNational). Le jeton est celui du formulaire
     * public du registre : il ne donne accès à rien d'autre, mais il change
     * quand le site est redéployé, d'où le réglage par environnement.
     */
    'cartescolaire' => [
        'url' => env('CARTESCOLAIRE_URL', 'https://cartescolaire.cm'),
        'recherche' => env('CARTESCOLAIRE_RECHERCHE_URL', 'https://cartescolaire.cm/get-matricule'),
        'token' => env('CARTESCOLAIRE_TOKEN', 'J5vmoibrdizZFFpjuy7oSPc2mVzFcPYOotc0bL2g'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

];
