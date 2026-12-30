# Authentification

Les **sessions humaines** s'authentifient par **jetons personnels Laravel
Sanctum** (« personal access tokens »), décrits ici. Pour une **intégration
serveur-à-serveur**, utilisez plutôt les **clés API** (en-tête `X-Api-Key`,
routes `/api/v1`, lecture seule) — voir [cles-api.md](cles-api.md).

Source : `saas/api/app/Http/Controllers/Api/AuthController.php`,
`saas/api/routes/api.php`.

## Connexion — `POST /api/login`

Route publique (hors `auth:sanctum`), mais **`X-Tenant` reste requis** : le
compte est cherché dans la base de l'établissement désigné.

### Corps de requête

| Champ | Type | Règle |
|---|---|---|
| `identifier` | string | requis si `email` absent — e-mail (compte admin) ou téléphone/e-mail (enseignant) |
| `email` | string (email) | requis si `identifier` absent |
| `password` | string | requis |

Le serveur cherche d'abord un **compte d'administration** (`User`) par e-mail,
puis, à défaut, un **enseignant** (`Enseignant`) par `tel` ou `email`.

### Réponse (200)

```json
{
  "token": "12|Xy...plainTextToken...",
  "user": {
    "id": 1,
    "name": "Direction LTM",
    "email": "direction@ltm.cm",
    "accreditation": { "...": "..." }
  }
}
```

- `token` : jeton en clair à placer dans `Authorization: Bearer <token>`. Il
  n'est renvoyé qu'une fois.
- Le nom technique du jeton est `backoffice` pour un `User`, `web-teacher` pour
  un `Enseignant` (via `createToken(...)`).
- `user` : le profil (`User` avec accréditation, ou `Enseignant`).

### Échec (422)

Identifiants invalides → erreur de validation Laravel :

```json
{
  "message": "Identifiants invalides.",
  "errors": { "identifier": ["Identifiants invalides."] }
}
```

### Exemple

```bash
curl -s -X POST https://api.auditronx.com/api/login \
  -H "X-Tenant: LTM" \
  -H "Content-Type: application/json" \
  -H "Accept: application/json" \
  -d '{"identifier":"direction@ltm.cm","password":"secret"}'
```

## Usage du token

Toutes les routes sous le groupe `auth:sanctum` exigent l'en-tête :

```
Authorization: Bearer 12|Xy...plainTextToken...
X-Tenant: LTM
```

Vérifier le compte courant :

```bash
curl -s https://api.auditronx.com/api/me \
  -H "X-Tenant: LTM" \
  -H "Authorization: Bearer $TOKEN"
```

`GET /api/user` et `GET /api/me` renvoient l'utilisateur authentifié (`User` ou
`Enseignant`).

## Déconnexion / révocation — `POST /api/logout`

Supprime **le jeton courant** (`currentAccessToken()->delete()`) :

```bash
curl -s -X POST https://api.auditronx.com/api/logout \
  -H "X-Tenant: LTM" \
  -H "Authorization: Bearer $TOKEN"
```

```json
{ "message": "Déconnecté." }
```

Un token révoqué/supprimé renvoie ensuite **401**. Côté client web, un 401
déclenche la purge de session et la redirection vers la connexion
(`saas/web/src/lib/api.js`).

## Changer son mot de passe — `PUT /api/me/password`

Self-service, exige le mot de passe actuel :

```json
{ "current_password": "...", "password": "nouveau", "password_confirmation": "nouveau" }
```

## Expiration des tokens — à confirmer

Le code lu n'impose **aucune expiration** explicite des jetons (pas d'appel à
`expiresAt`, pas de `Sanctum::$expiration` repéré). La durée de vie dépend donc
de la configuration Sanctum / du déploiement. **À valider par l'équipe.**

Révocation disponible aujourd'hui :
- `POST /api/logout` : révoque le token courant.
- Côté appareils (bornes/téléphones), `POST /api/devices/{device}/revoke` et
  `POST /api/devices/{device}/rotate-token` existent (réservés à
  l'accréditation technique).

Il n'existe pas d'endpoint « lister / révoquer tous mes tokens » pour un compte.
