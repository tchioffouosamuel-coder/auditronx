"""Copie la flash d'une borne dans un fichier : sauvegarder.py PORT FICHIER [DEBIT]

La carte doit déjà être en mode téléchargement, et y reste ensuite.
esptool laisse 64 blocs en vol pendant une lecture ; avec le pont CH343 de
cette carte, des octets se perdent. Ici chaque bloc est acquitté avant l'envoi
du suivant, et l'image entière est comparée au MD5 calculé par la puce.
"""
import hashlib
import os
import struct
import sys
import time

from esptool.cmds import detect_chip

TAILLE = 16 * 1024 * 1024
MORCEAU = 64 * 1024
BLOC = 4096


def lire(esp, adresse):
    esp.check_command("read flash", esp.ESP_CMDS["READ_FLASH"],
                      struct.pack("<IIII", adresse, MORCEAU, BLOC, 1))
    donnees = b""
    esp._port.timeout = 3
    while len(donnees) < MORCEAU:
        bloc = esp.read()
        if len(bloc) != BLOC:
            raise IOError(f"bloc de {len(bloc)} octets")
        donnees += bloc
        esp.write(struct.pack("<I", len(donnees)))
    if esp.read() != hashlib.md5(donnees).digest():
        raise IOError("MD5 du morceau différent")
    return donnees


def main():
    port, fichier = sys.argv[1], sys.argv[2]
    debit = int(sys.argv[3]) if len(sys.argv) > 3 else 921600
    if os.path.exists(fichier):
        sys.exit(f"Le fichier existe déjà : {fichier}")
    esp = detect_chip(port, connect_mode="no-reset", connect_attempts=5)
    if not esp.IS_STUB:
        esp = esp.run_stub()
    if debit != 115200:
        esp.change_baud(debit)
    vide = b"\xff" * MORCEAU
    md5_vide = hashlib.md5(vide).hexdigest()
    image = bytearray()
    reprises = 0
    debut = time.time()
    while len(image) < TAILLE:
        adresse = len(image)
        for essai in range(6):
            try:
                if esp.flash_md5sum(adresse, MORCEAU) == md5_vide:
                    image += vide
                else:
                    image += lire(esp, adresse)
                break
            except Exception as e:
                reprises += 1
                print(f"reprise à {adresse:#x} : {e}", flush=True)
                time.sleep(0.5)
                esp.flush_input()
                try:
                    esp.sync()
                except Exception:
                    pass
        else:
            sys.exit("Lecture impossible : sauvegarde abandonnée.")
        if len(image) % (1024 * 1024) == 0:
            print(f"{len(image) >> 20}/16 Mo, {time.time() - debut:.0f} s", flush=True)
    md5 = hashlib.md5(image).hexdigest()
    if esp.flash_md5sum(0, TAILLE) != md5:
        sys.exit("MD5 global différent : sauvegarde abandonnée.")
    with open(fichier, "wb") as f:
        f.write(image)
    print(f"Sauvegarde vérifiée, MD5 {md5}, {reprises} reprise(s)")


main()
