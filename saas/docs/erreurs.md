# Codes d'erreur et limites

## Enveloppe d'erreur

Deux formes coexistent selon l'origine de l'erreur.

### Erreurs liées au tenant / métier

Le middleware `IdentifieEtablissement` et plusieurs contrôleurs renvoient :

```json
{ "message": "Texte lisible", "erreur": "code_machine" }
```

| HTTP | `erreur` | Signification |
|---|---|---|
| 400 | `etablissement_absent` | En-tête `X-Tenant` (ni repli) non fourni. |
| 404 | `etablissement_inconnu` | Code établissement inconnu / non provisionné. |
| 402 | `abonnement_suspendu` | Abonnement suspendu. |
| 403 | `etablissement_inactif` | Établissement non actif. |

Source : `app/Http/Middleware/IdentifieEtablissement.php`.

### Erreurs standard Laravel

| HTTP | Forme | Quand |
|---|---|---|
| 401 | `{ "message": "Unauthenticated." }` | Token absent, invalide ou révoqué. |
| 403 | `{ "message": "Réservé aux administrateurs." }` (ou similaire) | Périmètre insuffisant (`backoffice`, `scolarite`, `technique`, `accreditation-admin`). |
| 404 | `{ "message": "..." }` | Ressource ou liaison de modèle introuvable. |
| 422 | `{ "message": "...", "errors": { "champ": ["..."] } }` | Validation échouée. |
| 429 | `{ "message": "Too Many Requests" }` | Limiteur Laravel éventuel (voir ci-dessous). |

Toutes les routes `api/*` renvoient du JSON (configuré dans
`bootstrap/app.php`).

### Messages de périmètre fréquents (403)

- `Réservé aux administrateurs.` — route `backoffice` appelée par un enseignant.
- `Cet enseignant est hors de votre périmètre.` — périmètre d'accréditation.
- `Authentification device (enseignant) requise.` — route réservée à un token
  d'`Enseignant`/device (ex. `attendance/scan`).

## Gestion côté client (référence)

Le client web (`saas/web/src/lib/api.js`) traite :
- **401** → purge de session et redirection vers la connexion ;
- **402 / `etablissement_inconnu` / `etablissement_absent`** → oubli du code
  établissement et redirection.

C'est un bon modèle à reproduire pour une intégration.

## Limites et quotas

> **Rate limiting HTTP : à définir.** Aucun limiteur spécifique (`throttle:...`)
> n'a été repéré sur les routes de `saas/api/routes/api.php`. Le limiteur `api`
> par défaut de Laravel peut s'appliquer selon la configuration du projet ;
> **à confirmer par l'équipe** (un 429 reste donc possible).

### Quotas d'abonnement (métier, pas HTTP)

Chaque établissement a un **plan** avec des plafonds, exposés par
`GET /api/etablissement/abonnement` :

- `max_personnel` — nombre maximal de fiches personnel ;
- `max_bornes` — nombre maximal de bornes (`relay_gateway`) ;
- `quota_personnel_atteint` — drapeau d'alerte avant blocage ;
- `fin_le` / `jours_restants` — échéance de l'abonnement.

Un abonnement suspendu bloque **toutes** les routes `/api/*` avec un
**402 `abonnement_suspendu`** (voir plus haut).
