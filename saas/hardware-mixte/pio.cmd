@echo off
rem Commande pio de la borne mixte :  .\pio run -t upload
rem Meme pio, mais avec l'outillage isole C:\pio-core-mixte (Arduino 3.x).
rem C:\pio-core, qui compile les bornes en service, n'est pas touche.
setlocal
set "PLATFORMIO_CORE_DIR=C:\pio-core-mixte"
set "BORNE_MIXTE_PLATEFORME=https://github.com/pioarduino/platform-espressif32/releases/download/55.03.313/platform-espressif32.zip"
set "ESPTOOL_CFGFILE=%~dp0esptool.cfg"
set "MSYSTEM="
"C:\pio-core\penv\Scripts\pio.exe" %*