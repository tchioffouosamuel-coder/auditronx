# ============================================================================
#  Enregistre une tâche planifiée Windows qui lance le relais cartescolaire au
#  démarrage de l'ordinateur (même sans session ouverte), et le relance s'il
#  s'arrête.
#
#  À exécuter UNE FOIS, dans une fenêtre PowerShell "en tant qu'administrateur" :
#     powershell -ExecutionPolicy Bypass -File .\installer-tache-relais.ps1
#
#  Prérequis : Node.js installé pour TOUS les utilisateurs (node dans le PATH
#  système) et RELAI_CLE déjà renseigné dans demarrer-relais.cmd.
# ============================================================================

$ErrorActionPreference = 'Stop'

$dossier = Split-Path -Parent $MyInvocation.MyCommand.Definition
$script = Join-Path $dossier 'demarrer-relais.cmd'

if (-not (Test-Path $script)) {
    throw "Introuvable : $script"
}

$action = New-ScheduledTaskAction -Execute 'cmd.exe' -Argument "/c `"$script`""
$trigger = New-ScheduledTaskTrigger -AtStartup
$principal = New-ScheduledTaskPrincipal -UserId 'SYSTEM' -LogonType ServiceAccount -RunLevel Highest
$settings = New-ScheduledTaskSettingsSet `
    -AllowStartIfOnBatteries `
    -DontStopIfGoingOnBatteries `
    -StartWhenAvailable `
    -RestartCount 999 `
    -RestartInterval (New-TimeSpan -Minutes 1) `
    -ExecutionTimeLimit ([TimeSpan]::Zero)

Register-ScheduledTask -TaskName 'RelaisCartescolaire' `
    -Action $action -Trigger $trigger -Principal $principal -Settings $settings -Force | Out-Null

Write-Host "Tâche 'RelaisCartescolaire' enregistrée : le relais démarrera au prochain boot."
Write-Host "Pour le démarrer tout de suite :  Start-ScheduledTask -TaskName RelaisCartescolaire"
Write-Host "Vérif : ouvre http://localhost:8787/sante dans le navigateur (doit répondre 'ok')."
