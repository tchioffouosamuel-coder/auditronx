# Relais cartescolaire — tunnel Cloudflare nommé sur `relai.auditronx.com`

Alternative à Tailscale (voir `README-WINDOWS.md`) : exposer le relais sur **une
URL de ton domaine**, `https://relai.auditronx.com`, via un **tunnel Cloudflare
nommé** (service, URL stable).

Le relais lui‑même se met en place comme dans `README-WINDOWS.md` (Node + tâche
planifiée `RelaisCartescolaire`, écoute sur `localhost:8787`). Ce guide ne
couvre que **le tunnel**.

---

## ⚠️ Prérequis : `auditronx.com` doit être une zone Cloudflare

Un tunnel nommé gratuit ne peut router un hostname **que dans une zone gérée par
Cloudflare**. Il faut donc que les **DNS d'`auditronx.com` soient sur
Cloudflare** (gratuit). Deux cas :

- **Déjà sur Cloudflare** → passe à l'étape 1.
- **Pas encore** (DNS chez Hostinger aujourd'hui) → migration des serveurs de
  noms vers Cloudflare, **à faire avec soin** :
  1. Crée un compte Cloudflare, *Add a site* → `auditronx.com` (plan Free).
  2. Cloudflare **importe** tes enregistrements DNS actuels. **VÉRIFIE‑LES** :
     tous ceux servis par Hostinger (`app.auditronx.com`, `@`/`www`, les **MX**
     de messagerie, SPF/DKIM…) doivent être présents.
  3. Mets ces enregistrements Hostinger en **« DNS only » (nuage GRIS, non
     proxifié)** — sauf si tu sais que tu veux le proxy Cloudflare. Objectif :
     ne **rien changer** au fonctionnement actuel du site et des mails.
  4. Chez ton **registrar**, remplace les serveurs de noms par ceux que
     Cloudflare indique. Propagation : quelques minutes à 24 h.
  5. Attends que Cloudflare affiche la zone **« Active »**, et confirme que
     `app.auditronx.com` et les mails marchent toujours **avant** de continuer.

> Si tu préfères **ne pas toucher aux DNS du domaine**, reste sur **Tailscale
> Funnel** (`README-WINDOWS.md`) — URL stable sans migration.

## Étape 1 — Installer cloudflared

https://github.com/cloudflare/cloudflared/releases → `cloudflared-windows-amd64.exe`.
Renomme‑le `cloudflared.exe` et place‑le dans un dossier du PATH (ou note son
chemin). Vérifie : `cloudflared --version`.

## Étape 2 — Créer le tunnel

Dans une invite (ton compte utilisateur) :

```powershell
cloudflared tunnel login
# → ouvre le navigateur, choisis la zone auditronx.com

cloudflared tunnel create relai-cartescolaire
# → affiche un TUNNEL-ID et crée  %USERPROFILE%\.cloudflared\<TUNNEL-ID>.json

cloudflared tunnel route dns relai-cartescolaire relai.auditronx.com
# → crée l'enregistrement DNS proxifié relai.auditronx.com dans Cloudflare
```

## Étape 3 — Fichier de configuration

Copie `cloudflared-config.example.yml` vers `%USERPROFILE%\.cloudflared\config.yml`
et remplace `<TUNNEL-ID>` et `<UTILISATEUR>` (voir les commentaires du fichier).

Teste à la main :

```powershell
cloudflared tunnel run relai-cartescolaire
```

Puis ouvre `https://relai.auditronx.com/sante` → doit afficher `ok`. `Ctrl+C`
pour arrêter le test.

## Étape 4 — Installer cloudflared en service (démarrage auto)

En invite **administrateur** :

```powershell
cloudflared service install
```

Le service lit `%USERPROFILE%\.cloudflared\config.yml`\* et démarre le tunnel au
boot. (\* selon la version, place aussi le `config.yml` dans
`C:\Windows\System32\config\systemprofile\.cloudflared\` ou passe
`--config <chemin>` à l'installation — voir la sortie de la commande.)

## Étape 5 — Brancher Auditron

Sur Hostinger, `saas/api/.env` :

```
CARTESCOLAIRE_RECHERCHE_URL=https://relai.auditronx.com/<RELAI_CLE>/get-matricule
```

puis :

```bash
cd ~/domains/auditronx.com/public_html/saas/api && php artisan config:clear
```

> Avec Cloudflare, le hostname est **proxifié** : tu peux **réactiver**
> `RELAI_IPS=46.17.175.151` dans `demarrer-relais.cmd` (l'IP du serveur Auditron
> arrive dans l'en‑tête `CF-Connecting-IP`, que le relais lit déjà) pour
> réserver le relais à ton serveur.

## Étape 6 — Vérifier

- `https://relai.auditronx.com/sante` = `ok`
- Une recherche dans **Matricules nationaux** remonte des résultats.

## Récapitulatif « qui démarre quoi »

| Composant | Démarrage auto |
|---|---|
| Relais (`node relai.js`) | Tâche planifiée `RelaisCartescolaire` |
| Tunnel (`cloudflared`) | Service Windows `cloudflared` |

Les deux repartent seuls après un redémarrage du poste. Poste éteint → recherche
« aucun résultat », pas de plantage.
