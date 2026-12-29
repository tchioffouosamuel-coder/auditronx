# Relais cartescolaire — démarrage automatique sous Windows

But : sur **ton poste Windows** (connexion camerounaise), faire tourner en
permanence (1) le relais et (2) un tunnel qui l'expose en HTTPS à une **URL
stable**, pour que le serveur Auditron puisse l'interroger.

Deux morceaux, chacun démarrant tout seul au boot :
1. **Le relais** → tâche planifiée Windows.
2. **Le tunnel** → Tailscale Funnel (service, URL stable).

---

## Étape 0 — Installer Node.js

https://nodejs.org → version LTS → installer **pour tous les utilisateurs**
(coche l'ajout au PATH). Vérifie dans une invite : `node --version`.

## Étape 1 — Récupérer le relais

Clone le dépôt (ou copie le dossier `saas/relais-cartescolaire/`) sur le poste.
Ouvre `windows\demarrer-relais.cmd` et **remplace `RELAI_CLE`** par un secret
long et aléatoire (note-le, il servira dans l'URL Hostinger).

## Étape 2 — Installer la tâche planifiée du relais

Clic droit sur **PowerShell → Exécuter en tant qu'administrateur**, puis :

```powershell
cd <chemin>\saas\relais-cartescolaire\windows
powershell -ExecutionPolicy Bypass -File .\installer-tache-relais.ps1
Start-ScheduledTask -TaskName RelaisCartescolaire
```

Vérifie : ouvre `http://localhost:8787/sante` → doit afficher `ok`.

## Étape 3 — Tunnel à URL stable : Tailscale Funnel

Tailscale donne une URL HTTPS **stable** sans toucher à ton domaine.

1. Installe **Tailscale** : https://tailscale.com/download/windows (il s'installe
   comme service → démarre tout seul). Connecte-toi (Google / e-mail…).
2. Active **Funnel** dans la console d'admin Tailscale (menu *Settings →
   Funnel*, ou accepte l'invite à la première commande).
3. Dans une invite **admin** :
   ```powershell
   tailscale funnel --bg 8787
   tailscale funnel status
   ```
   `status` affiche ton URL stable, du type
   `https://<nom-du-poste>.<ton-tailnet>.ts.net`. Le `--bg` la rend permanente
   (restaurée à chaque démarrage par le service Tailscale).

> Derrière Tailscale Funnel, **ne mets pas** `RELAI_IPS` (l'IP d'origine n'est
> pas transmise) : la sécurité vient du **secret du chemin** — garde-le long.

### Alternative : tunnel Cloudflare nommé

Si tu préfères une URL sur ton domaine (`relai.auditronx.com`) : installe
`cloudflared`, crée un **tunnel nommé** et installe-le en service
(`cloudflared service install`). Ça exige un compte Cloudflare et un
enregistrement DNS (CNAME `relai.auditronx.com` → `<id>.cfargotunnel.com` chez
Hostinger). Avec Cloudflare tu PEUX réactiver `RELAI_IPS=46.17.175.151` dans
`demarrer-relais.cmd` (en-tête `CF-Connecting-IP`).

## Étape 4 — Brancher Auditron sur le tunnel

Sur le serveur Hostinger, dans `saas/api/.env` :

```
CARTESCOLAIRE_RECHERCHE_URL=https://<nom-du-poste>.<ton-tailnet>.ts.net/<RELAI_CLE>/get-matricule
```

(remplace `<RELAI_CLE>` par le secret de l'étape 1). Puis :

```bash
cd ~/domains/auditronx.com/public_html/saas/api && php artisan config:clear
```

## Étape 5 — Tester

Dans Auditron : Matricules nationaux → une recherche. Elle doit remonter des
résultats. Si rien ne remonte, vérifie dans l'ordre :
- `http://localhost:8787/sante` = `ok` (relais actif) ;
- `tailscale funnel status` affiche bien l'URL ;
- l'URL `https://…ts.net/<RELAI_CLE>/get-matricule?student_name=TEST&school_code=XX`
  ouverte dans un navigateur renvoie du HTML (pas 404) ;
- l'`.env` Hostinger pointe la bonne URL et `config:clear` a été lancé.

## Quand le poste est éteint

La recherche renvoie simplement « aucun résultat » (l'API ne plante plus) — la
saisie manuelle du matricule reste possible.
