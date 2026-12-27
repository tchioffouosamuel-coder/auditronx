# Compile (et téléverse) la borne mixte avec un outillage PlatformIO isolé.
#
#   .\compiler.ps1                      compile
#   .\compiler.ps1 -Port COM5           compile, téléverse, ouvre le moniteur
#   .\compiler.ps1 -Port COM5 -Moniteur moniteur série seul
#   .\compiler.ps1 -Modeles             prépare les modèles faciaux (modeles\)
#   .\compiler.ps1 -Port COM5 -Modeles  les prépare et les flashe
#   (à faire une fois par borne, avant -Env essai_visage)
#
# C:\pio-core-mixte évite de mélanger Arduino 3.x avec l'Arduino 2.x qui
# compile les bornes en service (..\hardware, dans C:\pio-core). La variable
# n'est modifiée que le temps du script.
param(
    [string]$Port,
    [switch]$Moniteur,
    [switch]$Modeles,
    [string]$Env = 'borne_mixte'
)

$ancien = $env:PLATFORMIO_CORE_DIR
$env:PLATFORMIO_CORE_DIR = 'C:\pio-core-mixte'
# platformio.ini lit cette variable : sans elle, « pio run » direct s'arrête.
$env:BORNE_MIXTE_PLATEFORME = 'https://github.com/pioarduino/platform-espressif32/releases/download/55.03.313/platform-espressif32.zip'
# L'installateur d'outils d'Espressif refuse de tourner si cette variable de
# Git Bash est présente, et laisse alors un compilateur vide.
$ancienMsys = $env:MSYSTEM
$env:MSYSTEM = $null
Push-Location $PSScriptRoot
try {
    # Le composant esp-dl (moteur facial) a besoin de PyYAML, que l'outillage
    # n'installe pas dans son environnement ESP-IDF. Cet environnement n'existe
    # qu'après une première compilation avec le moteur facial : si elle échoue
    # sur « No module named 'yaml' », il suffit de la relancer.
    Get-ChildItem 'C:\pio-core-mixte\penv' -Filter '.espidf-*' -Directory -Force -ErrorAction Ignore | ForEach-Object {
        $python = Join-Path $_.FullName 'Scripts\python.exe'
        & $python -c 'import yaml' 2>$null
        if ($LASTEXITCODE -ne 0) {
            & 'C:\pio-core-mixte\penv\Scripts\uv.exe' pip install --python $python 'PyYAML==6.0.3'
        }
    }
    if ($Moniteur) {
        if (-not $Port) { throw 'Indiquez le port : -Port COM5' }
        pio device monitor -e $Env --port $Port
        return
    }
    if ($Modeles) {
        # Adresses : partitions human_face_det et human_face_feat de partitions.csv.
        $composants = 'managed_components'
        if (-not (Test-Path "$composants\espressif__esp-dl")) { throw 'Compilez d''abord : .\compiler.ps1 -Env essai_visage' }
        $python = 'C:\pio-core-mixte\penv\Scripts\python.exe'
        $empaqueter = "$composants\espressif__esp-dl\fbs_loader\pack_espdl_models.py"
        $detection = "$composants\espressif__human_face_detect\models\s3"
        $empreinte = "$composants\espressif__human_face_recognition\models\s3"
        New-Item -ItemType Directory -Force modeles | Out-Null
        & $python $empaqueter --model_path "$detection\human_face_detect_msr_s8_v1.espdl" "$detection\human_face_detect_mnp_s8_v1.espdl" --out_file modeles\human_face_detect.espdl
        if ($LASTEXITCODE -ne 0) { throw 'Préparation du modèle de détection échouée' }
        & $python $empaqueter --model_path "$empreinte\human_face_feat_mfn_s8_v1.espdl" --out_file modeles\human_face_feat.espdl
        if ($LASTEXITCODE -ne 0) { throw 'Préparation du modèle de reconnaissance échouée' }
        if ($Port) {
            & $python -m esptool --chip esp32s3 --port $Port write-flash 0x810000 modeles\human_face_detect.espdl 0x8A0000 modeles\human_face_feat.espdl
        }
        return
    }
    if ($Port) {
        pio run -e $Env -t upload --upload-port $Port
        if ($LASTEXITCODE -eq 0) { pio device monitor -e $Env --port $Port }
    }
    else {
        pio run -e $Env
    }
}
finally {
    Pop-Location
    $env:PLATFORMIO_CORE_DIR = $ancien
    $env:BORNE_MIXTE_PLATEFORME = $null
    $env:MSYSTEM = $ancienMsys
}
