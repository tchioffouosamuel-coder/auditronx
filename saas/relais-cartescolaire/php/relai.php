<?php

/**
 * Relais cartescolaire — version PHP, pour un HÉBERGEMENT MUTUALISÉ camerounais.
 *
 * Le serveur Auditron (Europe) ne peut pas joindre cartescolaire.cm (IP
 * étrangère filtrée). Déposé sur un hébergement dont l'IP est AU CAMEROUN, ce
 * fichier reçoit la requête de recherche d'Auditron et la retransmet à
 * cartescolaire — la connexion part alors d'une IP acceptée.
 *
 * Déploiement :
 *   - Déposer ce fichier à la racine web (ex. public_html/relai.php).
 *   - Remplacer CLE ci-dessous par un secret long et aléatoire (le MÊME que
 *     dans l'URL mise sur Hostinger).
 *
 * URL d'appel (le secret est dans le CHEMIN, pas en query : ainsi Auditron peut
 * ajouter ses paramètres sans l'écraser) :
 *   https://<domaine>/relai.php/<SECRET>?student_name=...&school_code=...&_token=...
 *
 * Côté Auditron (.env Hostinger), aucun changement de code :
 *   CARTESCOLAIRE_RECHERCHE_URL=https://<domaine>/relai.php/<SECRET>
 *
 * Prérequis de l'hébergement : IP réellement au Cameroun, extension cURL PHP
 * activée, et requêtes sortantes HTTPS autorisées.
 */

const CLE = 'REMPLACE-MOI-par-un-secret-long-et-aleatoire';

// Santé : /relai.php/sante -> "ok" (sans secret), pour vérifier le déploiement.
$chemin = trim($_SERVER['PATH_INFO'] ?? '', '/');
if ($chemin === 'sante') {
    header('Content-Type: text/plain');
    exit('ok');
}

if (! hash_equals(CLE, $chemin)) {
    http_response_code(404);
    header('Content-Type: text/plain');
    exit('introuvable');
}

if (! function_exists('curl_init')) {
    http_response_code(500);
    exit('cURL PHP indisponible sur cet hébergement');
}

// On transmet tels quels les paramètres reçus (student_name, school_code, _token).
$url = 'https://cartescolaire.cm/get-matricule?' . http_build_query($_GET);

$ch = curl_init($url);
curl_setopt_array($ch, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_FOLLOWLOCATION => true,
    CURLOPT_TIMEOUT => 30,
    CURLOPT_HTTPHEADER => [
        // Le registre renvoie une page d'erreur aux clients sans navigateur déclaré.
        'User-Agent: Mozilla/5.0 (Windows NT 10.0; Win64; x64) Chrome/120.0.0.0 Safari/537.36',
        'Accept: text/html,application/xhtml+xml',
        'Referer: https://cartescolaire.cm/',
    ],
]);

$corps = curl_exec($ch);
$http = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
$type = curl_getinfo($ch, CURLINFO_CONTENT_TYPE) ?: 'text/html; charset=utf-8';
curl_close($ch);

// Registre injoignable : 502 (Auditron le traduit en « aucun résultat », la
// saisie manuelle reste possible).
if ($corps === false || $http === 0) {
    http_response_code(502);
    header('Content-Type: text/plain');
    exit('registre injoignable');
}

http_response_code($http);
header('Content-Type: ' . $type);
echo $corps;
