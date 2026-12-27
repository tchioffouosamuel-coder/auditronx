@echo off
rem .\flash COM5   flashe la borne avec reprise automatique (voir flash.py)
set "PYTHONIOENCODING=utf-8"
chcp 65001 >nul
"C:\pio-core-mixte\penv\Scripts\python.exe" -u "%~dp0flash.py" %*
