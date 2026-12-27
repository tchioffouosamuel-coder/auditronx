# Auditron X

Gestion de la présence du personnel enseignant et administratif — voir
[CDC.md](CDC.md) pour le cahier des charges complet.

## Structure du dépôt

Le projet est une plateforme multi-établissement : une seule API, un seul
portail web, une seule application mobile et un même firmware de borne pour
tous les établissements. Chacun garde sa propre base de données. Tout le code
se trouve dans [`saas/`](saas).

| Dossier | Contenu |
|---|---|
| [`saas/api/`](saas/api) | API Laravel unique (espace établissement et espace éditeur) |
| [`saas/web/`](saas/web) | Portail React (Vite + Tailwind) |
| [`saas/mobile/`](saas/mobile) | Application Flutter |
| [`saas/hardware/`](saas/hardware) | Firmware ESP32 des bornes en service |
| [`saas/hardware-mixte/`](saas/hardware-mixte) | Firmware ESP32-S3 en développement : pointage BLE/QR et, à terme, reconnaissance faciale |
| [`saas/scripts/`](saas/scripts) | Scripts de reprise et de mise à jour de la production |
| [`brand/`](brand) | Logo et charte graphique |

Les anciennes copies par établissement (`api-ltm`, `web`, `mobile`, `hardware`
à la racine) ont été retirées ; elles restent consultables dans l'historique git.

## Documentation

- [saas/README.md](saas/README.md) : installation, démarrage et exploitation
- [saas/ARCHITECTURE.md](saas/ARCHITECTURE.md) : choix de conception
- [saas/MIGRATION.md](saas/MIGRATION.md) : reprise des anciennes instances
- [saas/BULLETINS-APC.md](saas/BULLETINS-APC.md) : bulletins APC

## Démarrage rapide

La première installation de l'API demande aussi de créer la base centrale et un
établissement : suivre [saas/README.md](saas/README.md#démarrage). Ensuite :

```bash
# API
cd saas/api
php artisan serve

# Portail web
cd saas/web
npm install
npm run dev

# Application mobile
cd saas/mobile
flutter pub get
flutter run --dart-define=AUDITRON_API_URL=http://10.0.2.2:8000/api
```
