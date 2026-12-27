# Borne mixte — pointage BLE/QR et reconnaissance faciale

Firmware pour ESP32-S3 N16R8 (16 Mo de flash, 8 Mo de PSRAM) avec caméra
OV5640 et lecteur micro-SD. Projet distinct de [`../hardware`](../hardware),
qui reste le firmware des bornes en service.

## État

| Étape | État |
|---|---|
| 1. Socle BLE sur ESP-IDF 5.5 | Compile ; **pas encore testé sur la carte** |
| 1 bis. Compatibilité du moteur facial | Compile et se lie ; **mémoire à mesurer sur la carte** |
| 2. Caméra (photo jointe au pointage) | À faire |
| 3. API et web (enrôlement, empreintes, consentement) | À faire |
| 4. Reconnaissance, capteur de présence, anti-doublon | À faire |
| 5. Pilote et calibrage du seuil | À faire |

## Compiler et flasher

Toujours depuis PowerShell, avec `compiler.ps1`. Il isole l'outillage dans
`C:\pio-core-mixte` ; l'installateur d'Espressif ne fonctionne pas sous Git Bash.

```powershell
.\compiler.ps1                                # firmware BLE seul
.\compiler.ps1 -Port COM5                     # + téléversement et moniteur

.\compiler.ps1 -Env essai_visage              # essai avec le moteur facial
.\compiler.ps1 -Port COM5 -Modeles            # modèles faciaux, une fois par borne
.\compiler.ps1 -Port COM5 -Env essai_visage
```

L'identité (établissement, token, WiFi) se règle comme sur les autres bornes :
console série (`help`) ou point d'accès de configuration.

## À savoir

- **Table de partitions** : la changer impose un flash USB.
- **Mises à jour à distance** : le binaire porte la variante `s3-mixte` ; les
  autres bornes le refusent, et celle-ci refuse les leurs.
- **`esp-sr`** (reconnaissance vocale, fournie avec Arduino) est retirée de
  `essai_visage` : incompatible avec la version d'`esp-dl` du moteur facial.
- **En-têtes `esp-dl`** : ceux fournis avec Arduino sont d'une autre version que
  la bibliothèque compilée. `scripts_visage.py` impose les bons.
- **TLS** : sa mémoire est prise uniquement en RAM interne. La PSRAM n'aide pas ;
  surveiller les lignes `[mem]` du moniteur.

## Broches

SD : CMD 38, CLK 39, D0 40. Buzzer : 21. Reprises de l'ancien prototype, à
confirmer sur la carte.

## Commande `pio`

Dans ce dossier, écrire `.\pio` et non `pio` : `pio.cmd` utilise l'outillage
isolé `C:\pio-core-mixte`. Le `pio` global s'arrête avec « Please specify
platform », ce qui protège l'outillage des bornes en service.

    .\pio run                                    compile
    .\pio run -t upload --upload-port COM5       compile et flashe
    .\pio device monitor --port COM5             moniteur série

Pendant l'envoi, maintenir BOOT quand le message s'affiche, jusqu'à « Connected ».
