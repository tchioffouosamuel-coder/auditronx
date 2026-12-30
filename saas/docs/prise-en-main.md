# Prise en main

## Base URL

Une **URL unique** sert tous les établissements abonnés. L'établissement n'est
pas désigné par le domaine mais par l'en-tête `X-Tenant`.

| Environnement | Base URL |
|---|---|
| Production | `https://api.auditronx.com/api` |
| Développement local | `http://localhost:8000/api` |

Source : `saas/web/.env.production` (`VITE_API_BASE_URL`) et
`saas/web/vite.config.js` (proxy dev vers `localhost:8000`).

> Deux familles de routes coexistent (voir `saas/api/bootstrap/app.php`) :
> - `/api/*` → routes métier d'un établissement (exigent `X-Tenant`) ;
> - `/api/central/*` → annuaire commercial de la plateforme (personnel Auditron).
>
> Cette documentation couvre `/api/*`.

## Format

- Les requêtes et réponses sont en **JSON**.
- Envoyez toujours `Accept: application/json`. Pour un corps JSON, ajoutez
  `Content-Type: application/json`.
- Les réponses d'erreur sont rendues en JSON pour toute route `api/*`
  (configuré dans `bootstrap/app.php`).

## En-têtes requis

| En-tête | Obligatoire | Rôle |
|---|---|---|
| `X-Tenant` | Oui (routes `/api/*`) | Code de l'établissement cible. Voir [multi-tenant.md](multi-tenant.md). |
| `Authorization: Bearer <token>` | Oui sauf routes publiques | Jeton personnel Sanctum. Voir [authentification.md](authentification.md). |
| `Accept: application/json` | Recommandé | Force les réponses JSON. |
| `Content-Type: application/json` | Si corps JSON | Déclare le corps de requête. |

Routes **publiques** (sans `Authorization`, mais `X-Tenant` reste requis) :
`GET /api/etablissement`, `POST /api/login`,
`POST /api/devices/request-activation`.

## Premier appel

Récupérer le branding de l'établissement (public, ne demande qu'un tenant) :

```bash
curl -s https://api.auditronx.com/api/etablissement \
  -H "X-Tenant: LTM" \
  -H "Accept: application/json"
```

Réponse (forme, d'après `EtablissementCourantController::show`) :

```json
{
  "data": {
    "code": "LTM",
    "nom": "Lycée Technique de ...",
    "logo": "https://.../logo.png",
    "couleurs": { "primaire": "#0a3d62", "secondaire": "#f6b93b" }
  }
}
```

> Le détail exact des champs de `branding()` dépend du modèle `Etablissement`
> central ; la clé racine `data` est garantie par le contrôleur.

## Enchaînement typique

1. `GET /api/etablissement` (facultatif) — vérifier le code et habiller l'UI.
2. `POST /api/login` — obtenir un token.
3. Appels authentifiés avec `Authorization: Bearer <token>` **et** `X-Tenant`.
4. `POST /api/logout` — révoquer le token courant.
