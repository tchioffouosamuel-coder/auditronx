"""Flashe la borne par petits morceaux, avec reprise : flash.py PORT [ENV]

Écrit pour une carte dont la puce redémarre pendant l'envoi : elle revient en
mode téléchargement sans BOOT, donc on se reconnecte et on continue. Un
morceau déjà bon (MD5 calculé par la puce) n'est pas réécrit : relancer la
commande reprend où elle s'était arrêtée.
Journal : .pio/flash.log
"""
import contextlib
import hashlib
import io
import os
import sys
import time

import serial
from esptool.cmds import detect_chip, write_flash
from esptool.loader import StubFlasher

ICI = os.path.dirname(os.path.abspath(__file__))
MORCEAU = 32 * 1024
# Cause du dernier redémarrage : RTC_CNTL_RESET_STATE_REG, 6 bits bas.
REG_RESET = 0x60008038
CAUSES = {1: "mise sous tension ou bouton RESET", 3: "logiciel", 5: "sommeil profond",
          7: "watchdog TG0", 8: "watchdog TG1", 9: "watchdog RTC", 0x0B: "watchdog TG0 (coeur)",
          0x0C: "logiciel (coeur)", 0x0D: "watchdog RTC (coeur)", 0x0F: "BAISSE DE TENSION",
          0x10: "watchdog RTC (systeme)", 0x11: "watchdog TG1", 0x12: "super watchdog",
          0x13: "PARASITE D'HORLOGE", 0x15: "USB UART", 0x16: "USB JTAG", 0x17: "PARASITE D'ALIMENTATION"}
# Programmes d'écriture essayés tour à tour si rien n'avance.
MODES = ["programme rapide v1", "programme rapide v2", "ROM de la puce"]
journal = None


def dire(texte):
    print(texte, flush=True)
    journal.write(f"{time.strftime('%H:%M:%S')} {texte}\n")
    journal.flush()


def fermer(esp):
    with contextlib.suppress(Exception):
        esp._port.close()


def desactiver_watchdogs(esp):
    esp.write_reg(esp.RTC_CNTL_WDTWPROTECT_REG, esp.RTC_CNTL_WDT_WKEY)
    esp.write_reg(esp.RTC_CNTL_WDTCONFIG0_REG, 0)
    esp.write_reg(esp.RTC_CNTL_WDTWPROTECT_REG, 0)
    esp.write_reg(esp.RTC_CNTL_SWD_WPROTECT_REG, esp.RTC_CNTL_SWD_WKEY)
    esp.write_reg(esp.RTC_CNTL_SWD_CONF_REG,
                  esp.read_reg(esp.RTC_CNTL_SWD_CONF_REG) | esp.RTC_CNTL_SWD_AUTO_FEED_EN)
    esp.write_reg(esp.RTC_CNTL_SWD_WPROTECT_REG, 0)


def connecter(port, mode, premiere):
    """Reprend la carte en téléchargement, sinon demande BOOT."""
    esp = None
    if not premiere:
        try:
            with contextlib.redirect_stdout(io.StringIO()):
                esp = detect_chip(port, connect_mode="no-reset", connect_attempts=3)
        except Exception:
            esp = None
    if esp is None:
        print("\n" + "=" * 64)
        print(">>> MAINTENEZ LE BOUTON BOOT, jusqu'au message 'RELACHEZ' <<<")
        print("=" * 64, flush=True)
        with contextlib.redirect_stdout(io.StringIO()):
            esp = detect_chip(port, connect_mode="default-reset", connect_attempts=0)
        print(">>> Connecté : RELACHEZ BOOT <<<\n", flush=True)
    try:
        cause = esp.read_reg(REG_RESET) & 0x3F
        dire("Carte " + ":".join(f"{o:02x}" for o in esp.read_mac()))
        dire(f"Connexion ({MODES[mode]}). Dernier redémarrage : {CAUSES.get(cause, '?')} [{cause:#x}]")
        desactiver_watchdogs(esp)
        if mode < 2 and not esp.IS_STUB:
            StubFlasher.set_stub_subdir(str(mode + 1))
            with contextlib.redirect_stdout(io.StringIO()):
                esp = esp.run_stub()
    except Exception:
        fermer(esp)
        raise
    return esp


def main():
    global journal
    if len(sys.argv) < 2:
        sys.exit("Usage : .\\flash COM5 [borne_mixte|essai_visage]")
    port = sys.argv[1]
    env = sys.argv[2] if len(sys.argv) > 2 else "borne_mixte"
    images = [(0, f".pio/build/{env}/firmware.factory.bin")]
    if env == "essai_visage":
        images += [(0x810000, "modeles/human_face_detect.espdl"),
                   (0x8A0000, "modeles/human_face_feat.espdl")]
    morceaux = []
    for base, nom in images:
        with open(os.path.join(ICI, nom), "rb") as f:
            contenu = f.read()
        contenu += b"\xff" * (-len(contenu) % 4096)
        morceaux += [(base + i, contenu[i:i + MORCEAU]) for i in range(0, len(contenu), MORCEAU)]
    journal = open(os.path.join(ICI, ".pio", "flash.log"), "w", encoding="utf-8")
    dire(f"{env} : {len(morceaux)} morceaux à écrire sur {port}")

    esp, fait, mode, echecs, coupures, premiere = None, 0, 0, 0, 0, True
    while fait < len(morceaux):
        adresse, donnees = morceaux[fait]
        try:
            if esp is None:
                esp = connecter(port, mode, premiere)
                premiere = False
            if esp.flash_md5sum(adresse, len(donnees)) != hashlib.md5(donnees).hexdigest():
                with contextlib.redirect_stdout(io.StringIO()):
                    write_flash(esp, [(adresse, donnees)], force=True, no_progress=True)
                if esp.flash_md5sum(adresse, len(donnees)) != hashlib.md5(donnees).hexdigest():
                    raise IOError("contenu relu différent")
            fait += 1
            echecs = 0
            if fait % 5 == 0 or fait == len(morceaux):
                dire(f"{fait}/{len(morceaux)} morceaux écrits et vérifiés")
        except serial.SerialException as e:
            sys.exit(f"Port {port} indisponible (fermez le moniteur série) : {e}")
        except Exception as e:
            coupures += 1
            echecs += 1
            dire(f"Coupure n°{coupures} au morceau {fait + 1} : {str(e).splitlines()[0][:90]}")
            fermer(esp)
            esp = None
            if echecs % 3 == 0:
                mode = (mode + 1) % len(MODES)
            if echecs >= 12:
                sys.exit("Arrêt : 12 échecs de suite sur le même morceau. Journal : .pio/flash.log")
            time.sleep(0.5)

    dire(f"FLASH TERMINÉ ET VÉRIFIÉ ({coupures} coupure(s)). Démarrage de la carte :")
    fermer(esp)
    with serial.Serial() as p:
        p.port, p.baudrate, p.timeout, p.dtr, p.rts = port, 115200, 0.2, False, False
        p.open()
        p.rts = True
        time.sleep(0.2)
        p.rts = False
        fin = time.time() + 15
        texte = b""
        while time.time() < fin and len(texte) < 20000:
            texte += p.read(4096)
    dire(texte.decode("utf-8", "replace"))


main()
