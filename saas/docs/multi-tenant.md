# Multi-tenant — cibler un établissement

Auditron X est une plateforme **multi-établissements à base de données par
locataire** : chaque établissement a sa propre base, et la base centrale ne
contient que l'annuaire commercial. L'API est **unique** ; l'établissement est
une donnée de la requête, pas un domaine.

Sources : `saas/api/app/Http/Middleware/IdentifieEtablissement.php`,
`saas/api/config/auditron.php`, `saas/api/bootstrap/app.php`.

## L'en-tête de tenant : `X-Tenant`

Le middleware `IdentifieEtablissement` (alias de route `tenant`) résout
l'établissement **avant** l'authentification et la résolution des liaisons de
route, puis bascule l'application sur la base de ce client.

- **Nom exact de l'en-tête : `X-Tenant`.**
  Configurable par la variable d'environnement `AUDITRON_TENANT_HEADER`
  (valeur par défaut `X-Tenant`), clé `config('auditron.tenant.entete')`.
- La **valeur** est le *code établissement* (ex. `LTM`, `LCM`). Il est
  normalisé par `Etablissement::normaliseCode()` (insensible à la casse).

```
X-Tenant: LTM
```

### Replis acceptés

Quand l'en-tête n'est pas maîtrisable (formulaire, webview, test manuel), le
code peut être fourni autrement, dans cet ordre de priorité :

1. En-tête `X-Tenant` (prioritaire).
2. Champ de requête/corps `etablissement`
   (`config('auditron.tenant.champ')`, var `AUDITRON_TENANT_FIELD`).
   Ex. `?etablissement=LTM` ou dans le corps JSON.
3. Sous-domaine (ex. `ltm.domaine.com` → `LTM`) — **désactivé par défaut**
   (`AUDITRON_TENANT_SUBDOMAIN=false`).

> Pour une intégration tierce, **utilisez l'en-tête `X-Tenant`**. Les replis
> existent pour des cas limites côté clients officiels.

## Réponse : en-tête renvoyé

À chaque réponse, le serveur renвoie `X-Tenant: <code>` pour confirmer sur quel
établissement la requête a travaillé (utile au support).

## Erreurs liées au tenant

Si le tenant est absent ou invalide, la requête est refusée **avant**
authentification. Enveloppe : `{ "message": ..., "erreur": <code> }`.

| HTTP | `erreur` | Cause |
|---|---|---|
| 400 | `etablissement_absent` | Aucun `X-Tenant` ni repli fourni. |
| 404 | `etablissement_inconnu` | Code inconnu ou établissement non provisionné. |
| 402 | `abonnement_suspendu` | Abonnement suspendu — contacter Auditron. |
| 403 | `etablissement_inactif` | Établissement non actif. |

Voir [erreurs.md](erreurs.md) pour le détail.

## Conséquence pratique

- Un **token obtenu sur un établissement n'a de sens que pour cet
  établissement** : le compte vit dans la base du locataire. Combinez toujours
  `Authorization` et `X-Tenant` cohérents.
- Pour intégrer plusieurs établissements, gérez une paire (code tenant, token)
  par établissement.
