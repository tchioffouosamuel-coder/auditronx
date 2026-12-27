# Flashe une borne par USB à partir des fichiers déjà compilés.
#
#   .\flasher.ps1 -Port COM5                      borne mixte (BLE)
#   .\flasher.ps1 -Port COM5 -Env essai_visage    essai du moteur facial
#   .\flasher.ps1 -Port COM5 -Sauvegarde D:\x.bin copie d'abord les 16 Mo de la carte
#   .\flasher.ps1 -Port COM5 -Restaurer D:\x.bin  remet une sauvegarde
#
# Quand « Connecting... » s'affiche, MAINTENIR le bouton BOOT de la carte
# jusqu'à « Connected » (cette carte ne passe pas seule en téléchargement).
#
# ATTENTION : la mémoire interne est entièrement effacée (réglages, token,
# pointages non synchronisés). La carte SD n'est pas touchée.
param(
    [Parameter(Mandatory)][string]$Port,
    [string]$Env = 'borne_mixte',
    [string]$Sauvegarde,
    [string]$Restaurer
)
$ErrorActionPreference = 'Stop'
$outil = 'C:\pio-core-mixte\penv\Scripts\esptool.exe'
$taille = 16MB
$commun = @('--chip', 'esp32s3', '--port', $Port, '--baud', '921600')

if ($Restaurer) {
    if ((Get-Item $Restaurer).Length -ne $taille) { throw 'La sauvegarde ne fait pas 16 Mo.' }
    $images = @('0x0', $Restaurer)
}
else {
    $images = @('0x0', "$PSScriptRoot\.pio\build\$Env\firmware.factory.bin",
        '0x810000', "$PSScriptRoot\modeles\human_face_detect.espdl",
        '0x8A0000', "$PSScriptRoot\modeles\human_face_feat.espdl")
}
# Tout vérifier avant d'effacer quoi que ce soit.
foreach ($f in $images[1, 3, 5]) {
    if ($f -and -not (Test-Path $f)) { throw "Fichier absent : $f (lancer .\compiler.ps1 d'abord)" }
}
if ($Sauvegarde -and (Test-Path $Sauvegarde)) { throw "La sauvegarde existe déjà : $Sauvegarde" }

Write-Host '>>> MAINTENEZ le bouton BOOT de la carte <<<' -ForegroundColor Yellow
& $outil @commun --connect-attempts 0 --after no-reset flash-id
if ($LASTEXITCODE -ne 0) { throw 'Connexion impossible' }
Write-Host '>>> Vous pouvez relâcher BOOT <<<' -ForegroundColor Green

if ($Sauvegarde) {
    & 'C:\pio-core-mixte\penv\Scripts\python.exe' "$PSScriptRoot\sauvegarder.py" $Port $Sauvegarde
    if ($LASTEXITCODE -ne 0 -or -not (Test-Path $Sauvegarde) -or (Get-Item $Sauvegarde).Length -ne $taille) { throw 'Sauvegarde échouée : rien n''a été effacé.' }
    Write-Host "Sauvegarde : $Sauvegarde  SHA256 $((Get-FileHash $Sauvegarde).Hash)"
}
& $outil @commun --before no-reset --after hard-reset write-flash --erase-all @images
if ($LASTEXITCODE -ne 0) { throw 'Flash échoué : relancer la commande.' }
