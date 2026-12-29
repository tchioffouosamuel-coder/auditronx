# Relais cartescolaire — version PHP (hébergement mutualisé camerounais)

L'option la **moins chère** : un simple **hébergement web mutualisé AU Cameroun**
(IP camerounaise, 24/7) suffit — pas de VPS, pas de tunnel, pas de PC à laisser
allumé. On dépose un fichier PHP, point.

## Prérequis de l'hébergement (à confirmer avant d'acheter)
- IP **réellement au Cameroun** (pas un revendeur d'infra étrangère).
- **cURL PHP** activé et **requêtes sortantes HTTPS autorisées**.

> Demande-leur par chat/WhatsApp : « L'IP de l'hébergement est-elle au Cameroun,
> cURL est-il activé, et les requêtes sortantes vers un site externe
> (`cartescolaire.cm`) sont-elles autorisées ? »

## Déploiement (5 minutes)
1. Ouvre `relai.php` et remplace `CLE` par un **secret long et aléatoire**.
2. Dépose `relai.php` à la racine web de l'hébergement (ex. `public_html/`), via
   le gestionnaire de fichiers du panel ou en FTP.
3. Vérifie : ouvre `https://<ton-domaine>/relai.php/sante` → doit afficher `ok`.
4. Vérifie une vraie recherche :
   `https://<ton-domaine>/relai.php/<SECRET>?student_name=ABBA&school_code=AD57271H23`
   → doit renvoyer du **HTML du registre** (pas 404).
   - Si « registre injoignable » → l'hébergement ne joint pas cartescolaire (IP
     non camerounaise ou sortant bloqué) : change d'hébergeur.

## Brancher Auditron (sur Hostinger)
Dans `saas/api/.env` — **aucun changement de code**, juste l'URL :

```
CARTESCOLAIRE_RECHERCHE_URL=https://<ton-domaine>/relai.php/<SECRET>
```

(le secret est dans le **chemin**, pour qu'Auditron puisse ajouter ses
paramètres sans l'écraser.) Puis :

```bash
cd ~/domains/auditronx.com/public_html/saas/api && php artisan config:clear
```

## Sécurité
Le relais ne répond que sur `/relai.php/<SECRET>`. Garde le secret long. Si tu
veux le réserver à ton serveur Auditron, tu peux aussi filtrer par IP
(`46.17.175.151`) en tête de `relai.php`.
