# Documentation d'intégration — API Auditron X

Auditron X est une plateforme SaaS de gestion scolaire multi-établissements
(assiduité du personnel par pointage QR/BSSID, scolarité, notes et bulletins).
Cette documentation décrit l'API HTTP **telle qu'elle existe aujourd'hui** dans
le code (Laravel + Sanctum), pour une intégration tierce.

> Toutes les informations ci-dessous sont tirées de la lecture du code source
> (`saas/api`). Lorsqu'une capacité n'existe pas encore, c'est signalé
> explicitement et, le cas échéant, accompagné d'une **proposition** à valider.

## Sommaire

1. [Prise en main](prise-en-main.md) — base URL, format JSON, en-têtes requis, en-tête de tenant.
2. [Authentification](authentification.md) — login, token Bearer (Sanctum), déconnexion/révocation.
3. [Multi-tenant](multi-tenant.md) — cibler un établissement via `X-Tenant`.
4. [Référence des endpoints](endpoints.md) — ~12 endpoints représentatifs avec exemples `curl` et JSON.
5. [Codes d'erreur et quotas](erreurs.md) — enveloppe d'erreur, codes métier, limites.
6. [Exemples de code](exemples-code.md) — curl, JavaScript (fetch), PHP.
7. [Clés API](cles-api.md) — accès serveur-à-serveur **lecture seule** (en-tête `X-Api-Key`, routes `/api/v1`, scopes).

## En une phrase

Chaque requête part vers une **URL unique** (`https://api.auditronx.com/api`),
désigne son établissement par l'en-tête **`X-Tenant`**, et s'authentifie par un
**token Bearer** obtenu via `POST /api/login` (jetons personnels Sanctum).

## Points à valider par l'équipe (hypothèses)

- **Clés API** : implémentées (lecture seule) — en-tête `X-Api-Key`, routes
  `/api/v1`, gestion dans **Configuration → Clés API** (voir [cles-api.md](cles-api.md)).
  L'écriture et d'autres domaines viendront plus tard.
- **Expiration des tokens** : aucune expiration n'est configurée dans le code lu
  (voir [authentification.md](authentification.md)) — à confirmer côté config
  Sanctum/déploiement.
- **Quotas et rate limiting** : aucun limiteur spécifique n'a été repéré sur les
  routes API ; des quotas d'abonnement (personnel/bornes) existent par plan
  (voir [erreurs.md](erreurs.md)).
- La **base URL de production** (`https://api.auditronx.com/api`) est reprise de
  `saas/web/.env.production` ; à confirmer pour l'usage tiers.
