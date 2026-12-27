// Essai de compatibilité du moteur facial (env essai_visage uniquement) :
// force l'édition de liens avec la détection et la reconnaissance. Remplacé
// par le vrai module à l'étape « reconnaissance ».
#if defined(ESSAI_VISAGE)
#include <Arduino.h>
#include <esp_heap_caps.h>
#include <human_face_detect.hpp>
#include <human_face_recognition.hpp>

/** Charge les deux modèles et mesure la mémoire prise. Les partitions de
 * modèles doivent avoir été flashées. */
void essaiVisage(Print &out)
{
    const size_t interne = heap_caps_get_free_size(MALLOC_CAP_INTERNAL);
    const size_t psram = heap_caps_get_free_size(MALLOC_CAP_SPIRAM);

    auto *detection = new HumanFaceDetect();
    auto *empreinte = new HumanFaceFeat();

    // Image noire : aucun visage attendu, mais les modèles sont exécutés.
    dl::image::img_t image{};
    image.width = 320;
    image.height = 240;
    image.pix_type = dl::image::DL_IMAGE_PIX_TYPE_RGB888;
    image.data = heap_caps_calloc(1, 320 * 240 * 3, MALLOC_CAP_SPIRAM);
    if (!image.data)
    {
        out.println("[visage] PSRAM insuffisante");
        return;
    }

    const uint32_t debut = millis();
    const size_t visages = detection->run(image).size();
    const uint32_t dureeDetection = millis() - debut;
    const std::vector<int> reperes = {120, 90, 130, 150, 160, 120, 200, 90, 190, 150};
    const uint32_t debutEmpreinte = millis();
    const bool ok = empreinte->run(image, reperes) != nullptr;

    out.printf("[visage] détection %u ms (%u visage), empreinte %u ms (%s) ; mémoire prise : interne %d o, PSRAM %d o\n",
               (unsigned)dureeDetection, (unsigned)visages, (unsigned)(millis() - debutEmpreinte), ok ? "ok" : "échec",
               (int)(interne - heap_caps_get_free_size(MALLOC_CAP_INTERNAL)),
               (int)(psram - heap_caps_get_free_size(MALLOC_CAP_SPIRAM)));
    free(image.data);
}
#endif
