# Clés API — intégration serveur-à-serveur

> ✅ **Implémenté.** La plateforme fournit de vraies clés API, en plus des jetons
> Sanctum des sessions humaines. Première version : **lecture seule**.

Une clé API ouvre un accès **machine**, nommé et révocable, au périmètre d'un
compte d'administration. Elle est propre à un établissement (elle vit dans sa
base) et n'ouvre que les **scopes de lecture** qui lui sont accordés.

## En-têtes

```
X-Api-Key: ak_LTM_42_9f3c…<secret>
X-Tenant:  LTM
```

- `X-Api-Key` authentifie la requête (canal distinct de `Authorization: Bearer`).
- `X-Tenant` reste requis (voir [multi-tenant.md](multi-tenant.md)).

## Format de la clé

`ak_<TENANT>_<id>_<secret>` — ex. `ak_LTM_42_9f3c…`. Le secret n'est **jamais
stocké en clair** (seul son hash SHA-256 l'est) ni relisible : il n'apparaît
qu'**une seule fois**, à la création ou à la régénération.

## Routes ouvertes aux clés (`/api/v1`, lecture seule)

| Méthode | Chemin | Scope requis |
|---|---|---|
| `GET` | `/api/v1/etablissement` | `etablissement:read` |
| `GET` | `/api/v1/classes` | `classes:read` |
| `GET` | `/api/v1/classes/{classe}/eleves` | `eleves:read` |
| `GET` | `/api/v1/eleves` | `eleves:read` |

La requête est traitée **au nom du compte** qui a créé la clé : son périmètre
d'accréditation s'applique (un compte restreint ne verra que son périmètre).

### Exemple

```bash
curl https://api.auditronx.com/api/v1/eleves \
  -H "X-Api-Key: ak_LTM_42_9f3c…" \
  -H "X-Tenant: LTM"
```

## Scopes disponibles

- `etablissement:read` — identité/paramètres publics de l'établissement
- `classes:read` — liste des classes
- `eleves:read` — élèves (et élèves d'une classe)

> L'écriture (`*:write`) et d'autres domaines (présences, notes, bulletins)
> viendront dans une version ultérieure.

## Gestion des clés (back-office)

Interface : **Configuration → Clés API** (réservée aux comptes à **accès
total**). Endpoints (session Sanctum, `accreditation-admin`) :

| Méthode | Chemin | Rôle |
|---|---|---|
| `GET` | `/api/api-keys` | lister (jamais le secret) |
| `POST` | `/api/api-keys` | créer — renvoie le secret **une seule fois** |
| `PUT` | `/api/api-keys/{id}` | renommer / changer les scopes |
| `POST` | `/api/api-keys/{id}/rotate` | régénérer le secret |
| `DELETE` | `/api/api-keys/{id}` | révoquer (la clé reste listée, barrée) |

Création : `{"nom": "Intégration ENT", "scopes": ["eleves:read"], "expire_le": "2027-06-30"}`
(`expire_le` optionnel).

## Erreurs

Enveloppe habituelle `{ "message": "...", "erreur": "<code>" }` :

| HTTP | `erreur` | Cause |
|---|---|---|
| 401 | `cle_absente` | en-tête `X-Api-Key` manquant |
| 401 | `cle_invalide` | clé inconnue ou secret erroné |
| 401 | `cle_revoquee` | clé révoquée |
| 401 | `cle_expiree` | date d'expiration dépassée |
| 403 | `scope_insuffisant` | la route exige un scope non accordé |

## Bonnes pratiques

- Conservez le secret dans un **coffre** (jamais en clair dans le dépôt ou le
  navigateur).
- **Une clé par intégration** (nom explicite), pour pouvoir en révoquer une sans
  casser les autres.
- **Régénérez** périodiquement, et immédiatement en cas de fuite.
