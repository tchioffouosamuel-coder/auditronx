# Annonce le moment d'appuyer sur BOOT : la carte ne passe pas seule en
# mode téléchargement.
Import("env")


def avertir(source, target, env):
    print("")
    print("=" * 64)
    print(">>> MAINTENEZ LE BOUTON BOOT MAINTENANT, jusqu'a 'Connected' <<<")
    print("=" * 64, flush=True)


env.AddPreAction("upload", avertir)
