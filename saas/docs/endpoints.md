# Référence des endpoints

Sélection de ~12 endpoints réels et utiles à une intégration tierce. Tous les
chemins sont relatifs à la base URL `https://api.auditronx.com/api`.

**En-têtes communs** (sauf mention « public ») :

```
X-Tenant: LTM
Authorization: Bearer <token>
Accept: application/json
```

Conventions de périmètre (middlewares) rencontrées :
`backoffice` (compte d'administration `User` requis),
`scolarite` (gère la scolarité), `technique` (Conception/appareils),
`accreditation-admin`. Un endpoint sans middleware particulier est ouvert à
tout compte authentifié, le périmètre fin étant appliqué dans le contrôleur.

---

## 1. `GET /api/etablissement` — branding (public)

Identité visuelle de l'établissement, **sans authentification**.

```bash
curl -s https://api.auditronx.com/api/etablissement -H "X-Tenant: LTM"
```

```json
{ "data": { "code": "LTM", "nom": "...", "logo": "...", "couleurs": { "primaire": "#0a3d62" } } }
```

Source : `EtablissementCourantController::show`.

---

## 2. `POST /api/login` — connexion (public)

Voir [authentification.md](authentification.md).

```bash
curl -s -X POST .../api/login -H "X-Tenant: LTM" -H "Content-Type: application/json" \
  -d '{"identifier":"direction@ltm.cm","password":"secret"}'
```

```json
{ "token": "12|...", "user": { "id": 1, "email": "direction@ltm.cm" } }
```

---

## 3. `GET /api/me` — compte courant

```bash
curl -s .../api/me -H "X-Tenant: LTM" -H "Authorization: Bearer $TOKEN"
```

Renvoie le `User` (avec accréditation) ou l'`Enseignant` authentifié.
Source : `AuthController::me`.

---

## 4. `GET /api/etablissement/abonnement` — plan & quotas

Middleware : `backoffice`.

```bash
curl -s .../api/etablissement/abonnement -H "X-Tenant: LTM" -H "Authorization: Bearer $TOKEN"
```

```json
{
  "data": {
    "statut": "actif",
    "plan": { "code": "pro", "nom": "Pro", "max_personnel": 150, "max_bornes": 5, "fonctionnalites": ["..."] },
    "fin_le": "2026-08-31",
    "jours_restants": 244,
    "consommation": { "personnel": 92, "personnel_max": 150, "bornes": 3, "bornes_max": 5 },
    "quota_personnel_atteint": false
  }
}
```

Source : `EtablissementCourantController::abonnement`.

---

## 5. `GET /api/classes` — liste des classes (paginée)

Lecture ouverte à tout compte authentifié (périmètre d'accréditation appliqué).

```bash
curl -s ".../api/classes" -H "X-Tenant: LTM" -H "Authorization: Bearer $TOKEN"
```

Pagination Laravel standard (`paginate(50)`) :

```json
{
  "current_page": 1,
  "data": [
    { "id": 12, "code": "1F1", "nom": "1ère F1", "niveau": "Première", "cycle": "...",
      "specialite_apc": { "id": 3, "code": "ELT", "nom": "Électrotechnique" },
      "maquette_count": 14, "inscrits_count": 38 }
  ],
  "per_page": 50, "total": 27, "last_page": 1
}
```

Source : `ClasseController::index`.

---

## 6. `GET /api/classes/effectifs?annee=` — effectifs par classe

```bash
curl -s ".../api/classes/effectifs?annee=2025-2026" -H "X-Tenant: LTM" -H "Authorization: Bearer $TOKEN"
```

```json
{
  "annee": "2025-2026",
  "classes": [
    { "id": 12, "code": "1F1", "nom": "1ère F1", "niveau": "Première", "cycle": "...",
      "specialite": "Électrotechnique", "specialite_code": "ELT",
      "section": "Industriel", "systeme": "ESG Technique",
      "filles": 6, "garcons": 32, "total": 38, "redoublants": 4 }
  ]
}
```

Source : `ClasseController::effectifs`.

---

## 7. `GET /api/classes/{classe}/eleves?annee=` — liste de classe

Paramètre de chemin : `classe` = id de la classe. Query : `annee` (facultatif,
défaut = année courante).

```bash
curl -s ".../api/classes/12/eleves?annee=2025-2026" -H "X-Tenant: LTM" -H "Authorization: Bearer $TOKEN"
```

```json
{
  "classe": { "id": 12, "code": "1F1", "nom": "1ère F1", "niveau": "Première" },
  "annee_scolaire": "2025-2026",
  "effectif": 38,
  "eleves": [
    { "inscription_id": 801, "eleve_id": 500, "matricule_national": "CM-2019-00123",
      "nom_complet": "NKEN Awa", "sexe": "F", "date_naissance": "2008-05-14",
      "lieu_naissance": "Douala", "statut": "inscrit" }
  ]
}
```

Source : `EleveController::parClasse`.

---

## 8. `GET /api/eleves?classe_id=&annee=&q=` — élèves (paginé, recherche)

```bash
curl -s ".../api/eleves?q=nken&annee=2025-2026" -H "X-Tenant: LTM" -H "Authorization: Bearer $TOKEN"
```

Query : `annee`, `classe_id`, `q` (nom / prénoms / matricule national).
Renvoie une pagination Laravel (`paginate(50)`) d'élèves avec leurs
inscriptions de l'année. Source : `EleveController::index`.

---

## 9. `GET /api/mes-presences?debut=&fin=` — historique de pointage (enseignant)

**Authentification enseignant** requise (token d'un `Enseignant`). Par défaut :
le mois courant.

```bash
curl -s ".../api/mes-presences?debut=2026-12-01&fin=2026-12-31" \
  -H "X-Tenant: LTM" -H "Authorization: Bearer $TEACHER_TOKEN"
```

```json
[
  { "id": 9912, "date": "2026-12-29", "heure_arrivee": "07:28", "heure_depart": "15:02",
    "source": "qr", "minutes_retard": 0 }
]
```

Source : `MyPresenceController::index`.

---

## 10. `POST /api/attendance/scan` — pointage par QR + Wi-Fi

**Authentification device (enseignant)** requise. L'horodatage est généré côté
serveur.

```bash
curl -s -X POST .../api/attendance/scan \
  -H "X-Tenant: LTM" -H "Authorization: Bearer $TEACHER_TOKEN" \
  -H "Content-Type: application/json" \
  -d '{"qr_code":"QRP-LTM-ENTREE","bssid":"a4:2b:b0:11:22:33"}'
```

Corps : `qr_code` (requis), `bssid` (requis). Réponse **201** = l'enregistrement
de présence créé. Source : `AttendanceController::scan`.

---

## 11. `GET /api/dashboard?date=` — tableau de bord du jour

Présents / absents / retardataires / signalés pour le personnel accessible.

```bash
curl -s ".../api/dashboard?date=2026-12-30" -H "X-Tenant: LTM" -H "Authorization: Bearer $TOKEN"
```

Renvoie les KPIs et listes du jour (structure riche : voir
`DashboardController::index`).

---

## 12. `GET /api/notes?classe_module_id=&annee=&periode=` — notes / avancement

Sans `classe_module_id` : l'avancement de saisie de la classe. Avec : la grille
d'un module (une classe, une période, un module). Périmètre `PerimetreNotes` :
le backoffice voit tout, un enseignant seulement ses modules attribués.

```bash
curl -s ".../api/notes?classe_module_id=345&periode=1" \
  -H "X-Tenant: LTM" -H "Authorization: Bearer $TOKEN"
```

Compléments utiles du même domaine :
- `GET /api/mes-modules` — modules attribués à l'enseignant connecté.
- `GET /api/conseil` — état du conseil de classe (lecture).
- `GET /api/bulletins/{bulletin}/pdf` — bulletin en PDF (flux binaire).

Source : `NoteModuleController`, `AttributionModuleController`,
`ConseilClasseController`, `BulletinPdfController`.

---

## Notes transverses

- **Pagination** : les listes `index` renvoient l'enveloppe de pagination
  Laravel (`data`, `current_page`, `per_page`, `total`, `last_page`, `links`).
- **PDF / fichiers** : les routes `.../pdf`, `.../word`, `.../export-zip`
  renvoient un flux binaire, pas du JSON.
- **Écriture** : `POST`/`PUT`/`DELETE` sur classes, élèves, inscriptions, notes,
  etc. sont soumis à `backoffice` et souvent `scolarite`. Consultez
  `saas/api/routes/api.php` pour le périmètre exact de chaque route.
