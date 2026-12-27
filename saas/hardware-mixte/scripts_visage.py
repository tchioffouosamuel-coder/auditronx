# Raccorde le moteur facial au build Arduino (env essai_visage).
#
# La plateforme compile les composants Espressif mais n'expose que ceux déjà
# fournis avec Arduino. Deux manques à combler :
#  - en-têtes : ceux d'esp-dl livrés avec Arduino sont d'une AUTRE version que
#    la bibliothèque compilée ici. Les nôtres passent donc en premier, sans
#    quoi les classes n'auraient pas la même disposition en mémoire ;
#  - édition de liens : les deux bibliothèques faciales.
import os

Import("env", "projenv")

composants = os.path.join(env.subst("$PROJECT_DIR"), "managed_components")
esp_dl = os.path.join(composants, "espressif__esp-dl")

# Repris de INCLUDE_DIRS dans espressif__esp-dl/CMakeLists.txt (cible esp32s3).
dossiers = [
    "dl", "dl/tool/include", "dl/tensor/include", "dl/base", "dl/base/kernel",
    "dl/base/isa", "dl/base/isa/tie728", "dl/math/include", "dl/model/include",
    "dl/module/include", "fbs_loader/include", "vision/detect", "vision/image",
    "vision/image/isa", "vision/recognition", "vision/classification",
]
chemins = [os.path.join(composants, "espressif__human_face_detect"),
           os.path.join(composants, "espressif__human_face_recognition")]
chemins += [os.path.join(esp_dl, *d.split("/")) for d in dossiers]

projenv.Prepend(CPPPATH=chemins)
env.Append(LIBS=["espressif__human_face_recognition", "espressif__human_face_detect"])
