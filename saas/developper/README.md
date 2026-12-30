# Développeurs Auditron X — site statique

Portail développeur de l'API Auditron X : page d'accueil, prise en main,
authentification, multi-tenant, endpoints et section « Obtenir une clé API ».

C'est un **site statique autonome**, sans dépendance externe ni backend :
HTML + CSS + un peu de JavaScript (thème clair/sombre, onglets d'exemples,
simulateur de clé illustratif).

## Contenu

```
saas/developper/
├── index.html    Page unique (accueil + sections ancrées)
├── styles.css    Thème clair/sombre, responsive
├── app.js        Bascule de thème, onglets de code, simulateur de clé
└── README.md     Ce fichier
```

La documentation de référence complète vit dans `saas/docs/` (Markdown) ; le
site y renvoie par des liens relatifs (`../docs/...`).

## Lancer / servir

Le site s'ouvre sans serveur : double-cliquez `index.html`, ou ouvrez-le dans un
navigateur. Les liens vers `../docs/*.md` pointent vers les fichiers Markdown du
dépôt.

Pour un rendu via serveur local (par ex. pour servir aussi les `.md`) :

```bash
# Python 3
cd saas/developper
python -m http.server 5500
# puis http://localhost:5500

# ou Node
npx serve .
```

## Choix de stack

Option **site statique** retenue (plutôt que React + Vite) : le portail doit
être autonome, ouvrable sans build ni backend, et sans CDN. Un seul fichier
HTML suffit pour présenter l'API et renvoyer vers la doc Markdown — plus simple
à maintenir et à déployer qu'un projet Vite pour ce besoin.

## Avertissement

Le **simulateur de clé API** de la section « Obtenir une clé API » est purement
illustratif (génération locale, aucun appel réseau). Auditron X n'expose pas
encore de vraie clé API distincte des jetons Sanctum — voir
`../docs/cles-api.md`.
