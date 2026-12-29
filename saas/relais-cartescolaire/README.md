# Relais cartescolaire

Petit relais à faire tourner **sur une connexion camerounaise** pour que
l'API Auditron (hébergée en Europe, sur Hostinger) puisse interroger
`cartescolaire.cm` — le registre refuse les connexions venant de l'IP du
datacenter européen, mais accepte celles venant du Cameroun.

```
Auditron API (Hostinger, UE) ──▶ ce relais (IP camerounaise) ──▶ cartescolaire.cm
```

## Prérequis

- Un appareil **toujours allumé** sur une **connexion Internet camerounaise**
  (PC, vieux portable, Raspberry Pi…). Il doit pouvoir ouvrir `cartescolaire.cm`.
- **Node.js** (v18+) : https://nodejs.org
- **cloudflared** (tunnel Cloudflare, gratuit) pour exposer le relais sur une URL
  HTTPS publique sans IP publique ni ouverture de port :
  https://developers.cloudflare.com/cloudflare-one/connections/connect-networks/downloads/

## 1. Lancer le relais

Choisissez un secret long et aléatoire (le « chemin secret ») :

```bash
# Linux / macOS / Git Bash
RELAI_CLE=choisir-un-secret-long-et-aleatoire node relai.js
```

```powershell
# Windows PowerShell
$env:RELAI_CLE="choisir-un-secret-long-et-aleatoire"; node relai.js
```

Le relais écoute sur `http://localhost:8787/<RELAI_CLE>/get-matricule`.
Vérif rapide : `http://localhost:8787/sante` doit répondre `ok`.

## 2. Exposer en HTTPS avec un tunnel Cloudflare

Tunnel éphémère (URL aléatoire, pour tester) :

```bash
cloudflared tunnel --url http://localhost:8787
```

→ affiche une URL du type `https://xxxx-xxxx.trycloudflare.com`.

Pour un usage durable, créez un **tunnel nommé** (URL stable, ex.
`relai.auditronx.com`) : voir la doc Cloudflare « Named Tunnel ». L'URL d'un
tunnel éphémère change à chaque relance.

## 3. Brancher Auditron sur le relais

Sur le serveur Hostinger, dans `saas/api/.env`, pointez l'URL de recherche vers
le relais (chemin secret inclus) :

```
CARTESCOLAIRE_RECHERCHE_URL=https://xxxx.trycloudflare.com/<RELAI_CLE>/get-matricule
```

Puis, côté serveur :

```bash
cd ~/domains/auditronx.com/public_html/saas/api
php artisan config:clear
```

Aucun changement de code : l'API envoie déjà `student_name`, `school_code` et
`_token` en paramètres ; le relais les transmet tels quels à cartescolaire.

## 4. (Recommandé) Restreindre l'accès au relais

Pour que seul le serveur Auditron puisse l'utiliser, passez son IP sortante :

```bash
RELAI_CLE=... RELAI_IPS=46.17.175.151 node relai.js
```

(Derrière un tunnel Cloudflare, l'IP d'origine arrive dans `CF-Connecting-IP`,
que le relais lit déjà.)

## 5. Garder le relais en vie

- Linux : un service `systemd`, ou `pm2 start relai.js` (avec `RELAI_CLE` dans
  l'environnement) + `cloudflared` en service.
- Windows : `nssm` pour tourner `node` et `cloudflared` en services.

Si l'appareil s'éteint, la recherche de matricule renverra simplement « aucun
résultat » (l'API ne plante plus) — la saisie manuelle reste possible.
