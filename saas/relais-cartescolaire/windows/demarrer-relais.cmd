@echo off
REM ============================================================================
REM  Lance le relais cartescolaire. Appelé au démarrage par la tâche planifiée
REM  "RelaisCartescolaire" (voir installer-tache-relais.ps1).
REM
REM  AVANT la première utilisation : remplace la valeur de RELAI_CLE ci-dessous
REM  par un secret long et aléatoire (le MÊME que dans l'URL mise sur Hostinger).
REM ============================================================================

REM --- À PERSONNALISER : ton secret (identique à celui de l'URL Hostinger) ---
set "RELAI_CLE=REMPLACE-MOI-par-un-secret-long-et-aleatoire"

REM Port local écouté par le relais (doit correspondre au port du tunnel).
set "PORT=8787"

REM Allowlist d'IP : utile derrière un tunnel Cloudflare (en-tête CF-Connecting-IP).
REM Derrière Tailscale Funnel, laisse vide — la sécurité vient du secret du chemin.
REM set "RELAI_IPS=46.17.175.151"

cd /d "%~dp0.."
node relai.js
