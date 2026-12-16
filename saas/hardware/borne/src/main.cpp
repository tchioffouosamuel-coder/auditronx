/**
 * ESP32 générique "borne" — serveur BLE local pour le téléphone de
 * l'enseignant ET client WiFi (STA) connecté au modem pour la synchro API.
 * Module ESP32 DevKit générique, pas nécessairement colocalisé avec le
 * modem.
 *
 * Variante T-Call (build `tcall_sim800l_borne`, -DBORNE_TCALL) : même borne,
 * mais l'accès internet passe par le SIM800L GPRS de la carte LilyGO T-Call
 * au lieu du WiFi (voir le bloc T-Call de config.h). Le WiFi ne sert plus
 * qu'au point d'accès de configuration.
 *
 * Le téléphone parle en BLE (pas WiFi local : négociation trop lente, voir
 * §hardware) — reçoit le pointage via une caractéristique BLE, l'écrit
 * immédiatement sur la micro-SD si elle est disponible (LittleFS en secours)
 * avant toute tentative réseau, puis un
 * moteur de pull périodique le pousse vers l'API dès qu'internet est
 * disponible. Un paquet n'est retiré de la file locale que sur confirmation
 * explicite de l'API (`ok` ou `rejected`) — jamais avant, pour ne rien perdre
 * en cas de coupure secteur ou réseau.
 */
#include <Arduino.h>
#include <WiFi.h>
#include <WebServer.h>
#include <HTTPClient.h>
#include <WiFiClientSecure.h>
#include <FS.h>
#include <LittleFS.h>
#include <SD.h>
#include <SPI.h>
#include <ArduinoJson.h>
#include <time.h>
#include <vector>
#include <deque>
#include <algorithm>
#include <mbedtls/base64.h>
#include <freertos/FreeRTOS.h>
#include <freertos/task.h>
#include <freertos/semphr.h>
#include <NimBLEDevice.h>
#include <esp_system.h>
#include <Update.h>
#include <Preferences.h>
#include <mbedtls/md.h>
#include <mbedtls/ssl.h>
#include <esp_ota_ops.h>
#include "soc/soc.h"
#include "soc/rtc_cntl_reg.h"

#include "config.h"

#if defined(BORNE_TCALL)
// TinyGSM : à définir AVANT l'inclusion. Tampon de réception agrandi : la
// poignée de main TLS reçoit plusieurs Ko d'affilée (certificats).
#define TINY_GSM_MODEM_SIM800
#define TINY_GSM_RX_BUFFER 1024
#include <Wire.h>
#include <TinyGsmClient.h>
#include <SSLClient.h>
#include "gsm_http.h"
// Même interface que HTTPClient (voir gsm_http.h) : les appels à l'API sont
// écrits une seule fois pour les deux variantes.
using ApiHttpClient = GsmHttpClient;
#else
using ApiHttpClient = HTTPClient;
#endif

// Versions majeures attendues : les suivantes ont changé d'API (signatures des
// callbacks BLE, documents JSON) et ne compilent pas avec ce code.
#if ARDUINOJSON_VERSION_MAJOR != 6
#error "Installez ArduinoJson 6.21.x (Benoit Blanchon) — la version 7 n'est pas compatible."
#endif
#if !__has_include(<NimBLESecurity.h>)
#error "Installez NimBLE-Arduino 1.4.3 (h2zero) — la version 2.x n'est pas compatible."
#endif

// Types utilisés dans des signatures de fonctions, déclarés avant toute
// fonction : l'IDE Arduino (version fichier unique test.cpp) insère ses
// prototypes automatiques avant la première fonction du fichier.
/** Position d'une ligne (un paquet) dans le fichier de la file. */
struct QueueLine
{
    size_t start;  // offset du premier octet
    size_t length; // sans le '\n' final
};

struct LogLine
{
    uint32_t seq;
    uint32_t uptime_ms;
    String message;
};

struct OtaManifest
{
    String version;
    String url;
    String sha256; // hex, 64 caractères
    size_t sizeBytes;
};

enum class OtaResult
{
    SUCCESS,
    NETWORK_ERROR, // transitoire : nouvel essai au prochain cycle
    CORRUPT,       // SHA256 incorrect / image refusée : version mise de côté
};

static WebServer server(80);
static uint32_t g_local_id_counter = 0;
static bool g_time_ready = false;
static String g_ble_address;
// Un scan BLE complet attend d'être traité par loop() (voir ScanCharCallbacks).
static volatile bool g_pendingScan = false;

static void beepBuzzer()
{
    tone(BUZZER_GPIO, 2400, 100);
}

static void makeLocalId(char *out, size_t outLen)
{
    snprintf(out, outLen, "borne-%lu-%lu", (unsigned long)millis(), (unsigned long)(++g_local_id_counter));
}

// ---------------------------------------------------------------------------
// Persistance de la file (micro-SD si disponible, LittleFS sinon ; une ligne
// JSON par paquet en attente).
// ---------------------------------------------------------------------------

// La synchro tourne dans sa propre tâche FreeRTOS (voir setup()/syncTask) pour
// lui donner une pile dédiée assez grande pour la poignée de main TLS de
// mbedTLS — elle peut donc s'exécuter en parallèle de handleScan() (tâche
// loop()/webserver), qui touche le même fichier sur la flash.
static SemaphoreHandle_t g_fsMutex = nullptr;
static FS *g_queueFs = &LittleFS;
static bool g_sd_ready = false;

static size_t queueCapacity()
{
    return g_sd_ready ? MAX_QUEUE_SIZE_SD : MAX_QUEUE_SIZE_LITTLEFS;
}

struct MutexGuard
{
    explicit MutexGuard(SemaphoreHandle_t sem) : _sem(sem)
    {
        if (_sem)
            xSemaphoreTake(_sem, portMAX_DELAY);
    }
    ~MutexGuard()
    {
        if (_sem)
            xSemaphoreGive(_sem);
    }
    SemaphoreHandle_t _sem;
};

// ---------------------------------------------------------------------------
// Moniteur série à distance : tout ce qui passe par g_log est écrit sur le
// port série ET gardé ligne par ligne dans un tampon RAM borné, poussé vers
// l'API par flushRemoteLogs() (tâche de synchro) pour consultation dans le
// backoffice. Utiliser g_log à la place de Serial pour tout message utile au
// diagnostic ; Serial direct pour ce qui ne doit rester que local.
// ---------------------------------------------------------------------------

class RemoteLogger : public Print
{
public:
    void begin()
    {
        _mutex = xSemaphoreCreateMutex();
    }

    size_t write(uint8_t c) override
    {
        return write(&c, 1);
    }

    size_t write(const uint8_t *buf, size_t size) override
    {
        Serial.write(buf, size);
        if (!REMOTE_LOG_ENABLED)
            return size;

        MutexGuard guard(_mutex);
        for (size_t i = 0; i < size; i++)
        {
            const uint8_t c = buf[i];
            if (c == '\n')
            {
                commitLine();
            }
            else if (c != '\r' && acceptByte(c))
            {
                _current += static_cast<char>(c);
            }
        }
        return size;
    }

    /** Copie jusqu'à `max` lignes les plus anciennes, sans les retirer du tampon. */
    void snapshot(std::vector<LogLine> &out, size_t max)
    {
        MutexGuard guard(_mutex);
        for (size_t i = 0; i < _lines.size() && out.size() < max; i++)
            out.push_back(_lines[i]);
    }

    /** Retire les lignes confirmées par l'API (seq <= lastSeq). Les lignes
     * imprimées pendant l'envoi, ou celles déjà écrasées faute de place, ne
     * sont pas touchées. */
    void ack(uint32_t lastSeq)
    {
        MutexGuard guard(_mutex);
        while (!_lines.empty() && _lines.front().seq <= lastSeq)
            _lines.pop_front();
    }

private:
    /** Tronque à LOG_LINE_MAX_LEN sans jamais couper un caractère UTF-8 en
     * deux (accents des messages) : une séquence invalide ferait rejeter tout
     * le lot par le décodeur JSON de l'API. */
    bool acceptByte(uint8_t c)
    {
        if (_overflow)
            return false;
        const bool continuation = (c & 0xC0) == 0x80;
        if (_current.length() < LOG_LINE_MAX_LEN - 4 || (continuation && _current.length() < LOG_LINE_MAX_LEN))
            return true;
        _overflow = true;
        return false;
    }

    void commitLine()
    {
        if (_current.length() > 0)
        {
            if (_lines.size() >= LOG_BUFFER_MAX_LINES)
                _lines.pop_front();
            if (_overflow)
                _current += "…";
            _lines.push_back({++_seq, (uint32_t)millis(), _current});
        }
        _current = "";
        _overflow = false;
    }

    SemaphoreHandle_t _mutex = nullptr;
    std::deque<LogLine> _lines;
    String _current;
    bool _overflow = false;
    uint32_t _seq = 0;
};

static RemoteLogger g_log;

// ---------------------------------------------------------------------------
// Identité de la borne : établissement, token API, WiFi du site.
//
// Lue en NVS et non compilée dans le binaire (voir le long commentaire de
// config.h) : une seule image sert toute la flotte, de tous les
// établissements, et activer un firmware sur la mauvaise ligne du backoffice
// ne peut plus repointer une borne vers la base d'un autre lycée.
//
// Chargée une fois au démarrage et jamais relue : le tenant part dans chaque
// en-tête HTTP et le SSID est passé au pilote WiFi, les relire à chaud
// ferait travailler la borne sur deux identités dans la même session. Un
// `set` demande donc un `reboot`.
// ---------------------------------------------------------------------------

struct BorneIdentity
{
    String tenant;
    String token;
    String ssids[WIFI_NETWORK_COUNT];
    String wifiPasswords[WIFI_NETWORK_COUNT];
    String label;
#if defined(BORNE_TCALL)
    String apn;
    String apnUser;
    String apnPass;
    String simPin;
#endif
};

static BorneIdentity g_identity;
// Les trois valeurs sans lesquelles la borne ne peut rien faire d'utile sont
// présentes. Le label n'en fait pas partie : il est cosmétique.
static bool g_provisioned = false;

/** Token tronqué pour l'affichage : il ne doit jamais être réimprimé en
 * clair, ni au moniteur série local, ni dans le moniteur à distance du
 * backoffice qui recopie les mêmes lignes. */
static String maskedToken(const String &token)
{
    if (token.isEmpty())
        return "(vide)";

    const int separator = token.indexOf('|');
    const String prefix = separator > 0 ? token.substring(0, separator + 1) : token.substring(0, 2);

    return prefix + "…(" + String(token.length()) + " caractères)";
}

static bool identityIsComplete(const BorneIdentity &identity)
{
#if defined(BORNE_TCALL)
    // Le WiFi ne sert pas à joindre l'API sur cette carte : c'est l'APN qui
    // est indispensable.
    return !identity.tenant.isEmpty() && !identity.token.isEmpty() && !identity.apn.isEmpty();
#endif
    bool hasWifiNetwork = false;
    for (size_t i = 0; i < WIFI_NETWORK_COUNT; ++i)
        hasWifiNetwork = hasWifiNetwork || !identity.ssids[i].isEmpty();

    return !identity.tenant.isEmpty() && !identity.token.isEmpty() && hasWifiNetwork;
}

static BorneIdentity identityRead()
{
    Preferences prefs;
    BorneIdentity identity;

    // Lecture seule : une NVS absente (borne neuve, partition effacée) ne doit
    // pas être créée ici — l'état d'usine est une information, pas une panne.
    if (!prefs.begin(NVS_IDENTITY_NAMESPACE, true))
        return identity;

    identity.tenant = prefs.getString(NVS_KEY_TENANT, "");
    identity.token = prefs.getString(NVS_KEY_TOKEN, "");
    for (size_t i = 0; i < WIFI_NETWORK_COUNT; ++i)
    {
        identity.ssids[i] = prefs.getString(NVS_WIFI_SSID_KEYS[i], "");
        identity.wifiPasswords[i] = prefs.getString(NVS_WIFI_PASSWORD_KEYS[i], "");
    }
    identity.label = prefs.getString(NVS_KEY_LABEL, "");
#if defined(BORNE_TCALL)
    identity.apn = prefs.getString(NVS_KEY_APN, "");
    identity.apnUser = prefs.getString(NVS_KEY_APN_USER, "");
    identity.apnPass = prefs.getString(NVS_KEY_APN_PASS, "");
    identity.simPin = prefs.getString(NVS_KEY_SIM_PIN, "");
#endif
    prefs.end();

    return identity;
}

static bool identityWriteField(const char *key, const String &value)
{
    Preferences prefs;
    if (!prefs.begin(NVS_IDENTITY_NAMESPACE, false))
        return false;

    // putString renvoie le nombre d'octets écrits, donc 0 pour une chaîne
    // vide : sans la seconde clause, un réseau WiFi ouvert (mot de passe
    // vide) passerait pour un échec d'écriture.
    const bool ok = prefs.putString(key, value) > 0 || value.isEmpty();
    prefs.end();

    return ok;
}

static void identityClear()
{
    Preferences prefs;
    if (!prefs.begin(NVS_IDENTITY_NAMESPACE, false))
        return;

    prefs.clear();
    prefs.end();
}

/**
 * Recopie les graines de config.h en NVS, uniquement si la NVS est vide.
 *
 * C'est le chemin de bascule des bornes déjà scellées, qui tournent avec une
 * identité compilée : leur livrer un binaire neutre les rendrait muettes.
 * La condition « NVS vide » est essentielle — sans elle, un OTA d'un binaire
 * encore porteur de graines écraserait l'identité d'une borne provisionnée et
 * la repointerait sur l'établissement de la graine.
 */
static bool identitySeedIfEmpty(BorneIdentity &identity)
{
    if (identityIsComplete(identity))
        return false;

    BorneIdentity seed;
    seed.tenant = PROVISION_SEED_TENANT;
    seed.token = PROVISION_SEED_TOKEN;
    seed.ssids[0] = PROVISION_SEED_SSID;
    seed.wifiPasswords[0] = PROVISION_SEED_WIFI_PASSWORD;
#if defined(BORNE_TCALL)
    seed.apn = PROVISION_SEED_APN;
#endif

    if (!identityIsComplete(seed))
        return false;

    identityWriteField(NVS_KEY_TENANT, seed.tenant);
    identityWriteField(NVS_KEY_TOKEN, seed.token);
    identityWriteField(NVS_WIFI_SSID_KEYS[0], seed.ssids[0]);
    identityWriteField(NVS_WIFI_PASSWORD_KEYS[0], seed.wifiPasswords[0]);
#if defined(BORNE_TCALL)
    identityWriteField(NVS_KEY_APN, seed.apn);
#endif

    identity = identityRead();
    g_log.printf("[identite] graines de config.h recopiees en NVS (etablissement %s)\n", identity.tenant.c_str());

    return true;
}

/** Nom BLE annoncé : le label s'il est renseigné, le défaut de config.h sinon. */
static const char *bleDeviceName()
{
    return g_identity.label.isEmpty() ? BLE_DEFAULT_LABEL : g_identity.label.c_str();
}

/** Charge l'identité au démarrage et renseigne g_provisioned. */
static void identitySetup()
{
    g_identity = identityRead();
    identitySeedIfEmpty(g_identity);
    g_provisioned = identityIsComplete(g_identity);

    if (!g_provisioned)
        return;

    // Quel établissement cette borne croit-elle servir ? La question n'avait
    // aucune réponse observable : le code était compilé, invisible une fois
    // le boîtier fermé. La ligne part aussi au moniteur à distance du
    // backoffice, où elle sert de contrôle après chaque OTA.
    g_log.printf("[identite] etablissement=%s, borne=%s, token=%s\n",
                 g_identity.tenant.c_str(), bleDeviceName(), maskedToken(g_identity.token).c_str());
#if defined(BORNE_TCALL)
    g_log.printf("[identite] reseau GPRS, APN=%s, PIN SIM %s\n",
                 g_identity.apn.c_str(), g_identity.simPin.isEmpty() ? "non renseigne" : "renseigne");
#endif
}

// ---------------------------------------------------------------------------
// Console de mise en service, sur le port série.
//
// Volontairement réduite à l'essentiel : la mise en service est déjà un acte
// physique (boîtier ouvert, USB branché). Un portail d'appairage WiFi serait
// plus confortable sur site, mais il demanderait un serveur HTTP et un mode
// AP, et cet ESP32 est sans PSRAM — config.h documente déjà la pression
// mémoire du TLS. À reprendre si la flotte grandit.
// ---------------------------------------------------------------------------

static String g_serialLine;

static void printProvisioningHelp()
{
    Serial.println(F("[console] commandes :"));
    Serial.println(F("  set tenant <CODE>     code de l'etablissement (en-tete X-Tenant)"));
    Serial.println(F("  set token <TOKEN>     token Sanctum du device relay_gateway"));
    Serial.println(F("  set ssid <SSID>       reseau WiFi 1 (reseaux 2 a 5 : ssid2...ssid5)"));
    Serial.println(F("  set wifi <MOTDEPASSE> mot de passe reseau 1 (wifi2...wifi5)"));
    Serial.println(F("  set label <NOM>       nom BLE annonce (facultatif)"));
#if defined(BORNE_TCALL)
    Serial.println(F("  set apn <APN>         APN de l'operateur (obligatoire sur T-Call)"));
    Serial.println(F("  set apnuser <ID>      identifiant APN (facultatif)"));
    Serial.println(F("  set apnpass <MDP>     mot de passe APN (facultatif)"));
    Serial.println(F("  set pin <CODE>        code PIN de la SIM (facultatif)"));
#endif
    Serial.println(F("  clear wifi<N>         efface le reseau WiFi N (1 a 5)"));
    Serial.println(F("  show                  identite enregistree (token masque)"));
    Serial.println(F("  clear                 efface l'identite (avant de deplacer la borne)"));
    Serial.println(F("  reboot                redemarre pour appliquer"));
}

static void printProvisioningState()
{
    const BorneIdentity stored = identityRead();

    Serial.println(F("[console] identite enregistree :"));
    Serial.printf("  tenant : %s\n", stored.tenant.isEmpty() ? "(vide)" : stored.tenant.c_str());
    Serial.printf("  token  : %s\n", maskedToken(stored.token).c_str());
    for (size_t i = 0; i < WIFI_NETWORK_COUNT; ++i)
    {
        Serial.printf("  ssid%u  : %s\n", (unsigned)(i + 1),
                      stored.ssids[i].isEmpty() ? "(vide)" : stored.ssids[i].c_str());
        Serial.printf("  wifi%u  : %s\n", (unsigned)(i + 1),
                      stored.wifiPasswords[i].isEmpty() ? "(vide)" : "(renseigne)");
    }
    Serial.printf("  label  : %s\n", stored.label.isEmpty() ? BLE_DEFAULT_LABEL : stored.label.c_str());
#if defined(BORNE_TCALL)
    Serial.printf("  apn    : %s\n", stored.apn.isEmpty() ? "(vide)" : stored.apn.c_str());
    Serial.printf("  apnuser: %s\n", stored.apnUser.isEmpty() ? "(vide)" : stored.apnUser.c_str());
    Serial.printf("  apnpass: %s\n", stored.apnPass.isEmpty() ? "(vide)" : "(renseigne)");
    Serial.printf("  pin    : %s\n", stored.simPin.isEmpty() ? "(vide)" : "(renseigne)");
    Serial.printf("  etat   : %s\n", identityIsComplete(stored) ? "complete" : "INCOMPLETE (tenant, token et apn sont requis)");
#else
    Serial.printf("  etat   : %s\n", identityIsComplete(stored) ? "complete" : "INCOMPLETE (tenant, token et un reseau WiFi sont requis)");
#endif

    if (identityIsComplete(stored) && !g_provisioned)
        Serial.println(F("  (identite complete mais pas encore active : faites 'reboot')"));
}

/** `set <cle> <valeur>` — la valeur est tout le reste de la ligne, pour
 * accepter les SSID et mots de passe contenant des espaces. Les espaces de
 * début et de fin sont retirés : un mot de passe qui en comporte doit être
 * saisi autrement (rarissime, et indiscernable d'une faute de frappe ici). */
static void executeSetCommand(const String &arguments)
{
    const int separator = arguments.indexOf(' ');
    if (separator <= 0)
    {
        Serial.println(F("[console] usage : set <tenant|token|ssid[2-5]|wifi[2-5]|label> <valeur>"));
        return;
    }

    const String key = arguments.substring(0, separator);
    String value = arguments.substring(separator + 1);
    value.trim();

    if (value.isEmpty())
    {
        Serial.println(F("[console] valeur vide : utilisez 'clear' pour effacer l'identite"));
        return;
    }

    const char *nvsKey = nullptr;
    if (key == "tenant")
        nvsKey = NVS_KEY_TENANT;
    else if (key == "token")
        nvsKey = NVS_KEY_TOKEN;
    else if (key == "label")
        nvsKey = NVS_KEY_LABEL;
#if defined(BORNE_TCALL)
    else if (key == "apn")
        nvsKey = NVS_KEY_APN;
    else if (key == "apnuser")
        nvsKey = NVS_KEY_APN_USER;
    else if (key == "apnpass")
        nvsKey = NVS_KEY_APN_PASS;
    else if (key == "pin")
        nvsKey = NVS_KEY_SIM_PIN;
#endif
    else
    {
        for (size_t i = 0; i < WIFI_NETWORK_COUNT; ++i)
        {
            String suffix;
            if (i > 0)
                suffix = String(i + 1);
            if (key == String("ssid") + suffix)
                nvsKey = NVS_WIFI_SSID_KEYS[i];
            else if (key == String("wifi") + suffix)
                nvsKey = NVS_WIFI_PASSWORD_KEYS[i];
        }
    }

    if (!nvsKey)
    {
        Serial.printf("[console] cle inconnue : %s\n", key.c_str());
        printProvisioningHelp();
        return;
    }

    if (!identityWriteField(nvsKey, value))
    {
        Serial.println(F("[console] ECHEC d'ecriture en NVS"));
        return;
    }

    // Ni le token ni le mot de passe ne sont réimprimés, même en
    // confirmation de saisie : la ligne resterait dans le scrollback du
    // terminal de celui qui provisionne.
    const bool secret = key == "token" || key.startsWith("wifi") || key == "apnpass" || key == "pin";
    Serial.printf("[console] %s enregistre : %s\n", key.c_str(), secret ? "(valeur masquee)" : value.c_str());
    Serial.println(F("[console] 'reboot' pour appliquer"));
}

static void executeProvisioningCommand(String line)
{
    line.trim();
    if (line.isEmpty())
        return;

    const int separator = line.indexOf(' ');
    const String command = separator > 0 ? line.substring(0, separator) : line;
    const String arguments = separator > 0 ? line.substring(separator + 1) : String();

    if (command == "set")
        executeSetCommand(arguments);
    else if (command == "show")
        printProvisioningState();
    else if (command == "help" || command == "?")
        printProvisioningHelp();
    else if (command == "clear" && arguments.startsWith("wifi"))
    {
        const String indexText = arguments.substring(4);
        const int index = indexText.toInt();
        if (index < 1 || index > (int)WIFI_NETWORK_COUNT || String(index) != indexText)
        {
            Serial.println(F("[console] usage : clear wifi<N> (N de 1 a 5)"));
            return;
        }

        const size_t slot = (size_t)(index - 1);
        Preferences prefs;
        if (!prefs.begin(NVS_IDENTITY_NAMESPACE, false))
        {
            Serial.println(F("[console] ECHEC d'ouverture de la NVS"));
            return;
        }
        bool ok = true;
        if (prefs.isKey(NVS_WIFI_SSID_KEYS[slot]))
            ok = prefs.remove(NVS_WIFI_SSID_KEYS[slot]) && ok;
        if (prefs.isKey(NVS_WIFI_PASSWORD_KEYS[slot]))
            ok = prefs.remove(NVS_WIFI_PASSWORD_KEYS[slot]) && ok;
        prefs.end();
        Serial.println(ok ? "[console] reseau WiFi efface, 'reboot' pour appliquer"
                          : "[console] ECHEC d'effacement du reseau WiFi");
    }
    else if (command == "clear")
    {
        identityClear();
        Serial.println(F("[console] identite effacee, 'reboot' pour repasser en etat d'usine"));
    }
    else if (command == "reboot")
    {
        Serial.println(F("[console] redemarrage..."));
        delay(200);
        ESP.restart();
    }
    else
    {
        Serial.printf("[console] commande inconnue : %s\n", command.c_str());
        printProvisioningHelp();
    }
}

/** Appelée depuis loop(), y compris en état d'usine — c'est la seule voie de
 * mise en service, elle ne doit dépendre de rien d'autre. */
static void handleProvisioningConsole()
{
    while (Serial.available() > 0)
    {
        const char c = (char)Serial.read();

        /*
          CR, LF ou CRLF valent tous fin de ligne : selon le terminal, la
          touche Entrée envoie l'un ou l'autre (CRLF par défaut dans
          `pio device monitor`, CR seul dans le moniteur de l'IDE Arduino
          réglé sur « Retour chariot », rien du tout s'il est sur « Aucun »).
          N'agir que sur LF rendait la console inutilisable dans le deuxième
          cas, sans aucun indice : la commande était tapée mais jamais
          exécutée. La ligne vide que produit le second caractère d'un CRLF
          est ignorée par executeProvisioningCommand().
        */
        if (c == '\r' || c == '\n')
        {
            const String line = g_serialLine;
            g_serialLine = "";
            if (!line.isEmpty())
                Serial.println();
            executeProvisioningCommand(line);
            continue;
        }

        // Correction de frappe : un token Sanctum fait une cinquantaine de
        // caractères, le retaper en entier pour une faute serait pénible.
        if (c == 0x08 || c == 0x7F) // retour arrière, suppression
        {
            if (g_serialLine.length() > 0)
            {
                g_serialLine.remove(g_serialLine.length() - 1);
                Serial.print(F("\b \b"));
            }
            continue;
        }

        // Plafond du tampon : une ligne plus longue qu'un token Sanctum avec
        // sa marge ne peut venir que d'un collage accidentel.
        if (g_serialLine.length() < 256)
        {
            g_serialLine += c;

            /*
              La borne renvoie les caractères reçus : les moniteurs série
              n'activent pas l'écho local par défaut, et saisir un token de
              cinquante caractères sans rien voir à l'écran est intenable. Ne
              pas activer l'écho du terminal par-dessus (`--echo`), chaque
              caractère apparaîtrait en double.
            */
            Serial.write((uint8_t)c);
        }
    }
}

/** État d'usine : la borne n'a ni BLE ni réseau, seul le port série répond. */
static void announceFactoryState()
{
    static uint32_t lastPrompt = 0;
    static bool first = true;

    if (!first && millis() - lastPrompt < PROVISION_PROMPT_INTERVAL_MS)
        return;
    lastPrompt = millis();

    Serial.println();
    Serial.println(F("[identite] BORNE NON PROVISIONNEE — hors service"));
    Serial.println(F("[identite] ni BLE ni reseau : aucun pointage n'est accepte"));
    printProvisioningState();

    if (first)
    {
        first = false;
        printProvisioningHelp();

        // Trois bips au premier passage seulement : un technicien sur site
        // sans ordinateur doit pouvoir distinguer une borne hors service
        // d'une borne morte, sans que l'établissement subisse un bip
        // permanent toutes les quinze secondes.
        for (int i = 0; i < 3; i++)
        {
            beepBuzzer();
            delay(180);
        }
    }
}

// ---------------------------------------------------------------------------
// Carte SD qui décroche en service (alimentation, faux contact) : le pilote
// échoue alors à chaque accès ("sdSelectCard(): Select Failed") et, sans
// repli, tout pointage est refusé au téléphone faute de pouvoir l'écrire. La
// file bascule donc sur LittleFS, puis revient sur la carte quand elle répond
// à nouveau (voir superviseStorage()).
// ---------------------------------------------------------------------------

// Carte vue au moins une fois depuis le démarrage : sans ça, pas de nouvelle
// tentative de montage (borne installée sans carte).
static bool g_sd_seen = false;
static uint32_t g_sdLastRetryMs = 0;

static bool mountSd()
{
    return SD.begin(SD_CS_GPIO, SPI, SD_SPI_FREQUENCY_HZ, "/sdcard", 5, false);
}

/** Lecture d'un secteur brut : contrairement à exists()/open(), un échec ne
 * se confond pas avec « fichier absent ». */
static bool sdResponds()
{
    uint8_t sector[512];
    return SD.readRAW(sector, 0);
}

/** Bascule la file sur LittleFS. g_fsMutex doit être tenu par l'appelant. */
static void markSdLost()
{
    SD.end();
    g_queueFs = &LittleFS;
    g_sd_ready = false;
    g_sdLastRetryMs = millis();
    g_log.println("[sd] carte perdue : pointages enregistrés en mémoire interne ; ceux restés sur la carte partiront à son retour");
}

static size_t queueLength()
{
    MutexGuard guard(g_fsMutex);
    if (!g_queueFs->exists(QUEUE_FILE))
        return 0;
    File f = g_queueFs->open(QUEUE_FILE, "r");
    if (!f)
        return 0;
    // Comptage par blocs, sans construire une String par ligne : une ligne
    // avec selfie pèse ~10 Ko, autant d'allocations qui morcellent le tas.
    size_t n = 0;
    bool lineHasContent = false;
    uint8_t buf[256];
    int read;
    while ((read = f.read(buf, sizeof(buf))) > 0)
    {
        for (int i = 0; i < read; i++)
        {
            if (buf[i] == '\n')
            {
                if (lineHasContent)
                    n++;
                lineHasContent = false;
            }
            else if (buf[i] != '\r' && buf[i] != ' ')
            {
                lineHasContent = true;
            }
        }
    }
    if (lineHasContent)
        n++;
    f.close();
    return n;
}

// Marqueur posé à la place du selfie dans le JSON du paquet (voir
// processScan) : appendToQueue() le remplace par le base64 de la photo,
// encodé par blocs directement vers le fichier.
static const char PHOTO_PLACEHOLDER[] = "@@PHOTO@@";

/**
 * Ajoute un paquet à la file. Si `photo` n'est pas vide, son base64 est écrit
 * à l'emplacement de PHOTO_PLACEHOLDER, par blocs de 576 octets (multiple de
 * 3 : pas de remplissage "=" au milieu) — jamais de copie base64 complète en
 * RAM, contrairement à l'ancienne version (document JSON de 20 Ko + String
 * base64 + String sérialisée).
 *
 * false si la ligne n'a pas été entièrement écrite (flash/SD pleine ou
 * absente) : l'appelant ne doit alors PAS confirmer le scan au téléphone.
 */
static bool appendToQueue(const String &json, const std::vector<uint8_t> &photo)
{
    MutexGuard guard(g_fsMutex);
    File f = g_queueFs->open(QUEUE_FILE, "a", true);
    if (!f && g_sd_ready)
    {
        // Carte muette : le pointage en cours part en mémoire interne plutôt
        // que d'être refusé au téléphone.
        markSdLost();
        f = g_queueFs->open(QUEUE_FILE, "a", true);
    }
    if (!f)
    {
        g_log.println("[queue] échec ouverture flash en écriture");
        return false;
    }

    size_t expected = 0;
    size_t written = 0;
    const int at = photo.empty() ? -1 : json.indexOf(PHOTO_PLACEHOLDER);
    if (at < 0)
    {
        expected += json.length();
        written += f.print(json);
    }
    else
    {
        expected += at;
        written += f.write(reinterpret_cast<const uint8_t *>(json.c_str()), at);

        unsigned char encoded[769]; // 576 octets -> 768 caractères + '\0'
        for (size_t offset = 0; offset < photo.size(); offset += 576)
        {
            const size_t n = std::min<size_t>(576, photo.size() - offset);
            size_t encodedLen = 0;
            mbedtls_base64_encode(encoded, sizeof(encoded), &encodedLen, photo.data() + offset, n);
            expected += encodedLen;
            written += f.write(encoded, encodedLen);
        }

        const char *tail = json.c_str() + at + strlen(PHOTO_PLACEHOLDER);
        expected += strlen(tail);
        written += f.print(tail);
    }
    expected += 1;
    written += f.print('\n');
    f.close();

    if (written != expected)
    {
        // La ligne partielle éventuelle sera purgée comme invalide (voir removeFromQueue).
        g_log.printf("[queue] écriture incomplète (%u/%u octets), stockage plein ?\n", (unsigned)written, (unsigned)expected);
        return false;
    }
    return true;
}

/** Un paquet exploitable : objet JSON avec un local_id non vide. Une ligne
 * `null`, un scalaire ou un objet sans local_id (écrit par une version
 * antérieure à cause d'un DynamicJsonDocument non alloué, voir processScan)
 * ne passera jamais la validation de l'API et ne peut pas être purgé par son
 * local_id : il bloquerait la file indéfiniment (422 en boucle). */
static bool isValidPacket(const JsonDocument &doc)
{
    const char *localId = doc["local_id"] | "";
    return doc.is<JsonObjectConst>() && localId[0] != '\0';
}

/** Lecteur ArduinoJson limité à une ligne de la file. Sans cette borne, une
 * ligne tronquée (coupure pendant l'écriture) ferait déborder l'analyse sur
 * la ligne suivante. */
struct BoundedFileReader
{
    File &file;
    size_t remaining;

    int read()
    {
        if (remaining == 0)
            return -1;
        remaining--;
        return file.read();
    }

    size_t readBytes(char *buffer, size_t length)
    {
        const size_t n = file.readBytes(buffer, std::min(length, remaining));
        remaining -= n;
        return n;
    }
};

/** Place le curseur juste après la ligne (borné à la taille du fichier : un
 * seek au-delà de la fin échoue sur LittleFS et laisserait le curseur en place). */
static void skipQueueLine(File &f, const QueueLine &line)
{
    f.seek(std::min<size_t>(line.start + line.length + 1, f.size()));
}

/**
 * Place le curseur au début de la prochaine ligne non vide et en donne la
 * position/longueur ; false en fin de fichier. La file est parcourue par
 * blocs, directement dans le fichier : plus aucune ligne n'est chargée dans
 * une String pour être simplement inspectée ou recopiée. Une ligne avec
 * selfie pèse ~10 Ko et String grossit par pas de 16 octets : des centaines
 * de réallocations, à chaque cycle de synchro, qui morcelaient le tas
 * jusqu'à priver mbedTLS de ses blocs de 17 Ko ("SSL - Memory allocation
 * failed").
 */
static bool nextQueueLine(File &f, QueueLine &line)
{
    uint8_t buf[128];
    for (;;)
    {
        line.start = f.position();
        line.length = 0;
        bool ended = false;
        bool hasContent = false;
        int read;
        while (!ended && (read = f.read(buf, sizeof(buf))) > 0)
        {
            for (int i = 0; i < read; i++)
            {
                if (buf[i] == '\n')
                {
                    ended = true;
                    break;
                }
                if (buf[i] != '\r' && buf[i] != ' ')
                    hasContent = true;
                line.length++;
            }
        }
        if (hasContent)
        {
            f.seek(line.start);
            return true;
        }
        if (!ended)
            return false; // fin de fichier
        skipQueueLine(f, line);
    }
}

/**
 * Analyse une ligne de la file, lue directement dans le fichier, en n'en
 * retenant que `local_id` (filtre ArduinoJson) : un petit document sur la
 * pile suffit, quel que soit le poids du selfie.
 */
static DeserializationError parseLocalId(File &f, const QueueLine &line, JsonDocument &doc)
{
    StaticJsonDocument<32> filter;
    filter["local_id"] = true;
    f.seek(line.start);
    BoundedFileReader reader{f, line.length};
    return deserializeJson(doc, reader, DeserializationOption::Filter(filter));
}

/**
 * Charge le premier paquet exploitable de la file dans `body`, déjà enveloppé
 * dans le corps attendu par l'API ({"packets":[...]}) : une seule copie du
 * paquet en RAM, allouée d'un coup à sa taille exacte (l'ancienne version en
 * tenait jusqu'à quatre au moment d'ouvrir la connexion TLS). Un paquet par
 * requête : la négociation TLS consomme déjà l'essentiel de la RAM libre.
 * true si un paquet a été chargé.
 */
static bool readQueueHead(String &body, String &localId)
{
    static const char PREFIX[] = "{\"packets\":[";

    MutexGuard guard(g_fsMutex);
    if (!g_queueFs->exists(QUEUE_FILE))
        return false;

    File f = g_queueFs->open(QUEUE_FILE, "r");
    if (!f)
        return false;

    StaticJsonDocument<192> doc;
    QueueLine line;
    unsigned skipped = 0;
    bool loaded = false;
    while (nextQueueLine(f, line))
    {
        if (parseLocalId(f, line, doc) != DeserializationError::Ok || !isValidPacket(doc))
        {
            skipped++;
            skipQueueLine(f, line);
            continue;
        }

        localId = doc["local_id"].as<const char *>();
        if (!body.reserve(sizeof(PREFIX) + line.length + 2))
        {
            g_log.printf("[queue] mémoire insuffisante pour charger un paquet de %u o, nouvel essai plus tard\n", (unsigned)line.length);
            break;
        }
        body = PREFIX;
        f.seek(line.start);
        char buf[256];
        size_t remaining = line.length;
        while (remaining > 0)
        {
            const size_t n = f.readBytes(buf, std::min(remaining, sizeof(buf)));
            if (n == 0)
                break;
            body.concat(buf, n);
            remaining -= n;
        }
        body += "]}";
        loaded = remaining == 0;
        break;
    }
    f.close();
    if (skipped > 0)
        g_log.printf("[queue] %u ligne(s) invalide(s) ignorée(s), purgées à la prochaine confirmation\n", skipped);
    return loaded;
}

// Fichier de travail de removeFromQueue() (voir aussi recoverQueueRewrite()).
static const char QUEUE_TMP_FILE[] = "/queue.tmp";

/**
 * Réécrit la file sans les local_id passés en paramètre (terminaux : ok ou
 * rejected), recopiée par blocs vers un fichier temporaire qui remplace
 * ensuite l'original — aucune ligne n'est chargée en RAM.
 */
static void removeFromQueue(const std::vector<String> &idsToRemove)
{
    if (idsToRemove.empty())
        return;
    MutexGuard guard(g_fsMutex);
    if (!g_queueFs->exists(QUEUE_FILE))
        return;

    File in = g_queueFs->open(QUEUE_FILE, "r");
    if (!in)
        return;
    File out = g_queueFs->open(QUEUE_TMP_FILE, "w", true);
    if (!out)
    {
        in.close();
        return;
    }

    StaticJsonDocument<192> doc;
    QueueLine line;
    uint8_t buf[256];
    unsigned purged = 0;
    bool writeOk = true;
    while (writeOk && nextQueueLine(in, line))
    {
        bool keep = true;
        const DeserializationError err = parseLocalId(in, line, doc);
        if (err == DeserializationError::NoMemory)
        {
            // local_id anormalement long pour le petit document : pas
            // forcément invalide, on garde la ligne telle quelle.
        }
        else if (err || !isValidPacket(doc))
        {
            // Ligne tronquée (coupure pendant l'écriture) ou paquet vide
            // (voir isValidPacket) : jamais exploitable, on la purge.
            purged++;
            keep = false;
        }
        else
        {
            const char *id = doc["local_id"] | "";
            for (const auto &rid : idsToRemove)
            {
                if (rid == id)
                {
                    keep = false;
                    break;
                }
            }
        }

        if (keep)
        {
            in.seek(line.start);
            size_t remaining = line.length;
            while (remaining > 0 && writeOk)
            {
                const int n = in.read(buf, std::min(remaining, sizeof(buf)));
                if (n <= 0)
                    break;
                writeOk = out.write(buf, n) == static_cast<size_t>(n);
                remaining -= n;
            }
            writeOk = writeOk && remaining == 0 && out.write('\n') == 1;
        }
        skipQueueLine(in, line);
    }
    in.close();
    out.close();

    if (!writeOk)
    {
        // Stockage plein : on garde la file d'origine intacte (les paquets
        // confirmés seront renvoyés puis rejetés/dédoublonnés par l'API).
        g_queueFs->remove(QUEUE_TMP_FILE);
        g_log.println("[queue] réécriture de la file impossible (stockage plein ?), file conservée");
        return;
    }

    g_queueFs->remove(QUEUE_FILE);
    g_queueFs->rename(QUEUE_TMP_FILE, QUEUE_FILE);
    if (purged > 0)
        g_log.printf("[queue] %u ligne(s) invalide(s) purgée(s) de la file\n", purged);
}

/**
 * Au démarrage : répare une réécriture de file interrompue par une coupure
 * de courant. Fichier temporaire seul (coupure entre la suppression de
 * l'original et le renommage) : c'est la file, on le renomme. Les deux
 * présents (coupure pendant l'écriture) : le temporaire est incomplet, on le
 * jette et on garde l'original.
 */
static void recoverQueueRewrite()
{
    MutexGuard guard(g_fsMutex);
    if (!g_queueFs->exists(QUEUE_TMP_FILE))
        return;
    if (g_queueFs->exists(QUEUE_FILE))
    {
        g_queueFs->remove(QUEUE_TMP_FILE);
    }
    else
    {
        g_queueFs->rename(QUEUE_TMP_FILE, QUEUE_FILE);
        g_log.println("[queue] file restaurée après une réécriture interrompue");
    }
}

static void setupStorage()
{
    if (!LittleFS.begin(true))
        g_log.println("[fs] échec montage LittleFS");

    g_queueFs = &LittleFS;
    pinMode(SD_CS_GPIO, OUTPUT);
    digitalWrite(SD_CS_GPIO, HIGH);
    SPI.begin(SD_SCK_GPIO, SD_MISO_GPIO, SD_MOSI_GPIO, SD_CS_GPIO);
    if (!mountSd())
    {
        g_log.printf("[sd] échec initialisation SPI (CS=%u, SCK=%u, MISO=%u, MOSI=%u) ; vérifiez câblage, 3.3 V et FAT32\n",
                      SD_CS_GPIO, SD_SCK_GPIO, SD_MISO_GPIO, SD_MOSI_GPIO);
        g_log.println("[sd] file LittleFS active");
        return;
    }

    // Une ancienne file LittleFS peut contenir des scans créés avant l'ajout
    // du lecteur. On la transfère seulement si la carte est encore vierge.
    if (!SD.exists(QUEUE_FILE) && LittleFS.exists(QUEUE_FILE))
    {
        File source = LittleFS.open(QUEUE_FILE, "r");
        File destination = SD.open(QUEUE_FILE, "w");
        if (source && destination)
        {
            while (source.available())
                destination.write(source.read());
            destination.close();
            source.close();
            LittleFS.remove(QUEUE_FILE);
            g_log.println("[sd] ancienne file LittleFS transférée");
        }
        else
        {
            if (source)
                source.close();
            if (destination)
                destination.close();
            g_log.println("[sd] échec transfert de la file LittleFS");
        }
    }

    g_queueFs = &SD;
    g_sd_ready = true;
    g_sd_seen = true;
    g_log.printf("[sd] carte détectée, file SD active (%llu Mo libres)\n",
                  (unsigned long long)((SD.totalBytes() - SD.usedBytes()) / (1024 * 1024)));
}

/** File LittleFS vide ou absente. g_fsMutex doit être tenu par l'appelant. */
static bool internalQueueEmpty()
{
    if (!LittleFS.exists(QUEUE_FILE))
        return true;
    File f = LittleFS.open(QUEUE_FILE, "r");
    const bool empty = !f || f.size() == 0;
    if (f)
        f.close();
    return empty;
}

/**
 * Appelée à chaque tour de syncTask. Carte active : vérifie qu'elle répond,
 * tente un remontage sinon, et bascule sur LittleFS s'il échoue. Carte
 * perdue : retente le montage toutes les SD_RETRY_INTERVAL_MS, une fois la
 * file LittleFS vidée — une seule file active à la fois.
 */
static void superviseStorage()
{
    if (!g_sd_seen)
        return;

    if (g_sd_ready)
    {
        MutexGuard guard(g_fsMutex);
        if (!g_sd_ready || sdResponds())
            return;
        g_log.println("[sd] la carte ne répond plus, remontage...");
        SD.end();
        if (mountSd() && sdResponds())
        {
            g_log.println("[sd] carte remontée");
            return;
        }
        markSdLost();
        return;
    }

    if (millis() - g_sdLastRetryMs < SD_RETRY_INTERVAL_MS)
        return;
    g_sdLastRetryMs = millis();
    {
        MutexGuard guard(g_fsMutex);
        if (!internalQueueEmpty())
            return;
    }
    // Hors mutex : personne n'utilise la carte tant que la file est sur
    // LittleFS, et un montage qui échoue peut prendre plusieurs secondes.
    if (!mountSd() || !sdResponds())
    {
        SD.end();
        return;
    }
    {
        MutexGuard guard(g_fsMutex);
        if (!internalQueueEmpty())
        {
            SD.end();
            return;
        }
        g_queueFs = &SD;
        g_sd_ready = true;
    }
    g_log.println("[sd] carte de retour, file SD active");
    recoverQueueRewrite();
}

// ---------------------------------------------------------------------------
// Moteur de pull périodique vers l'API
// ---------------------------------------------------------------------------
// Point d'accès de configuration : l'app mobile (espace admin) lit et écrit
// l'identité par WiFi, sans ouvrir le boîtier ni brancher d'ordinateur.
//
// Ce que cette API ne fait PAS : authentifier son appelant. La borne est hors
// ligne sur son propre réseau, elle ne peut vérifier aucun compte. Le partage
// des droits — l'école ne change que le WiFi, l'éditeur peut tout changer —
// vit dans l'application. Ici, la seule barrière est la fenêtre d'ouverture du
// point d'accès (voir AP_WINDOW_MS dans config.h), qui ramène l'autorisation à
// une présence physique au moment de la mise sous tension.
//
// Le garde-fou `confirme_sensible` ci-dessous ne protège donc pas contre un
// acteur malveillant : il protège contre un client fautif, qui enverrait un
// tenant ou un token sans que personne ne l'ait demandé.
// ---------------------------------------------------------------------------

static void handleNotFound(); // défini plus bas, avec le serveur HTTP legacy

static bool g_apActif = false;
static uint32_t g_apOuvertDepuisMs = 0;

/** État de la borne, pour l'écran de configuration de l'app. */
static void handleConfigGet()
{
    StaticJsonDocument<512> doc;
    doc["firmware"] = FIRMWARE_VERSION;
    doc["provisionne"] = g_provisioned;
    doc["tenant"] = g_identity.tenant;
    // Jamais le token en clair : il sort une fois du backoffice, il ne doit
    // pas pouvoir être relu depuis un réseau WiFi ouvert à portée.
    doc["token_masque"] = maskedToken(g_identity.token);
    for (size_t i = 0; i < WIFI_NETWORK_COUNT; ++i)
    {
        String key = "ssid";
        if (i > 0)
            key += String(i + 1);
        doc[key] = g_identity.ssids[i];
    }
    doc["label"] = bleDeviceName();
    doc["adresse_ble"] = g_ble_address;
    doc["variante"] = FIRMWARE_VARIANT;
#if defined(BORNE_TCALL)
    doc["reseau"] = "gprs";
    doc["apn"] = g_identity.apn;
#endif
    // La file en attente commande la procédure de changement d'établissement :
    // la vider d'abord, sinon ses pointages seront refusés puis purgés par la
    // nouvelle base. L'app doit pouvoir le dire avant de laisser faire.
    doc["file_en_attente"] = (uint32_t)queueLength();
    doc["stockage"] = g_sd_ready ? "carte SD" : "memoire interne";

    String corps;
    serializeJson(doc, corps);
    server.send(200, "application/json", corps);
}

/**
 * Écrit les champs fournis en NVS, puis redémarre.
 *
 * Seuls les champs présents et non vides sont écrits : un `set` écrase, et un
 * mot de passe WiFi vide envoyé par distraction couperait la borne du réseau.
 */
static void handleConfigPost()
{
    if (!server.hasArg("plain"))
    {
        server.send(400, "application/json", "{\"erreur\":\"corps JSON manquant\"}");
        return;
    }

    StaticJsonDocument<1536> recu;
    if (deserializeJson(recu, server.arg("plain")) != DeserializationError::Ok)
    {
        server.send(400, "application/json", "{\"erreur\":\"JSON illisible\"}");
        return;
    }

    const String tenant = recu["tenant"] | "";
    const String token = recu["token"] | "";
    const String label = recu["label"] | "";
    const bool confirme = recu["confirme_sensible"] | false;
#if defined(BORNE_TCALL)
    // Champs GPRS : écrits tels quels s'ils sont présents (apn_user, apn_pass
    // et sim_pin peuvent légitimement être vides : on les efface alors).
    const bool hasApn = recu.containsKey("apn");
    const String apn = recu["apn"] | "";
    if (hasApn && apn.isEmpty())
    {
        server.send(422, "application/json", "{\"erreur\":\"l'APN ne peut pas etre vide\"}");
        return;
    }
#endif
    String ssids[WIFI_NETWORK_COUNT];
    String wifiPasswords[WIFI_NETWORK_COUNT];
    bool wifiProvided[WIFI_NETWORK_COUNT] = {};

    // Changer d'établissement ou de token exige une confirmation explicite du
    // client. Les deux ne se corrigent pas tout seuls : un tenant erroné écrit
    // les pointages dans la base d'un autre lycée, un token erroné rend la
    // borne muette jusqu'à une visite sur site.
    if ((!tenant.isEmpty() || !token.isEmpty()) && !confirme)
    {
        server.send(409, "application/json",
                    "{\"erreur\":\"tenant et token exigent confirme_sensible\"}");
        return;
    }

    // Chaque réseau se change par paire : garder une moitié de l'ancienne
    // configuration laisserait la borne incapable de s'y connecter.
    for (size_t i = 0; i < WIFI_NETWORK_COUNT; ++i)
    {
        String ssidKey = "ssid";
        String wifiKey = "wifi";
        if (i > 0)
        {
            ssidKey += String(i + 1);
            wifiKey += String(i + 1);
        }
        const bool hasSsid = recu.containsKey(ssidKey);
        const bool hasWifi = recu.containsKey(wifiKey);
        if (hasSsid != hasWifi)
        {
            server.send(422, "application/json",
                        "{\"erreur\":\"chaque reseau WiFi exige son ssid et son mot de passe\"}");
            return;
        }

        if (hasSsid)
        {
            ssids[i] = recu[ssidKey] | "";
            wifiPasswords[i] = recu[wifiKey] | "";
            if (ssids[i].isEmpty() || wifiPasswords[i].isEmpty())
            {
                server.send(422, "application/json",
                            "{\"erreur\":\"le ssid et le mot de passe WiFi ne peuvent pas etre vides\"}");
                return;
            }
            wifiProvided[i] = true;
        }
    }

    StaticJsonDocument<256> applique;
    JsonArray champs = applique.createNestedArray("champs");

    for (size_t i = 0; i < WIFI_NETWORK_COUNT; ++i)
    {
        if (!wifiProvided[i])
            continue;

        if (!identityWriteField(NVS_WIFI_SSID_KEYS[i], ssids[i]) ||
            !identityWriteField(NVS_WIFI_PASSWORD_KEYS[i], wifiPasswords[i]))
        {
            server.send(500, "application/json",
                        "{\"erreur\":\"echec d'ecriture du reseau WiFi en memoire\"}");
            return;
        }
        champs.add(i == 0 ? "wifi" : String("wifi") + String(i + 1));
    }
    if (!tenant.isEmpty())
    {
        identityWriteField(NVS_KEY_TENANT, tenant);
        champs.add("tenant");
    }
    if (!token.isEmpty())
    {
        identityWriteField(NVS_KEY_TOKEN, token);
        champs.add("token");
    }
    if (!label.isEmpty())
    {
        identityWriteField(NVS_KEY_LABEL, label);
        champs.add("label");
    }
#if defined(BORNE_TCALL)
    if (hasApn)
    {
        identityWriteField(NVS_KEY_APN, apn);
        champs.add("apn");
    }
    struct
    {
        const char *json;
        const char *nvs;
    } const optionnels[] = {{"apn_user", NVS_KEY_APN_USER}, {"apn_pass", NVS_KEY_APN_PASS}, {"sim_pin", NVS_KEY_SIM_PIN}};
    for (const auto &champ : optionnels)
    {
        if (!recu.containsKey(champ.json))
            continue;
        identityWriteField(champ.nvs, recu[champ.json] | "");
        champs.add(champ.json);
    }
#endif

    if (champs.size() == 0)
    {
        server.send(422, "application/json", "{\"erreur\":\"aucun champ a ecrire\"}");
        return;
    }

    applique["redemarrage"] = true;
    String corps;
    serializeJson(applique, corps);
    server.send(200, "application/json", corps);

    g_log.printf("[config] %u champ(s) ecrit(s) par le point d'acces, redemarrage\n",
                 (unsigned)champs.size());

    // Laisse la réponse partir avant de couper : sans ce délai l'app voit une
    // connexion fermée et croit l'écriture perdue, alors qu'elle a eu lieu.
    server.client().flush();
    delay(400);
    ESP.restart();
}

/** Page minimale, pour un diagnostic au navigateur depuis le téléphone. */
static void handleConfigRacine()
{
    server.send(200, "text/plain",
                String("Borne Auditron\nfirmware ") + FIRMWARE_VERSION +
                    "\netablissement " + (g_identity.tenant.isEmpty() ? "(non configure)" : g_identity.tenant) +
                    "\nAPI : GET et POST /config\n");
}

static void startConfigAp()
{
    if (g_apActif)
        return;

    /*
      En service, le point d'accès cohabite avec la liaison au modem
      (WIFI_AP_STA) : la borne continue d'envoyer ses pointages pendant qu'un
      administrateur la reconfigure. En état d'usine il n'y a pas de réseau
      connu, donc point d'accès seul.
    */
#if defined(BORNE_TCALL)
    // Pas de liaison WiFi au modem sur cette carte : point d'accès seul.
    WiFi.mode(WIFI_AP);
#else
    WiFi.mode(g_provisioned ? WIFI_AP_STA : WIFI_AP);
#endif

    if (!WiFi.softAP(AP_SSID, AP_PASSWORD))
    {
        g_log.println("[config] echec d'ouverture du point d'acces");
        return;
    }

    server.on("/", HTTP_GET, handleConfigRacine);
    server.on("/config", HTTP_GET, handleConfigGet);
    server.on("/config", HTTP_POST, handleConfigPost);
    server.onNotFound(handleNotFound);
    server.begin();

    g_apActif = true;
    g_apOuvertDepuisMs = millis();

    g_log.printf("[config] point d'acces « %s » ouvert sur %s%s\n", AP_SSID,
                 WiFi.softAPIP().toString().c_str(),
                 g_provisioned ? "" : " (sans limite : borne non provisionnee)");
}

static void stopConfigAp()
{
    if (!g_apActif)
        return;

    server.stop();
    WiFi.softAPdisconnect(true);
#if defined(BORNE_TCALL)
    // Radio WiFi éteinte : plus de pics de courant concurrents du SIM800L,
    // et la radio entière laissée au BLE.
    WiFi.mode(WIFI_OFF);
#else
    WiFi.mode(WIFI_STA);
#endif

    g_apActif = false;
    g_log.println("[config] point d'acces referme");
}

/**
 * Appelée depuis loop(). Sert les requêtes tant que le point d'accès est
 * ouvert, et le referme à la fin de la fenêtre — sauf en état d'usine, où il
 * reste ouvert : la borne n'est pas en service, et c'est le moment où on en a
 * besoin.
 */
static void superviseConfigAp()
{
    if (!g_apActif)
        return;

    server.handleClient();

    if (g_provisioned && millis() - g_apOuvertDepuisMs >= AP_WINDOW_MS)
        stopConfigAp();
}

// ---------------------------------------------------------------------------

/**
 * Client TLS statique et réutilisé d'un cycle à l'autre (évite l'overhead de
 * reconstruire l'objet WiFiClientSecure à chaque appel ; les buffers mbedTLS
 * eux-mêmes sont (dé)alloués par connect()/stop(), pas par le cycle de vie de
 * cet objet — setBufferSizes() n'existe pas sur cette version du core
 * arduino-esp32 (basée esp-idf 5, buffers fixes). Partagé par tous les appels
 * à l'API, enchaînés depuis syncTask (voir ApiSession) : jamais deux
 * connexions TLS simultanées sur cet ESP32 sans PSRAM.
 */
#if defined(BORNE_TCALL)
// ---------------------------------------------------------------------------
// Modem SIM800L de la T-Call. Utilisé uniquement depuis syncTask (jamais
// depuis loop()) : TinyGSM n'est pas réentrant, un seul fil de commandes AT.
// ---------------------------------------------------------------------------
static HardwareSerial &g_modemSerial = Serial1;
static TinyGsm g_modem(g_modemSerial);
// Socket 0 : API (sous SSLClient). Socket 1 : sondes du diagnostic.
static TinyGsmClient g_gsmApiSocket(g_modem, 0);
static bool g_modemReady = false;
static bool g_netUp = false;
#endif

#if defined(BORNE_TCALL)
using ApiSecureClient = SSLClient;
#else
using ApiSecureClient = WiFiClientSecure;
#endif

static ApiSecureClient &apiClient()
{
#if defined(BORNE_TCALL)
    static SSLClient secureClient(&g_gsmApiSocket);
#else
    static WiFiClientSecure secureClient;
#endif
    static bool secureClientReady = false;
    if (!secureClientReady)
    {
        secureClient.setInsecure(); // pas de CA pinnée, cf. comportement HTTPClient par défaut jusqu'ici
        // Par défaut, une poignée de main TLS qui n'aboutit pas (liaison
        // radio médiocre, serveur qui ne répond plus en cours de route)
        // bloque la tâche de synchro 120 s avant d'échouer en "-1".
        secureClient.setHandshakeTimeout(HTTPS_HANDSHAKE_TIMEOUT_S);
        secureClientReady = true;
    }
    return secureClient;
}

// ---------------------------------------------------------------------------
// Réserve mémoire TLS. mbedTLS (tel que compilé dans le core Arduino : pas de
// tampons dynamiques) alloue à chaque connexion deux blocs de ~16,7 Ko d'un
// seul tenant, plus quelques Ko pour la poignée de main. Sur ce module sans
// PSRAM, BLE + WiFi (jusqu'à 32 tampons RX dynamiques de 1,6 Ko quand la
// liaison est mauvaise) morcellent le tas : passé quelques minutes, ces blocs
// n'étaient plus allouables ("SSL - Memory allocation failed" en boucle).
// On les réserve donc au démarrage, tas encore propre, et on ne les prête
// qu'au TLS, le temps d'une requête (TlsSessionScope).
// ---------------------------------------------------------------------------

static void *g_tlsReserve[sizeof(TLS_RESERVE_BLOCK_SIZES) / sizeof(TLS_RESERVE_BLOCK_SIZES[0])] = {};
static uint8_t g_tlsMemoryFailures = 0;

// Échecs de connexion consécutifs vers l'API (voir noteTlsResult()) : tant
// qu'ils durent, synchro, journaux et OTA partagent une même attente, doublée
// à chaque échec jusqu'à API_RETRY_MAX_INTERVAL_MS. Sans elle, une API
// injoignable coûtait un délai de connexion complet à chacun des trois, en
// boucle — publicité BLE suspendue pendant ce temps (g_pauseBleDuringTls),
// donc borne invisible des téléphones l'essentiel du temps. Lus et écrits
// depuis syncTask uniquement.
static uint8_t g_apiConnectFailures = 0;
static uint32_t g_apiLastFailureMs = 0;

static uint32_t apiBackoffMs()
{
    if (g_apiConnectFailures == 0)
        return 0;
    const uint32_t doublings = std::min<uint32_t>(g_apiConnectFailures - 1, 8);
    return std::min<uint32_t>(SYNC_RETRY_INTERVAL_MS << doublings, API_RETRY_MAX_INTERVAL_MS);
}

static bool apiInBackoff()
{
    return g_apiConnectFailures > 0 && millis() - g_apiLastFailureMs < apiBackoffMs();
}

static void logMemory(const char *context)
{
    g_log.printf("[mem] %s : libre=%u o, plus grand bloc=%u o, minimum atteint=%u o\n",
                 context, (unsigned)ESP.getFreeHeap(), (unsigned)ESP.getMaxAllocHeap(), (unsigned)ESP.getMinFreeHeap());
}

static void reserveTlsMemory()
{
#if defined(BORNE_TCALL)
    // ESP32-WROVER (PSRAM 8 Mo) : les tampons mbedTLS sont pris en PSRAM, le
    // morcellement du tas interne ne les menace pas. Réserve inutile.
    if (psramFound())
        return;
#endif
    for (size_t i = 0; i < sizeof(g_tlsReserve) / sizeof(g_tlsReserve[0]); i++)
    {
        if (!g_tlsReserve[i])
            g_tlsReserve[i] = malloc(TLS_RESERVE_BLOCK_SIZES[i]);
    }
}

static void releaseTlsMemory()
{
    for (auto &block : g_tlsReserve)
    {
        free(block);
        block = nullptr;
    }
}

// Remèdes activés par diagnoseConnectivity() quand la poignée de main TLS
// n'aboutit pas alors que le réseau fonctionne (voir cette fonction).
static bool g_pauseBleDuringTls = false;
static bool otaSafeToRun();

// Suspensions volontaires de la publicité BLE en cours (connexion TLS, sonde
// réseau, téléchargement OTA — toutes depuis syncTask, parfois imbriquées).
// Lu par superviseBle() dans loop() : elle relance une publicité arrêtée
// toute seule, pas une publicité suspendue exprès.
static volatile uint8_t g_bleAdvertisingPauses = 0;

static void pauseBleAdvertising()
{
    g_bleAdvertisingPauses++;
    NimBLEDevice::getAdvertising()->stop();
}

static void resumeBleAdvertising()
{
    if (g_bleAdvertisingPauses > 0)
        g_bleAdvertisingPauses--;
    if (g_bleAdvertisingPauses == 0)
        NimBLEDevice::getAdvertising()->start();
}

/**
 * Encadre une connexion TLS. À déclarer AVANT le HTTPClient de la fonction :
 * détruit après lui, il ne reprend la réserve mémoire qu'une fois la
 * connexion fermée et ses tampons rendus.
 *  - prête la réserve mémoire au TLS ;
 *  - si g_pauseBleDuringTls : suspend la publicité BLE le temps de la
 *    connexion (WiFi et BLE partagent la même radio), sauf si un téléphone
 *    est en train de pointer.
 */
struct TlsSessionScope
{
    bool advertisingPaused = false;

    TlsSessionScope()
    {
        releaseTlsMemory();
        if (g_pauseBleDuringTls && otaSafeToRun())
        {
            pauseBleAdvertising();
            advertisingPaused = true;
        }
    }

    ~TlsSessionScope()
    {
        if (advertisingPaused)
            resumeBleAdvertising();
        reserveTlsMemory();
    }
};

/**
 * À appeler après chaque requête HTTPS. En cas d'échec de connexion, imprime
 * de quoi distinguer les causes : durée (≈ HTTPS_CONNECT_TIMEOUT_MS : serveur
 * injoignable ; ≈ HTTPS_HANDSHAKE_TIMEOUT_S : poignée de main TLS qui
 * n'aboutit pas ; quasi immédiat : DNS), force du signal WiFi et code
 * d'erreur mbedTLS. Compte aussi les échecs dus à la mémoire (voir le
 * redémarrage de secours dans syncTask).
 * `out` : g_log, ou Serial pour l'envoi des journaux lui-même (sinon chaque
 * échec d'envoi ajouterait une ligne à envoyer).
 */
static void noteTlsResult(int httpStatus, uint32_t startedAtMs, Print &out)
{
    if (httpStatus > 0)
    {
        g_tlsMemoryFailures = 0;
        g_apiConnectFailures = 0;
        return;
    }
    if (g_apiConnectFailures < 255)
        g_apiConnectFailures++;
    g_apiLastFailureMs = millis();
    char unused[8];
    const int tlsError = apiClient().lastError(unused, sizeof(unused));
#if defined(BORNE_TCALL)
    out.printf("[net] connexion à l'API impossible après %u ms (signal GSM %d/31, code TLS %d)\n",
               (unsigned)(millis() - startedAtMs), (int)g_modem.getSignalQuality(), tlsError);
#else
    out.printf("[net] connexion à l'API impossible après %u ms (WiFi %d dBm, code TLS %d)\n",
               (unsigned)(millis() - startedAtMs), (int)WiFi.RSSI(), tlsError);
#endif
    if (tlsError == MBEDTLS_ERR_SSL_ALLOC_FAILED)
    {
        if (g_tlsMemoryFailures < 255)
            g_tlsMemoryFailures++;
        logMemory("connexion TLS impossible faute de mémoire");
    }
}

/**
 * Session vers l'API : une seule connexion TLS, gardée ouverte (keep-alive)
 * d'une requête à la suivante tant que l'objet vit, fermée avec lui. Une
 * connexion par requête multipliait les connexions quand la file se vidait
 * après une coupure (une par paquet, plus une par envoi de journaux) — de
 * quoi faire bloquer l'IP du modem par l'hébergeur. La session reste courte
 * (voir API_BURST_MAX_*) : ouverte, elle immobilise les tampons mbedTLS et,
 * si g_pauseBleDuringTls, la publicité BLE.
 */
struct ApiSession
{
    TlsSessionScope tls; // en premier : détruit après http (voir TlsSessionScope)
    ApiHttpClient http;
    unsigned requests = 0;
};

/** POST JSON vers l'API sur la connexion de la session (ouverte au besoin).
 * La réponse est toujours lue en entier : un reste non lu serait pris pour
 * le début de la réponse suivante. Renvoie le code HTTP, ou l'erreur
 * HTTPClient (< 0). */
static int apiPost(ApiSession &session, const char *path, const String &body, uint16_t timeoutMs, bool acceptJson, String &response)
{
    ApiHttpClient &http = session.http;
    http.begin(apiClient(), String(API_BASE_URL) + path);
    http.setConnectTimeout(HTTPS_CONNECT_TIMEOUT_MS);
    http.setReuse(true);
    http.addHeader("Content-Type", "application/json");
    if (acceptJson)
        http.addHeader("Accept", "application/json");
    http.addHeader("Authorization", String("Bearer ") + g_identity.token);
    http.addHeader(TENANT_HEADER, g_identity.tenant);
    http.setTimeout(timeoutMs);
    // Pointeur + taille : POST(String) prend son argument par valeur et
    // dupliquerait le paquet (10 Ko avec selfie) pendant la connexion.
    const int status = http.POST(reinterpret_cast<uint8_t *>(const_cast<char *>(body.c_str())), body.length());
    response = http.getString();
    http.end();
    session.requests++;
    return status;
}

static bool flushRemoteLogs(ApiSession *openSession = nullptr);

/** Accès internet disponible : WiFi associé, ou contexte GPRS actif (état
 * tenu à jour par syncTask, voir superviseGsm()). */
static bool netConnected()
{
#if defined(BORNE_TCALL)
    return g_netUp;
#else
    return WiFi.status() == WL_CONNECTED;
#endif
}

static bool sendRelayHeartbeat()
{
    if (!netConnected())
        return false;

    ApiSession session;
    String response;
    StaticJsonDocument<64> payload;
    payload["bssid"] = g_ble_address;
    String body;
    serializeJson(payload, body);
    const uint32_t startedAt = millis();
#if defined(BORNE_TCALL)
    const int status = apiPost(session, API_RELAY_HEARTBEAT_PATH, body, 20000, true, response);
#else
    const int status = apiPost(session, API_RELAY_HEARTBEAT_PATH, body, 10000, true, response);
#endif
    noteTlsResult(status, startedAt, Serial);
    if (status != 200)
        Serial.printf("[heartbeat] échec HTTP %d\n", status);
#if defined(BORNE_TCALL)
    // Connexion déjà payée (poignée de main TLS en GPRS) : les journaux en
    // attente partent dessus plutôt que d'en ouvrir une autre.
    if (status > 0)
        flushRemoteLogs(&session);
#endif
    return status == 200;
}

/**
 * Envoie le paquet `body` (voir readQueueHead) et retire de la file ce que
 * l'API confirme. true : paquet confirmé/rejeté, ou connexion réutilisée
 * perdue (`status` < 0, le paquet reste en file sans que ce soit un échec de
 * l'API) ; false : échec (réseau, API, mémoire).
 */
static bool sendQueuedPacket(ApiSession &session, String &body, int &status)
{
    const bool reusedConnection = session.requests > 0;
    String respBody;
    const uint32_t startedAt = millis();
    status = apiPost(session, API_RELAY_SYNC_PATH, body, 20000, false, respBody);
    body = String(); // paquet libéré avant d'analyser la réponse

    if (status < 0 && reusedConnection)
    {
        // Le serveur a fermé la connexion gardée ouverte : l'API n'est pas
        // en cause, le prochain cycle en ouvrira une neuve.
        Serial.printf("[sync] connexion réutilisée perdue (%d), reprise au prochain cycle\n", status);
        return true;
    }
    noteTlsResult(status, startedAt, g_log);

    if (status != 200)
    {
        // Rien n'est retiré de la file : nouvelle tentative plus tard.
        g_log.printf("[sync] échec HTTP %d: %s, nouvel essai dans %u s\n", status, respBody.c_str(), (unsigned)(std::max(SYNC_RETRY_INTERVAL_MS, apiBackoffMs()) / 1000));
        return false;
    }

    StaticJsonDocument<1024> resp;
    if (deserializeJson(resp, respBody) != DeserializationError::Ok)
    {
        g_log.println("[sync] réponse API illisible, on retentera plus tard");
        return false;
    }

    std::vector<String> toRemove;
    for (JsonObject result : resp["results"].as<JsonArray>())
    {
        const char *status_ = result["status"] | "";
        const char *resultId = result["local_id"] | "";
        // "ok" (accepté) et "rejected" (invalide, inutile de réessayer) sont
        // terminaux : on purge. "retry" reste en file pour le prochain cycle.
        if (strcmp(status_, "ok") == 0 || strcmp(status_, "rejected") == 0)
        {
            toRemove.push_back(String(resultId));
        }
    }

    removeFromQueue(toRemove);
    g_log.printf("[sync] 1 paquet(s) envoyés, %u confirmé(s)/rejeté(s)\n", (unsigned)toRemove.size());
    return !toRemove.empty();
}

/**
 * Vide la file vers l'API sur une seule connexion : un paquet par requête,
 * enchaînés sans pause jusqu'à API_BURST_MAX_PACKETS / API_BURST_MAX_MS, ou
 * dès qu'un téléphone se présente en BLE. Les journaux en attente partent
 * ensuite sur la même connexion. File vide : aucune connexion.
 * true : rien à envoyer, ou paquets confirmés/rejetés par l'API ; false :
 * échec (réseau, API, mémoire) — l'appelant espace alors la tentative suivante.
 */
static bool syncWithApi()
{
    if (!netConnected())
        return true;

    String body;
    String localId;
    if (!readQueueHead(body, localId))
        return true;

    ApiSession session;
    const uint32_t burstStartedAt = millis();
    bool ok;
    int status;
    for (;;)
    {
        ok = sendQueuedPacket(session, body, status);
        if (!ok || status < 0)
            break;
        if (session.requests >= API_BURST_MAX_PACKETS || millis() - burstStartedAt >= API_BURST_MAX_MS || !otaSafeToRun())
            break;
        if (!readQueueHead(body, localId))
            break;
    }
    // L'API a répondu (même par une erreur) : la connexion est utilisable.
    if (status > 0)
        flushRemoteLogs(&session);
    return ok;
}

/**
 * Pousse vers l'API les lignes du moniteur série en attente (voir
 * RemoteLogger). Les échecs ne sont imprimés que sur Serial : les passer par
 * g_log alimenterait le tampon avec ses propres erreurs d'envoi.
 * false en cas d'échec réseau : l'appelant espace la tentative suivante.
 * `openSession` : connexion déjà ouverte par syncWithApi(), réutilisée ;
 * sinon une session est ouverte pour cet envoi seul.
 */
static bool flushRemoteLogs(ApiSession *openSession)
{
    if (!REMOTE_LOG_ENABLED || !netConnected())
        return true;

    std::vector<LogLine> batch;
    g_log.snapshot(batch, LOG_BATCH_MAX_LINES);
    if (batch.empty())
        return true;

    // Capacité calculée sur le contenu réel plutôt que sur le pire cas
    // (LOG_BATCH_MAX_LINES x LOG_LINE_MAX_LEN) : le tas est déjà sollicité
    // par la poignée de main TLS qui suit.
    size_t capacity = JSON_OBJECT_SIZE(2) + JSON_ARRAY_SIZE(batch.size()) + batch.size() * JSON_OBJECT_SIZE(2) + 64;
    for (const auto &line : batch)
        capacity += line.message.length() + 1;

    DynamicJsonDocument doc(capacity);
    // Tas trop sollicité (connexion TLS déjà ouverte) : le lot attendra,
    // plutôt que d'envoyer un document vide que l'API refuserait.
    if (doc.capacity() == 0)
        return false;
    doc["uptime_ms"] = (uint32_t)millis();
    JsonArray lines = doc.createNestedArray("lines");
    for (const auto &line : batch)
    {
        JsonObject o = lines.createNestedObject();
        o["uptime_ms"] = line.uptime_ms;
        o["message"] = line.message;
    }
    const uint32_t lastSeq = batch.back().seq;
    batch.clear();

    String body;
    serializeJson(doc, body);
    doc.clear();

    int status;
    String unusedResponse;
    const uint32_t startedAt = millis();
    const bool reusedConnection = openSession && openSession->requests > 0;
    if (openSession)
    {
        status = apiPost(*openSession, API_RELAY_LOGS_PATH, body, 10000, true, unusedResponse);
    }
    else
    {
        ApiSession session;
        status = apiPost(session, API_RELAY_LOGS_PATH, body, 10000, true, unusedResponse);
    }
    if (status < 0 && reusedConnection)
    {
        // Voir sendQueuedPacket() : connexion fermée par le serveur, pas un échec de l'API.
        Serial.printf("[log] connexion réutilisée perdue (%d), nouvelle tentative plus tard\n", status);
        return false;
    }
    noteTlsResult(status, startedAt, Serial);

    if (status >= 200 && status < 300)
    {
        g_log.ack(lastSeq);
        return true;
    }
    if (status >= 400 && status < 500 && status != 429)
    {
        // Lot refusé tel quel (validation, token révoqué...) : il ne passera
        // jamais, on le jette plutôt que de bloquer les lignes suivantes.
        Serial.printf("[log] lot refusé par l'API (HTTP %d), ignoré\n", status);
        g_log.ack(lastSeq);
        return true;
    }
    Serial.printf("[log] échec envoi (HTTP %d), nouvelle tentative plus tard\n", status);
    return false;
}

// ---------------------------------------------------------------------------
// Mises à jour OTA — même principe que campuspass_hardware (OtaManager) :
// manifest -> téléchargement en flux -> SHA256 vérifié avant d'activer le
// nouveau slot -> redémarrage. Différences : manifest et binaire servis par
// l'API authentifiée, et vérification périodique faute de canal push (MQTT).
//
// Le binaire ne porte plus l'identité de la borne (elle est en NVS, voir
// identitySetup()) : la même image peut donc être servie à toute la flotte.
// Côté API, `firmwares` reste rattachée à un device — c'est désormais un
// mécanisme de déploiement progressif, plus une contrainte technique.
// ---------------------------------------------------------------------------

static bool g_otaAppValidated = false;

/** Valide le slot courant (annule le rollback automatique du bootloader,
 * s'il est activé) dès que ce firmware a prouvé qu'il joint l'API : un
 * firmware OTA incapable de se connecter ne serait jamais validé. */
static void markOtaAppValidOnce()
{
    if (g_otaAppValidated)
        return;
    g_otaAppValidated = true;
    if (esp_ota_mark_app_valid_cancel_rollback() == ESP_OK)
        g_log.println("[ota] slot courant validé");
}

static bool sha256Matches(const uint8_t digest[32], const String &expectedHex)
{
    if (expectedHex.length() != 64)
        return false;
    char computed[65];
    for (int i = 0; i < 32; i++)
        sprintf(computed + i * 2, "%02x", digest[i]);
    computed[64] = '\0';
    return expectedHex.equalsIgnoreCase(String(computed));
}

/** true + manifest rempli si une version active existe ; false sinon (204,
 * erreur réseau, réponse invalide). */
static bool fetchOtaManifest(OtaManifest &out)
{
    const uint32_t startedAt = millis();
    TlsSessionScope tlsSession;
    ApiHttpClient http;
    http.setConnectTimeout(OTA_CONNECT_TIMEOUT_MS);
    http.setTimeout(10000);
    http.begin(apiClient(), String(API_BASE_URL) + API_RELAY_FIRMWARE_MANIFEST_PATH);
    http.setReuse(false); // voir syncWithApi() : libère les tampons TLS entre deux requêtes
    http.addHeader("Accept", "application/json");
    http.addHeader("Authorization", String("Bearer ") + g_identity.token);
    http.addHeader(TENANT_HEADER, g_identity.tenant);
    http.addHeader("X-Firmware-Version", FIRMWARE_VERSION);

    const int code = http.GET();
    noteTlsResult(code, startedAt, g_log);
    if (code == 200 || code == 204)
        markOtaAppValidOnce();
    if (code != 200)
    {
        if (code != 204)
            g_log.printf("[ota] manifest HTTP %d\n", code);
        http.end();
        return false;
    }

    StaticJsonDocument<768> doc;
    const DeserializationError err = deserializeJson(doc, http.getString());
    http.end();
    if (err)
    {
        g_log.println("[ota] manifest JSON invalide");
        return false;
    }

    out.version = doc["version"].as<String>();
    out.url = doc["url"].as<String>();
    out.sha256 = doc["sha256"].as<String>();
    out.sizeBytes = doc["size_bytes"] | (size_t)0;
    if (out.version.isEmpty() || out.url.isEmpty() || out.sha256.length() != 64 || out.sizeBytes == 0)
    {
        g_log.println("[ota] manifest incomplet");
        return false;
    }
    return true;
}

#if !defined(BORNE_TCALL)
/** Récupère les réseaux distants et renvoie true si un redémarrage est requis.
 * Sans objet sur la T-Call : elle ne se connecte à aucun WiFi. */
static bool fetchWifiConfig()
{
    const uint32_t startedAt = millis();
    TlsSessionScope tlsSession;
    HTTPClient http;
    http.setConnectTimeout(HTTPS_CONNECT_TIMEOUT_MS);
    http.setTimeout(10000);
    http.begin(apiClient(), String(API_BASE_URL) + API_RELAY_WIFI_CONFIG_PATH);
    http.setReuse(false);
    http.addHeader("Accept", "application/json");
    http.addHeader("Authorization", String("Bearer ") + g_identity.token);
    http.addHeader(TENANT_HEADER, g_identity.tenant);

    const int status = http.GET();
    noteTlsResult(status, startedAt, g_log);
    if (status != 200)
    {
        g_log.printf("[wifi] lecture de la configuration serveur échouée (HTTP %d)\n", status);
        http.end();
        return false;
    }

    StaticJsonDocument<1024> doc;
    const DeserializationError error = deserializeJson(doc, http.getString());
    http.end();
    if (error || !doc["reseaux"].is<JsonArray>())
    {
        g_log.println("[wifi] réponse de configuration serveur invalide");
        return false;
    }

    const JsonArray reseaux = doc["reseaux"].as<JsonArray>();
    if (reseaux.size() == 0)
    {
        g_log.println("[wifi] aucun réseau serveur : configuration locale conservée");
        return false;
    }
    if (reseaux.size() > WIFI_NETWORK_COUNT)
    {
        g_log.println("[wifi] trop de réseaux dans la configuration serveur");
        return false;
    }

    String ssids[WIFI_NETWORK_COUNT];
    String wifiPasswords[WIFI_NETWORK_COUNT];
    for (size_t i = 0; i < reseaux.size(); ++i)
    {
        if (!reseaux[i].is<JsonObject>() ||
            !reseaux[i]["ssid"].is<const char *>() ||
            !reseaux[i]["mot_de_passe"].is<const char *>())
        {
            g_log.println("[wifi] entrée de réseau invalide");
            return false;
        }

        ssids[i] = reseaux[i]["ssid"].as<String>();
        wifiPasswords[i] = reseaux[i]["mot_de_passe"].as<String>();
        if (ssids[i].isEmpty() || ssids[i].length() > 31 ||
            wifiPasswords[i].length() < 8 || wifiPasswords[i].length() > 64)
        {
            g_log.println("[wifi] SSID ou mot de passe serveur invalide");
            return false;
        }
    }

    bool changed = false;
    for (size_t i = 0; i < WIFI_NETWORK_COUNT; ++i)
    {
        const String ssid = i < reseaux.size() ? ssids[i] : "";
        const String password = i < reseaux.size() ? wifiPasswords[i] : "";
        if (ssid != g_identity.ssids[i] || password != g_identity.wifiPasswords[i])
            changed = true;
    }
    if (!changed)
        return false;

    Preferences prefs;
    if (!prefs.begin(NVS_IDENTITY_NAMESPACE, false))
    {
        g_log.println("[wifi] impossible d'ouvrir la NVS");
        return false;
    }

    bool saved = true;
    for (size_t i = 0; i < WIFI_NETWORK_COUNT; ++i)
    {
        const String ssid = i < reseaux.size() ? ssids[i] : "";
        const String password = i < reseaux.size() ? wifiPasswords[i] : "";
        saved = (prefs.putString(NVS_WIFI_SSID_KEYS[i], ssid) > 0 || ssid.isEmpty()) && saved;
        saved = (prefs.putString(NVS_WIFI_PASSWORD_KEYS[i], password) > 0 || password.isEmpty()) && saved;
    }
    prefs.end();

    if (!saved)
    {
        g_log.println("[wifi] échec d'écriture de la configuration en NVS");
        return false;
    }

    g_log.printf("[wifi] %u réseau(x) actualisé(s), redémarrage pour appliquer\n",
                 (unsigned)reseaux.size());
    return true;
}
#endif

/**
 * Lit, au fil du téléchargement OTA, le marqueur de variante gravé dans
 * l'image (FIRMWARE_VARIANT_MARKER, voir config.h) : « AUDITRON-FW-VARIANT= »
 * suivi du nom et d'un « ; ». Une occurrence qui ne se termine pas par « ; »
 * (le préfixe seul, s'il traîne ailleurs dans l'image) est ignorée.
 */
class VariantScanner
{
public:
    VariantScanner()
    {
        // Table d'échec KMP du préfixe : la recherche se fait octet par
        // octet, à cheval sur les blocs reçus.
        _fail[0] = 0;
        for (size_t i = 1, k = 0; i < FIRMWARE_VARIANT_PREFIX_LEN; i++)
        {
            while (k > 0 && FIRMWARE_VARIANT_MARKER[i] != FIRMWARE_VARIANT_MARKER[k])
                k = _fail[k - 1];
            if (FIRMWARE_VARIANT_MARKER[i] == FIRMWARE_VARIANT_MARKER[k])
                k++;
            _fail[i] = k;
        }
    }

    void feed(const uint8_t *data, size_t len)
    {
        for (size_t i = 0; i < len && _found.isEmpty(); i++)
        {
            const char c = (char)data[i];
            if (_matched == FIRMWARE_VARIANT_PREFIX_LEN)
            {
                if (c == ';' && !_name.isEmpty())
                {
                    _found = _name;
                }
                else if (_name.length() < 32 && (isalnum((unsigned char)c) || c == '-' || c == '_'))
                {
                    _name += c;
                    continue;
                }
                _matched = 0;
                _name = "";
            }
            while (_matched > 0 && c != FIRMWARE_VARIANT_MARKER[_matched])
                _matched = _fail[_matched - 1];
            if (c == FIRMWARE_VARIANT_MARKER[_matched])
                _matched++;
        }
    }

    /** Variante de l'image ; sans marqueur, c'est une image DevKit antérieure
     * à ce contrôle. */
    String variant() const
    {
        return _found.isEmpty() ? String(FIRMWARE_VARIANT_LEGACY) : _found;
    }

private:
    size_t _fail[FIRMWARE_VARIANT_PREFIX_LEN];
    size_t _matched = 0;
    String _name;
    String _found;
};

static OtaResult downloadAndFlash(const OtaManifest &m)
{
    TlsSessionScope tlsSession;
    ApiHttpClient http;
    http.setConnectTimeout(OTA_CONNECT_TIMEOUT_MS);
    http.setTimeout(OTA_STALL_TIMEOUT_MS);
    http.begin(apiClient(), m.url);
    http.setReuse(false); // voir syncWithApi() : libère les tampons TLS entre deux requêtes
    http.addHeader("Authorization", String("Bearer ") + g_identity.token);
    http.addHeader(TENANT_HEADER, g_identity.tenant);

    const int code = http.GET();
    if (code != 200)
    {
        g_log.printf("[ota] téléchargement HTTP %d\n", code);
        http.end();
        return OtaResult::NETWORK_ERROR;
    }

    if (!Update.begin(m.sizeBytes, U_FLASH))
    {
        g_log.printf("[ota] Update.begin() refusé : %s\n", Update.errorString());
        http.end();
        // Image trop grande pour le slot : la retenter ne changera rien.
        return OtaResult::CORRUPT;
    }

    mbedtls_md_context_t ctx;
    mbedtls_md_init(&ctx);
    mbedtls_md_setup(&ctx, mbedtls_md_info_from_type(MBEDTLS_MD_SHA256), 0);
    mbedtls_md_starts(&ctx);

#if defined(BORNE_TCALL)
    Stream *stream = http.getStreamPtr();
#else
    WiFiClient *stream = http.getStreamPtr();
#endif
    VariantScanner variantScanner;
    static uint8_t buf[2048]; // hors pile : syncTask est déjà chargée par TLS
    size_t written = 0;
    size_t nextLogAt = m.sizeBytes / 10;
    bool failed = false;
    stream->setTimeout(1000);
    uint32_t lastDataMs = millis();

    while (written < m.sizeBytes)
    {
        const size_t n = stream->readBytes(buf, std::min(m.sizeBytes - written, sizeof(buf)));
        if (n == 0)
        {
            if (!http.connected() || millis() - lastDataMs > OTA_STALL_TIMEOUT_MS)
            {
                g_log.printf("[ota] flux interrompu (%u/%u octets)\n", (unsigned)written, (unsigned)m.sizeBytes);
                failed = true;
                break;
            }
            continue;
        }
        lastDataMs = millis();

        if (Update.write(buf, n) != n)
        {
            g_log.printf("[ota] Update.write() : %s\n", Update.errorString());
            failed = true;
            break;
        }
        mbedtls_md_update(&ctx, buf, n);
        variantScanner.feed(buf, n);
        written += n;

        if (written >= nextLogAt)
        {
            g_log.printf("[ota] %u%%\n", (unsigned)(100ULL * written / m.sizeBytes));
            nextLogAt += m.sizeBytes / 10;
        }
    }
    http.end();

    uint8_t digest[32];
    mbedtls_md_finish(&ctx, digest);
    mbedtls_md_free(&ctx);

    if (failed)
    {
        Update.abort();
        return OtaResult::NETWORK_ERROR;
    }
    if (!sha256Matches(digest, m.sha256))
    {
        g_log.println("[ota] SHA256 incorrect, mise à jour annulée");
        Update.abort();
        return OtaResult::CORRUPT;
    }
    const String imageVariant = variantScanner.variant();
    if (imageVariant != FIRMWARE_VARIANT)
    {
        // Binaire intact mais compilé pour une autre carte : l'installer
        // couperait la borne du réseau, sans retour possible à distance.
        g_log.printf("[ota] binaire pour la carte « %s », cette borne est « %s » : mise à jour refusée\n",
                     imageVariant.c_str(), FIRMWARE_VARIANT);
        Update.abort();
        return OtaResult::CORRUPT;
    }
    if (!Update.end(true))
    {
        g_log.printf("[ota] Update.end() : %s\n", Update.errorString());
        return OtaResult::CORRUPT;
    }
    return OtaResult::SUCCESS;
}

/** Pas de mise à jour pendant qu'un téléphone est connecté ou qu'un scan
 * attend d'être traité : le redémarrage couperait le pointage en cours. */
static bool otaSafeToRun()
{
    NimBLEServer *bleServer = NimBLEDevice::getServer();
    return !g_pendingScan && (!bleServer || bleServer->getConnectedCount() == 0);
}

/** Vérifie le manifest et applique la mise à jour si besoin. Ne retourne pas
 * en cas de succès (redémarrage). Appelée depuis syncTask (pile 16 Ko). */
static void checkForUpdate()
{
    OtaManifest manifest;
    if (!fetchOtaManifest(manifest) || manifest.version == FIRMWARE_VERSION)
        return;

    Preferences prefs;
    prefs.begin("ota", false);
    const String badVersion = prefs.getString("bad_version", "");
    prefs.end();
    if (manifest.version == badVersion)
        return; // déjà en échec (fichier corrompu) : on attend une autre version

    g_log.printf("[ota] mise à jour %s -> %s (%u octets)\n", FIRMWARE_VERSION, manifest.version.c_str(), (unsigned)manifest.sizeBytes);

    // Borne invisible pendant le téléchargement : un téléphone qui s'y
    // connecterait verrait son pointage coupé par le redémarrage final.
    pauseBleAdvertising();
    const OtaResult result = downloadAndFlash(manifest);

    if (result == OtaResult::SUCCESS)
    {
        prefs.begin("ota", false);
        prefs.remove("bad_version");
        prefs.end();
        g_log.println("[ota] flash OK, redémarrage");
        flushRemoteLogs(); // dernières lignes visibles au backoffice avant le reboot
        delay(500);
        ESP.restart();
    }

    if (result == OtaResult::CORRUPT)
    {
        prefs.begin("ota", false);
        prefs.putString("bad_version", manifest.version);
        prefs.end();
        g_log.printf("[ota] version %s mise de côté\n", manifest.version.c_str());
    }
    else
    {
        g_log.println("[ota] erreur réseau, nouvel essai au prochain cycle");
    }
    resumeBleAdvertising();
}

/** GET HTTPS vers le site de référence, dans les mêmes conditions que les
 * appels à l'API. Renvoie le code HTTP (> 0) ou l'erreur HTTPClient (< 0). */
static int httpsProbe(uint32_t &elapsedMs)
{
    const uint32_t startedAt = millis();
    int code;
    {
        TlsSessionScope tlsSession;
        ApiHttpClient http;
        http.begin(apiClient(), NET_DIAG_HTTPS_URL);
        http.setReuse(false);
        http.setConnectTimeout(HTTPS_CONNECT_TIMEOUT_MS);
        http.setTimeout(8000);
        code = http.GET();
        http.end();
    }
    elapsedMs = millis() - startedAt;
    return code;
}

#if defined(BORNE_TCALL)
/** Hôte de l'API, sans schéma ni chemin. */
static String apiHost()
{
    String host = API_BASE_URL;
    host.remove(0, host.indexOf("://") + 3);
    const int slash = host.indexOf('/');
    if (slash >= 0)
        host.remove(slash);
    return host;
}

/**
 * Auto-diagnostic GPRS, lancé quand l'API ne répond pas :
 *  1. état du modem : signal, enregistrement, opérateur, contexte GPRS, IP ;
 *  2. TCP seul vers l'API (socket 1 du modem, ni TLS ni HTTP) ;
 *  3. HTTPS vers un site de référence : le TLS fonctionne-t-il ailleurs ?
 * Remède : sans réponse TCP de l'API, le contexte GPRS est refermé — le
 * suivant est ouvert à neuf par superviseGsm() (un PDP « ouvert » mais mort
 * est fréquent après une longue session sur le SIM800).
 */
static void diagnoseConnectivity()
{
    const int16_t csq = g_modem.getSignalQuality();
    const SIM800RegStatus reg = g_modem.getRegistrationStatus();
    g_log.printf("[net] test 1/3, modem : signal %d/31 (99 = inconnu), enregistrement %d (1 = local, 5 = itinérance), operateur %s, GPRS %s, IP %s\n",
                 (int)csq, (int)reg, g_modem.getOperator().c_str(),
                 g_modem.isGprsConnected() ? "actif" : "INACTIF", g_modem.getLocalIP().c_str());

    const String host = apiHost();
    int32_t tcpMs = -1;
    {
        TinyGsmClient probe(g_modem, 1);
        const uint32_t startedAt = millis();
        if (probe.connect(host.c_str(), 443, NET_DIAG_TCP_TIMEOUT_MS / 1000))
            tcpMs = (int32_t)(millis() - startedAt);
        probe.stop();
    }
    g_log.printf("[net] test 2/3, TCP seul vers l'API (%s:443) : %d ms (-1 = aucune reponse)\n", host.c_str(), (int)tcpMs);

    uint32_t elapsed = 0;
    const int code = httpsProbe(elapsed);
    g_log.printf("[net] test 3/3, HTTPS vers %s : %d en %u ms (code > 0 = TLS fonctionnel)\n", NET_DIAG_HTTPS_URL, code, (unsigned)elapsed);

    if (csq == 0 || csq == 99)
        g_log.println("[net] verdict : pas de signal GSM (antenne branchee ? couverture 2G sur le site ?)");
    else if (tcpMs < 0 && code <= 0)
        g_log.println("[net] verdict : rien ne passe par le GPRS (forfait epuise, APN errone ou contexte mort) — contexte GPRS reouvert");
    else if (tcpMs < 0)
        g_log.println("[net] verdict : internet fonctionne mais l'API ne repond pas en TCP (serveur ou filtrage operateur)");
    else if (code <= 0)
        g_log.println("[net] verdict : TCP passe mais le TLS echoue (liaison trop lente ou pertes en GPRS)");
    else
        g_log.println("[net] verdict : liaison fonctionnelle cette fois, pertes intermittentes en GPRS");

    if (tcpMs < 0)
    {
        g_modem.gprsDisconnect();
        g_netUp = false;
    }
}
#else
/** Ouverture TCP seule (ni TLS ni HTTP) vers l'API, avec un délai long.
 * `pauseBle` : publicité BLE suspendue le temps de la sonde.
 * Renvoie la durée d'ouverture en ms, ou -1 si rien n'a répondu. */
static int32_t apiTcpProbe(const IPAddress &ip, bool pauseBle)
{
    if (pauseBle)
        pauseBleAdvertising();
    WiFiClient client;
    const uint32_t startedAt = millis();
    const bool connected = client.connect(ip, 443, NET_DIAG_TCP_TIMEOUT_MS);
    const uint32_t elapsed = millis() - startedAt;
    client.stop();
    if (pauseBle)
        resumeBleAdvertising();
    return connected ? (int32_t)elapsed : -1;
}

/**
 * Suite du diagnostic quand le TLS fonctionne vers le site de référence mais
 * pas vers l'API : distingue une API injoignable (DNS, route, filtrage) d'une
 * API joignable trop lentement pour HTTPS_CONNECT_TIMEOUT_MS (paquets perdus
 * puis retransmis), et vérifie si suspendre la publicité BLE y change
 * quelque chose — auquel cas le remède est conservé.
 */
static void diagnoseApiRoute()
{
    String host = API_BASE_URL;
    host.remove(0, host.indexOf("://") + 3);
    const int slash = host.indexOf('/');
    if (slash >= 0)
        host.remove(slash);

    IPAddress ip;
    if (!WiFi.hostByName(host.c_str(), ip))
    {
        g_log.printf("[net] verdict : DNS, %s introuvable (serveur DNS %s)\n", host.c_str(), WiFi.dnsIP().toString().c_str());
        return;
    }

    // Remède BLE déjà actif : la sonde tourne dans les mêmes conditions que
    // les appels à l'API, sinon son échec ne dirait rien du chemin réseau.
    const bool bleAlreadyPaused = g_pauseBleDuringTls && otaSafeToRun();
    const int32_t plainMs = apiTcpProbe(ip, bleAlreadyPaused);
    g_log.printf("[net] TCP seul vers l'API (%s -> %s:443, délai %u s%s) : %d ms (-1 = aucune réponse)\n",
                 host.c_str(), ip.toString().c_str(), (unsigned)(NET_DIAG_TCP_TIMEOUT_MS / 1000),
                 bleAlreadyPaused ? ", publicité BLE suspendue" : "", (int)plainMs);
    const bool plainInTime = plainMs >= 0 && plainMs < HTTPS_CONNECT_TIMEOUT_MS;

    if (!plainInTime && !g_pauseBleDuringTls && otaSafeToRun())
    {
        const int32_t quietMs = apiTcpProbe(ip, true);
        g_log.printf("[net] TCP seul vers l'API, publicité BLE suspendue : %d ms\n", (int)quietMs);
        if (quietMs >= 0 && quietMs < HTTPS_CONNECT_TIMEOUT_MS)
        {
            g_pauseBleDuringTls = true;
            g_log.println("[net] verdict : le BLE perturbait la liaison vers l'API — publicité BLE désormais suspendue pendant chaque connexion à l'API");
            return;
        }
    }

    if (plainInTime)
        g_log.println("[net] verdict : l'API répond en TCP cette fois, pertes intermittentes sur la liaison");
    else if (plainMs >= 0)
        g_log.println("[net] verdict : l'API est joignable mais trop lentement pour le délai de connexion (paquets perdus en route)");
    else
        g_log.println("[net] verdict : aucune réponse TCP de l'API alors que le TLS fonctionne ailleurs (route ou filtrage entre ce modem et le serveur)");
}

/**
 * Auto-diagnostic lancé quand l'API ne répond pas, pour savoir OÙ ça bloque
 * sans matériel de mesure, et y remédier seul quand c'est possible :
 *  1. HTTP sans TLS vers l'hôte de l'API : le serveur est-il joignable ?
 *  2. Gros téléchargement HTTP sans TLS : la borne reçoit-elle des trames
 *     pleines (une poignée de main TLS en exige plusieurs Ko d'affilée, une
 *     redirection HTTP tient dans un seul petit paquet) ?
 *  3. HTTPS vers un site de référence : le TLS marche-t-il avec un autre ?
 *     Si oui, le problème est sur le chemin de l'API : diagnoseApiRoute().
 *  4. Si non, même test avec la publicité BLE suspendue (WiFi et BLE se
 *     partagent la radio) — s'il passe, le remède est conservé.
 *  5. Si non, même test avec une puissance d'émission WiFi réduite (pics de
 *     courant plus faibles : alimentation USB limite) — idem.
 */
static void diagnoseConnectivity()
{
    {
        String url = API_BASE_URL;
        url.replace("https://", "http://");
        WiFiClient plainClient;
        HTTPClient http;
        const uint32_t startedAt = millis();
        http.begin(plainClient, url);
        http.setConnectTimeout(HTTPS_CONNECT_TIMEOUT_MS);
        http.setTimeout(8000);
        const int code = http.GET();
        http.end();
        g_log.printf("[net] test 1/5, HTTP sans TLS vers l'API : %d en %u ms (code > 0 = serveur joignable)\n",
                     code, (unsigned)(millis() - startedAt));
    }
    {
        WiFiClient plainClient;
        HTTPClient http;
        const uint32_t startedAt = millis();
        http.begin(plainClient, NET_DIAG_HTTP_LARGE_URL);
        http.setConnectTimeout(HTTPS_CONNECT_TIMEOUT_MS);
        http.setTimeout(8000);
        const int code = http.GET();
        size_t received = 0;
        if (code > 0)
        {
            WiFiClient *stream = http.getStreamPtr();
            uint8_t buf[512];
            uint32_t lastData = millis();
            while (received < NET_DIAG_LARGE_BYTES && millis() - lastData < 5000)
            {
                const int n = stream->available() ? stream->read(buf, sizeof(buf)) : 0;
                if (n > 0)
                {
                    received += n;
                    lastData = millis();
                }
                else if (!stream->connected())
                {
                    break;
                }
                else
                {
                    delay(10);
                }
            }
        }
        http.end();
        g_log.printf("[net] test 2/5, gros téléchargement HTTP sans TLS : code %d, %u o reçus sur %u en %u ms\n",
                     code, (unsigned)received, (unsigned)NET_DIAG_LARGE_BYTES, (unsigned)(millis() - startedAt));
    }

    uint32_t elapsed = 0;
    int code = httpsProbe(elapsed);
    g_log.printf("[net] test 3/5, HTTPS vers %s : %d en %u ms (code > 0 = TLS fonctionnel)\n", NET_DIAG_HTTPS_URL, code, (unsigned)elapsed);
    if (code > 0)
    {
        diagnoseApiRoute();
        return;
    }

    if (!g_pauseBleDuringTls)
    {
        g_pauseBleDuringTls = true;
        code = httpsProbe(elapsed);
        g_log.printf("[net] test 4/5, HTTPS avec publicité BLE suspendue : %d en %u ms\n", code, (unsigned)elapsed);
        if (code > 0)
        {
            g_log.println("[net] verdict : le BLE perturbait le TLS — publicité BLE désormais suspendue pendant chaque connexion à l'API");
            // Le TLS passe désormais ailleurs : reste à savoir si l'API, elle, répond.
            diagnoseApiRoute();
            return;
        }
        g_pauseBleDuringTls = false;
    }

    WiFi.setTxPower(WIFI_POWER_8_5dBm);
    code = httpsProbe(elapsed);
    g_log.printf("[net] test 5/5, HTTPS avec puissance WiFi réduite (8,5 dBm) : %d en %u ms\n", code, (unsigned)elapsed);
    if (code > 0)
    {
        g_log.println("[net] verdict : l'alimentation ne tient pas les pics d'émission — puissance WiFi réduite conservée");
        diagnoseApiRoute();
        return;
    }
    WiFi.setTxPower(WIFI_POWER_19_5dBm);
    g_log.println("[net] verdict : TLS impossible même sans BLE et à puissance réduite (voir les tests 1 et 2)");
}
#endif

/**
 * Tâche dédiée (pile 16 Ko) pour la synchro périodique : la poignée de main
 * TLS de mbedTLS (HTTPS vers l'API) a besoin de plus de pile que celle de la
 * tâche loop() par défaut — l'y exécuter directement provoquait un
 * débordement de pile sur esp32_borne/, même cause ici. Se réveille au
 * rythme de la plus courte des cadences : synchro des scans
 * (SYNC_INTERVAL_MS), envoi des journaux (LOG_FLUSH_INTERVAL_MS) et
 * vérification OTA (OTA_CHECK_INTERVAL_MS, plus une dès la première
 * connexion) gardent chacune leur propre minuterie. Les trois s'enchaînent
 * dans cette seule tâche : jamais deux connexions TLS simultanées.
 */
#if defined(BORNE_TCALL)
static void superviseGsm();
#else
static void connectWifiIfNeeded();
#endif

static void syncTask(void *)
{
    const uint32_t tickMs = REMOTE_LOG_ENABLED ? std::min(SYNC_INTERVAL_MS, LOG_FLUSH_INTERVAL_MS) : SYNC_INTERVAL_MS;
    uint32_t lastSync = millis();
    uint32_t syncInterval = SYNC_INTERVAL_MS;
    uint32_t lastLogFlush = millis();
    uint32_t logInterval = LOG_FLUSH_INTERVAL_MS;
    uint32_t lastMemoryLog = millis();
    uint32_t lastDiagnostic = 0;
    uint32_t lastOtaCheck = 0;
    uint32_t lastHeartbeat = 0;
    uint32_t lastWifiConfigCheck = 0;
    bool otaCheckedOnce = false;
    bool wifiConfigCheckedOnce = false;
#if defined(BORNE_TCALL)
    (void)lastWifiConfigCheck;
    (void)wifiConfigCheckedOnce;
    superviseGsm();
#else
    connectWifiIfNeeded();
#endif
    for (;;)
    {
        vTaskDelay(pdMS_TO_TICKS(tickMs));
        superviseStorage();
#if defined(BORNE_TCALL)
        // Connexion, surveillance et reprise du GPRS : tout se passe ici, dans
        // la seule tâche qui parle au modem.
        superviseGsm();
        if (!g_netUp)
            continue;
#else
        if (WiFi.status() != WL_CONNECTED)
        {
            connectWifiIfNeeded();
            continue;
        }

        if (!apiInBackoff() &&
            (!wifiConfigCheckedOnce || millis() - lastWifiConfigCheck >= WIFI_CONFIG_CHECK_INTERVAL_MS))
        {
            wifiConfigCheckedOnce = true;
            lastWifiConfigCheck = millis();
            if (fetchWifiConfig())
            {
                delay(250);
                ESP.restart();
            }
        }
#endif

        // Après un échec, la tentative suivante attend SYNC_RETRY_INTERVAL_MS
        // (compté à partir de la FIN de la tentative ratée, qui peut elle-même
        // durer jusqu'à ~30 s de délais de connexion). API injoignable : les
        // trois appels ci-dessous attendent ensemble (voir apiInBackoff()),
        // réévalué avant chacun car le précédent vient peut-être d'échouer.
        if (!apiInBackoff() && millis() - lastSync >= syncInterval)
        {
            const bool synced = syncWithApi();
            if (!synced && (lastDiagnostic == 0 || millis() - lastDiagnostic >= NET_DIAG_INTERVAL_MS))
            {
                diagnoseConnectivity();
                lastDiagnostic = millis();
            }
            lastSync = millis();
            syncInterval = synced ? SYNC_INTERVAL_MS : SYNC_RETRY_INTERVAL_MS;
        }
        if (!apiInBackoff() && millis() - lastLogFlush >= logInterval)
        {
            lastLogFlush = millis();
            logInterval = flushRemoteLogs() ? LOG_FLUSH_INTERVAL_MS : LOG_RETRY_INTERVAL_MS;
        }
        if (!apiInBackoff() && (!otaCheckedOnce || millis() - lastOtaCheck >= OTA_CHECK_INTERVAL_MS) && otaSafeToRun())
        {
            otaCheckedOnce = true;
            lastOtaCheck = millis();
            checkForUpdate();
        }
        if (!apiInBackoff() && (lastHeartbeat == 0 || millis() - lastHeartbeat >= RELAY_HEARTBEAT_INTERVAL_MS))
        {
            lastHeartbeat = millis();
            sendRelayHeartbeat();
        }
        if (millis() - lastMemoryLog >= MEMORY_LOG_INTERVAL_MS)
        {
            lastMemoryLog = millis();
            logMemory("suivi");
        }

        // Dernier recours : si, malgré la réserve, le TLS échoue plusieurs
        // fois de suite faute de mémoire, seul un redémarrage rend un tas
        // propre. Sans risque pour les pointages (file sur SD/flash), et
        // jamais pendant qu'un téléphone est connecté.
        if (g_tlsMemoryFailures >= TLS_MEMORY_FAILURES_BEFORE_RESTART && otaSafeToRun())
        {
            g_log.println("[mem] mémoire trop morcelée pour le TLS, redémarrage de la borne (file conservée)");
            delay(300);
            ESP.restart();
        }
    }
}

// ---------------------------------------------------------------------------
// Traitement d'un scan — commun aux transports BLE (principal) et HTTP
// (conservé pour du débogage via curl sur le WiFi STA déjà utilisé pour la
// synchro, ex. `curl http://<ip-sta>/scan`).
// ---------------------------------------------------------------------------

/**
 * { "type": "scan"|"admin_proxy", "teacher_token": "...", "payload": {...}, "captured_at"?: "ISO8601" }
 *
 * Le téléphone transmet exactement ce qu'il enverrait à l'API en ligne
 * (mêmes champs `payload` : qr_code[/enseignant_id/motif]). La borne ajoute
 * local_id + captured_at + un `payload.bssid` (BSSID WiFi si fourni par
 * l'appelant HTTP legacy, sinon l'adresse BLE de la borne — preuve de
 * proximité) + `payload.photo_base64` si un selfie a été transmis (voir
 * ScanCharCallbacks/BLE_TAG_*), écrit sur flash, puis répond — l'envoi vers
 * l'API est différé au prochain cycle de `syncWithApi()`.
 *
 * `photo` : selfie JPEG brut reçu par chunks BLE (vide si aucun). Il n'est
 * jamais copié dans le document JSON : seul un marqueur y est posé, remplacé
 * par le base64 au moment de l'écriture (voir appendToQueue).
 */
static String processScan(const String &rawJson, const std::vector<uint8_t> &photo)
{
    if (queueLength() >= queueCapacity())
    {
        return "{\"error\":\"file locale saturée, réessayez plus tard\"}";
    }

    // Documents dimensionnés sur le contenu réel (un scan sans selfie pèse
    // ~200 octets) et non sur le pire cas : voir le commentaire plus bas.
    DynamicJsonDocument in(rawJson.length() + 1024);
    if (in.capacity() == 0)
    {
        g_log.printf("[queue] mémoire insuffisante (bloc libre max %u o), scan refusé\n", (unsigned)ESP.getMaxAllocHeap());
        return "{\"error\":\"borne momentanément saturée, réessayez\"}";
    }
    if (deserializeJson(in, rawJson) != DeserializationError::Ok)
    {
        return "{\"error\":\"JSON invalide\"}";
    }

    const char *type = in["type"] | "";
    if (strcmp(type, "scan") != 0 && strcmp(type, "admin_proxy") != 0)
    {
        return "{\"error\":\"type invalide\"}";
    }
    if (!in.containsKey("teacher_token") || in["teacher_token"].as<String>().length() == 0 || !in.containsKey("payload") || !in["payload"].is<JsonObject>())
    {
        return "{\"error\":\"teacher_token et payload requis\"}";
    }
    if (!in["payload"].containsKey("qr_code") || in["payload"]["qr_code"].as<String>().length() == 0)
    {
        return "{\"error\":\"payload.qr_code requis\"}";
    }

    String capturedAt;
    if (in.containsKey("captured_at"))
    {
        capturedAt = in["captured_at"].as<String>();
    }
    if (capturedAt.length() == 0)
    {
        if (g_time_ready)
        {
            // Cet ESP32 a son propre accès au modem : il fait son propre NTP, pas
            // besoin de synchro horaire par un second module.
            time_t now;
            time(&now);
            struct tm tmVal;
            gmtime_r(&now, &tmVal);
            char buf[25];
            strftime(buf, sizeof(buf), "%Y-%m-%dT%H:%M:%SZ", &tmVal);
            capturedAt = String(buf);
        }
        else
        {
            return "{\"error\":\"borne non synchronisée en heure, réessayez dans un instant\"}";
        }
    }

    char localId[40];
    makeLocalId(localId, sizeof(localId));

    // ArduinoJson n'échoue pas bruyamment : si le tas (fragmenté par BLE + TLS,
    // pas de PSRAM ici) n'a pas le bloc demandé d'un seul tenant, le document
    // a une capacité nulle, toutes les écritures ci-dessous sont ignorées et
    // la sérialisation produit "null". Ce "null" était écrit dans la file et
    // le téléphone recevait queued=true : scan perdu, et la ligne bloquait
    // toute la synchro (422 en boucle). On refuse donc explicitement : le
    // téléphone affiche l'erreur et l'enseignant rescanne.
    // Le document ne contient plus le selfie (marqueur seulement) : ~1 Ko
    // suffit là où l'ancienne version exigeait 20 Ko contigus — refusés dès
    // que le plus grand bloc libre tombait à ~10 Ko, même sans photo.
    DynamicJsonDocument out(in.memoryUsage() + 768);
    if (out.capacity() == 0)
    {
        g_log.printf("[queue] mémoire insuffisante (bloc libre max %u o), scan refusé\n", (unsigned)ESP.getMaxAllocHeap());
        return "{\"error\":\"borne momentanément saturée, réessayez\"}";
    }
    out["local_id"] = localId;
    out["type"] = type;
    out["teacher_token"] = in["teacher_token"];
    out["payload"] = in["payload"];
    if (!out["payload"].containsKey("bssid") || out["payload"]["bssid"].as<String>().length() == 0)
    {
        out["payload"]["bssid"] = NimBLEDevice::getAddress().toString();
    }
    out["captured_at"] = capturedAt;
    if (!photo.empty())
    {
        out["payload"]["photo_base64"] = PHOTO_PLACEHOLDER;
    }
    if (out.overflowed())
    {
        g_log.println("[queue] paquet incomplet (document saturé), scan refusé");
        return "{\"error\":\"borne momentanément saturée, réessayez\"}";
    }

    String serialized;
    serializeJson(out, serialized);

    // Écriture sur flash AVANT toute réponse au téléphone ou tentative
    // réseau : c'est ce qui garantit qu'un scan accepté ne se perd jamais,
    // même si l'ESP32 redémarre dans la seconde qui suit. Et pas de
    // queued=true si l'écriture a échoué : le téléphone doit le savoir.
    if (!serialized.startsWith("{") || !appendToQueue(serialized, photo))
    {
        return "{\"error\":\"enregistrement impossible sur la borne, réessayez\"}";
    }

    StaticJsonDocument<160> resp;
    resp["queued"] = true;
    resp["local_id"] = localId;
    resp["photo_captured"] = !photo.empty();
    String respStr;
    serializeJson(resp, respStr);
    return respStr;
}

// ---------------------------------------------------------------------------
// Serveur BLE — reçoit le pointage du téléphone de l'enseignant (transport principal)
// ---------------------------------------------------------------------------

static NimBLECharacteristic *g_bleResultChar = nullptr;

// processScan() écrit sur la flash : trop lent pour tourner dans le callback
// GATT lui-même, qui s'exécute sur la tâche hôte NimBLE. L'y bloquer perturbe
// le timing de la connexion BLE et fait tomber la liaison — même cause que
// sur esp32_borne/. onWrite() se contente donc de recopier la requête et de
// poser un drapeau ; le traitement réel (et la notification du résultat) a
// lieu dans loop(), sur la tâche principale.
static SemaphoreHandle_t g_pendingScanMutex = nullptr;
static String g_pendingScanJson;
// g_pendingScan : déclaré en tête de fichier (lu aussi par otaSafeToRun()).

// Buffer d'accumulation des chunks photo (BLE_TAG_PHOTO_CHUNK) reçus AVANT le
// tag final (BLE_TAG_SCAN_FINAL) — voir ScanCharCallbacks. Transféré vers
// g_pendingScanPhoto à la réception du tag final, pour que loop() dispose
// d'un instantané figé pendant que le téléphone pourrait déjà commencer à
// envoyer les chunks du scan suivant.
static std::vector<uint8_t> g_pendingPhotoBuffer;
static std::vector<uint8_t> g_pendingScanPhoto;

// Buffer d'accumulation des chunks JSON (BLE_TAG_JSON_CHUNK) — même principe
// que g_pendingPhotoBuffer, pour le cas où le JSON final ne tient pas dans un
// seul chunk (MTU bas, voir BLE_TAG_JSON_CHUNK dans config.h).
static std::string g_pendingJsonBuffer;

/** Réinitialise l'état d'assemblage BLE (photo + JSON en cours). À appeler à
 * chaque nouvelle connexion : sans ça, une tentative avortée en plein milieu
 * d'un transfert (déconnexion, retry du téléphone après une erreur GATT)
 * laisserait des chunks orphelins auxquels la tentative suivante viendrait
 * s'ajouter, assemblant une photo/un JSON corrompus sans qu'aucune erreur ne
 * le signale. */
static void resetPendingBleScan()
{
    MutexGuard guard(g_pendingScanMutex);
    g_pendingPhotoBuffer.clear();
    g_pendingJsonBuffer.clear();
    g_pendingScanJson = "";
    g_pendingScan = false;
}

class ScanCharCallbacks : public NimBLECharacteristicCallbacks
{
    void onWrite(NimBLECharacteristic *characteristic) override
    {
        const std::string &value = characteristic->getValue();
        if (value.empty())
            return;

        MutexGuard guard(g_pendingScanMutex);
        const uint8_t tag = static_cast<uint8_t>(value[0]);
        if (tag == BLE_TAG_PHOTO_CHUNK)
        {
            // Au-delà de MAX_PHOTO_BYTES, on tronque silencieusement plutôt que
            // de laisser grossir le buffer sans limite (bug/version app
            // incompatible) : le scan finira par partir avec une photo
            // partielle inutilisable, jamais en bloquant le pointage.
            if (g_pendingPhotoBuffer.size() < MAX_PHOTO_BYTES)
            {
                const size_t room = MAX_PHOTO_BYTES - g_pendingPhotoBuffer.size();
                const size_t toCopy = std::min(value.size() - 1, room);
                g_pendingPhotoBuffer.insert(
                    g_pendingPhotoBuffer.end(),
                    value.begin() + 1,
                    value.begin() + 1 + toCopy);
            }
        }
        else if (tag == BLE_TAG_JSON_CHUNK)
        {
            if (g_pendingJsonBuffer.size() < MAX_JSON_CHUNK_BYTES)
            {
                const size_t room = MAX_JSON_CHUNK_BYTES - g_pendingJsonBuffer.size();
                const size_t toCopy = std::min(value.size() - 1, room);
                g_pendingJsonBuffer.append(value, 1, toCopy);
            }
        }
        else if (tag == BLE_TAG_SCAN_FINAL)
        {
            // Dernier morceau du JSON, éventuellement vide (cas historique :
            // le JSON entier tenait dans cette seule écriture, sans chunk
            // BLE_TAG_JSON_CHUNK préalable).
            if (value.size() > 1 && g_pendingJsonBuffer.size() < MAX_JSON_CHUNK_BYTES)
            {
                const size_t room = MAX_JSON_CHUNK_BYTES - g_pendingJsonBuffer.size();
                const size_t toCopy = std::min(value.size() - 1, room);
                g_pendingJsonBuffer.append(value, 1, toCopy);
            }
            g_pendingScanJson = String(g_pendingJsonBuffer.c_str());
            g_pendingJsonBuffer.clear();
            g_pendingScanPhoto = std::move(g_pendingPhotoBuffer);
            g_pendingPhotoBuffer.clear();
            g_pendingScan = true;
        }
        // Tag inconnu (protocole désynchronisé) : ignoré, le téléphone
        // relancera un scan complet via sa boucle de retry BLE.
    }
};

class BorneServerCallbacks : public NimBLEServerCallbacks
{
    void onConnect(NimBLEServer *pServer) override
    {
        // Voir resetPendingBleScan() : une nouvelle connexion démarre toujours
        // un scan propre, jamais la suite d'une tentative précédente avortée.
        resetPendingBleScan();
    }
};

/**
 * Appelée depuis loop(), une fois par seconde : garde la borne joignable en
 * BLE. Une seule connexion est acceptée et la publicité s'arrête tant qu'un
 * téléphone est connecté ; deux cas rendaient donc la borne invisible
 * jusqu'au redémarrage :
 *  - la publicité ne repart pas après une déconnexion (redémarrage refusé par
 *    le contrôleur, occupé par le WiFi) : on la relance ;
 *  - un téléphone reste connecté sans rien faire (app en arrière-plan,
 *    liaison fantôme) : au-delà de BLE_MAX_CONNECTION_MS, on le déconnecte.
 */
static void superviseBle()
{
    static uint32_t lastCheck = 0;
    static bool wasConnected = false;
    static uint32_t connectedAt = 0;
    if (millis() - lastCheck < 1000)
        return;
    lastCheck = millis();

    NimBLEServer *bleServer = NimBLEDevice::getServer();
    if (!bleServer)
        return;

    const bool connected = bleServer->getConnectedCount() > 0;
    if (connected && !wasConnected)
    {
        connectedAt = millis();
        g_log.println("[ble] téléphone connecté");
    }
    else if (!connected && wasConnected)
    {
        g_log.printf("[ble] téléphone déconnecté après %u s\n", (unsigned)((millis() - connectedAt) / 1000));
    }
    wasConnected = connected;

    if (connected)
    {
        if (!g_pendingScan && millis() - connectedAt >= BLE_MAX_CONNECTION_MS)
        {
            g_log.printf("[ble] téléphone connecté depuis %u s sans pointage, connexion libérée\n", (unsigned)(BLE_MAX_CONNECTION_MS / 1000));
            for (uint16_t connHandle : bleServer->getPeerDevices())
                bleServer->disconnect(connHandle);
            connectedAt = millis(); // pas de nouvelle tentative avant un délai complet
        }
        return;
    }

    if (g_bleAdvertisingPauses == 0 && !NimBLEDevice::getAdvertising()->isAdvertising())
    {
        if (NimBLEDevice::getAdvertising()->start())
            g_log.println("[ble] publicité relancée (elle s'était arrêtée)");
    }
}

/** Appelé depuis loop() : traite la requête en attente (s'il y en a une) hors du callback GATT. */
static void processPendingBleScan()
{
    if (!g_pendingScan)
        return;

    String rawJson;
    std::vector<uint8_t> photoBytes;
    {
        MutexGuard guard(g_pendingScanMutex);
        rawJson = g_pendingScanJson;
        photoBytes = std::move(g_pendingScanPhoto);
        g_pendingScanPhoto.clear();
        g_pendingScan = false;
    }

    beepBuzzer();
    g_log.printf("[ble] scan reçu: json=%uo photo=%uo\n", (unsigned)rawJson.length(), (unsigned)photoBytes.size());
    String response = processScan(rawJson, photoBytes);
    if (g_bleResultChar)
    {
        g_bleResultChar->setValue(response);
        g_bleResultChar->notify();
    }
}

static void setupBle()
{
    NimBLEDevice::init(bleDeviceName());

    // TX power par défaut de NimBLE-Arduino (~+9dbm) trop élevée pour
    // l'alimentation USB de ce banc de test : le pic de courant du démarrage
    // radio (init + advertising) déclenchait le détecteur de brownout en
    // boucle — confirmé en comparant avec un firmware sans BLE, qui démarre
    // sans souci sur le même câble/port. Réglé à N6 ; à redescendre encore
    // (N9/N12) si le brownout persiste.
    NimBLEDevice::setPower(ESP_PWR_LVL_N6);

    NimBLEServer *bleServer = NimBLEDevice::createServer();
    bleServer->setCallbacks(new BorneServerCallbacks());
    NimBLEService *service = bleServer->createService(BLE_SERVICE_UUID);

    NimBLECharacteristic *scanChar = service->createCharacteristic(
        BLE_CHAR_SCAN_UUID, NIMBLE_PROPERTY::WRITE);
    scanChar->setCallbacks(new ScanCharCallbacks());

    g_bleResultChar = service->createCharacteristic(
        BLE_CHAR_RESULT_UUID, NIMBLE_PROPERTY::READ | NIMBLE_PROPERTY::NOTIFY);

    service->start();
    g_ble_address = NimBLEDevice::getAddress().toString().c_str();

    // Un paquet d'advertising BLE "legacy" ne fait que 31 octets : le nom
    // (bleDeviceName()) + l'UUID de service 128-bit ne tiennent pas ensemble
    // dans ce budget. Laissé au comportement par défaut de NimBLE, l'UUID de
    // service se retrouve alors relégué dans le scan response — or certains
    // téléphones bas de gamme (chipsets MediaTek/Unisoc, ex. Transsion
    // Tecno/Infinix/Itel) appliquent leur filtre BLE natif par UUID
    // uniquement sur le paquet d'advertising primaire et ignorent le scan
    // response : la borne devient invisible pour ces téléphones (scan
    // toujours vide, timeout côté app). On force donc explicitement l'UUID
    // de service dans le paquet primaire (3 + 18 octets, largement sous 31)
    // et on relègue le nom — cosmétique, voir config.h — au scan response.
    NimBLEAdvertisementData advData;
    advData.setFlags(BLE_HS_ADV_F_DISC_GEN | BLE_HS_ADV_F_BREDR_UNSUP);
    advData.setCompleteServices(NimBLEUUID(BLE_SERVICE_UUID));

    NimBLEAdvertisementData scanResponseData;
    scanResponseData.setName(bleDeviceName());

    NimBLEAdvertising *advertising = NimBLEDevice::getAdvertising();
    advertising->setAdvertisementData(advData);
    advertising->setScanResponseData(scanResponseData);
    advertising->start();

    g_log.printf("[ble] serveur démarré, adresse=%s\n", NimBLEDevice::getAddress().toString().c_str());
}

// ---------------------------------------------------------------------------
// Serveur HTTP local — legacy/débogage uniquement (voir processScan ci-dessus)
// ---------------------------------------------------------------------------

static void handleScan()
{
    if (!server.hasArg("plain"))
    {
        server.send(400, "application/json", "{\"error\":\"corps JSON manquant\"}");
        return;
    }
    // Chemin de débogage uniquement (curl) : pas de selfie possible ici, voir
    // le commentaire au-dessus de handleScan().
    static const std::vector<uint8_t> noPhoto;
    String resp = processScan(server.arg("plain"), noPhoto);
    bool queued = resp.indexOf("\"queued\"") >= 0;
    server.send(queued ? 202 : 400, "application/json", resp);
}

static void handleNotFound()
{
    server.send(404, "application/json", "{\"error\":\"not found\"}");
}

// ---------------------------------------------------------------------------

#if defined(BORNE_TCALL)
/**
 * Mise sous tension du SIM800L (appelée dans setup()). Le démarrage complet
 * du modem — plusieurs secondes de commandes AT — est laissé à syncTask.
 */
static void modemPowerOn()
{
    // IP5306 : garder le boost 5 V allumé même à faible consommation, sinon
    // il coupe le modem entre deux émissions (voir config.h).
    Wire.begin(IP5306_SDA_GPIO, IP5306_SCL_GPIO);
    Wire.beginTransmission(IP5306_I2C_ADDR);
    Wire.write(IP5306_REG_SYS_CTL0);
    Wire.write(IP5306_BOOST_KEEP_ON);
    const bool ip5306Ok = Wire.endTransmission() == 0;
    g_log.printf("[gsm] IP5306 keep-on : %s\n", ip5306Ok ? "ok" : "sans reponse (alimentation USB seule ?)");

    pinMode(MODEM_PWKEY_GPIO, OUTPUT);
    pinMode(MODEM_RST_GPIO, OUTPUT);
    pinMode(MODEM_POWER_ON_GPIO, OUTPUT);
    digitalWrite(MODEM_PWKEY_GPIO, LOW);
    digitalWrite(MODEM_RST_GPIO, HIGH);
    digitalWrite(MODEM_POWER_ON_GPIO, HIGH);

    g_modemSerial.begin(MODEM_BAUD, SERIAL_8N1, MODEM_RX_GPIO, MODEM_TX_GPIO);
}

/** Coupe l'alimentation du modem puis la rétablit : seul remède à un SIM800
 * qui ne répond plus aux commandes AT. */
static void modemHardReset()
{
    g_log.println("[gsm] modem sans reponse : coupure de son alimentation");
    g_modemReady = false;
    g_netUp = false;
    digitalWrite(MODEM_POWER_ON_GPIO, LOW);
    vTaskDelay(pdMS_TO_TICKS(1500));
    digitalWrite(MODEM_POWER_ON_GPIO, HIGH);
    vTaskDelay(pdMS_TO_TICKS(1000));
}

/** Initialisation AT du modem et déverrouillage de la SIM. */
static bool modemStart()
{
    g_log.println("[gsm] initialisation du modem SIM800L...");
    if (!g_modem.restart() && !g_modem.init())
    {
        g_log.println("[gsm] le modem ne repond pas aux commandes AT");
        return false;
    }
    g_log.printf("[gsm] modem : %s\n", g_modem.getModemInfo().c_str());

    SimStatus sim = g_modem.getSimStatus();
    if (sim != SIM_READY && !g_identity.simPin.isEmpty())
    {
        g_modem.simUnlock(g_identity.simPin.c_str());
        sim = g_modem.getSimStatus();
    }
    if (sim != SIM_READY)
    {
        g_log.printf("[gsm] SIM non prete (etat %d : 0 = absente/erreur, 2 = PIN requis%s)\n",
                     (int)sim, g_identity.simPin.isEmpty() ? ", aucun PIN enregistre ('set pin')" : ", PIN refuse ?");
        return false;
    }

    g_modemReady = true;
    return true;
}

/** Heure UTC depuis le réseau : NTP via le modem (AT+CNTP), puis lecture de
 * son horloge (AT+CCLK). configTime()/SNTP de l'ESP32 ne passent pas par le
 * GPRS. */
static void syncTimeFromModem()
{
    const int ntp = g_modem.NTPServerSync(NTP_SERVER, 0);
    int year = 0, month = 0, day = 0, hour = 0, minute = 0, second = 0;
    float tzHours = 0;
    if (!g_modem.getNetworkTime(&year, &month, &day, &hour, &minute, &second, &tzHours) || year < 2024)
    {
        g_log.printf("[time] heure reseau indisponible (NTP modem : %d)\n", ntp);
        return;
    }

    struct tm t = {};
    t.tm_year = year - 1900;
    t.tm_mon = month - 1;
    t.tm_mday = day;
    t.tm_hour = hour;
    t.tm_min = minute;
    t.tm_sec = second;
    // Fuseau UTC (jamais changé sur la borne) : mktime() lit t comme de
    // l'UTC ; CCLK donne l'heure locale du modem, d'où le décalage retiré.
    const time_t epoch = mktime(&t) - (time_t)(tzHours * 3600.0f);
    const struct timeval tv = {epoch, 0};
    settimeofday(&tv, nullptr);
    g_time_ready = true;
    g_log.printf("[time] heure synchronisee par le modem (NTP %s)\n", ntp == 1 ? "ok" : "en echec, horloge reseau");
}

static bool gsmConnect()
{
    if (!g_modemReady && !modemStart())
        return false;

    if (!g_modem.isNetworkConnected())
    {
        g_log.println("[gsm] attente du reseau GSM...");
        if (!g_modem.waitForNetwork(GSM_NETWORK_WAIT_MS))
        {
            g_log.printf("[gsm] pas de reseau (signal %d/31, enregistrement %d)\n",
                         (int)g_modem.getSignalQuality(), (int)g_modem.getRegistrationStatus());
            return false;
        }
    }

    g_log.printf("[gsm] reseau %s, signal %d/31 ; ouverture GPRS (APN %s)...\n",
                 g_modem.getOperator().c_str(), (int)g_modem.getSignalQuality(), g_identity.apn.c_str());
    if (!g_modem.gprsConnect(g_identity.apn.c_str(), g_identity.apnUser.c_str(), g_identity.apnPass.c_str()))
    {
        g_log.println("[gsm] echec d'ouverture GPRS (APN, forfait data ?)");
        return false;
    }
    return true;
}

/**
 * Appelée à chaque tour de syncTask. Garde le contexte GPRS ouvert : contrôle
 * périodique, reconnexion espacée de GSM_CONNECT_RETRY_MS, et redémarrage
 * matériel du modem après GSM_FAILURES_BEFORE_MODEM_RESET échecs d'affilée.
 */
static void superviseGsm()
{
    static uint32_t lastPoll = 0;
    static uint32_t lastAttempt = 0;
    static uint32_t lastTimeSync = 0;
    static bool attempted = false;
    static uint8_t failures = 0;

    if (g_netUp)
    {
        if (millis() - lastPoll < GSM_STATUS_POLL_MS)
            return;
        lastPoll = millis();
        if (g_modem.isGprsConnected())
        {
            // Heure toujours inconnue (NTP en échec au premier essai) : on
            // retente, sans quoi les pointages partent sans horodatage local.
            if (!g_time_ready && millis() - lastTimeSync >= 10UL * 60UL * 1000UL)
            {
                lastTimeSync = millis();
                syncTimeFromModem();
            }
            return;
        }
        g_netUp = false;
        g_log.println("[gsm] contexte GPRS perdu, reconnexion");
    }

    if (attempted && millis() - lastAttempt < GSM_CONNECT_RETRY_MS)
        return;
    attempted = true;

    const bool ok = gsmConnect();
    lastAttempt = millis();
    if (!ok)
    {
        if (++failures >= GSM_FAILURES_BEFORE_MODEM_RESET)
        {
            failures = 0;
            modemHardReset();
        }
        return;
    }

    failures = 0;
    g_netUp = true;
    lastPoll = millis();
    g_log.printf("[gsm] connecte, IP=%s\n", g_modem.getLocalIP().c_str());
    lastTimeSync = millis();
    syncTimeFromModem();
}
#else
static void connectWifiIfNeeded()
{
    if (WiFi.status() == WL_CONNECTED)
        return;

    static uint32_t lastAttempt = 0;
    static bool hasAttempted = false;
    if (hasAttempted && millis() - lastAttempt < 10000)
        return;
    hasAttempted = true;
    lastAttempt = millis();

    // Tour de role sur les reseaux renseignes, une tentative par passage.
    //
    // Surtout : aucun scan prealable. WiFiMulti en faisait un avant chaque
    // tentative et ne lancait la connexion que si le SSID figurait dans le
    // resultat — un SSID masque n'y figure jamais, et un scan lance pendant
    // que le point d'acces de configuration est ouvert (WIFI_AP_STA, voir
    // startConfigAp()) rend des resultats peu fiables. La borne restait donc
    // sans reseau, sans meme une erreur d'identifiants. WiFi.begin() tente la
    // connexion directement, que le reseau soit visible ou non.
    static size_t prochain = 0;
    for (size_t essais = 0; essais < WIFI_NETWORK_COUNT; ++essais)
    {
        const size_t slot = prochain % WIFI_NETWORK_COUNT;
        prochain = slot + 1;
        if (g_identity.ssids[slot].isEmpty())
            continue;

        g_log.printf("[wifi] tentative de connexion a %s (reseau %u)...\n",
                     g_identity.ssids[slot].c_str(), (unsigned)(slot + 1));
        WiFi.begin(g_identity.ssids[slot].c_str(),
                   g_identity.wifiPasswords[slot].c_str());
        return;
    }

    g_log.println("[wifi] aucun reseau configure");
}

static void onWifiConnected()
{
    g_log.printf("[wifi] connecté au réseau %s, IP=%s\n",
                 WiFi.SSID().c_str(), WiFi.localIP().toString().c_str());

    configTime(0, 0, NTP_SERVER);
    struct tm timeinfo;
    if (getLocalTime(&timeinfo, 5000))
    {
        g_time_ready = true;
        g_log.println("[time] NTP synchronisé");
    }
}
#endif

void setup()
{
    // Détecteur de brownout matériel désactivé : diagnostic ci-dessus
    // (delay(1000) + TX power N6) montre que le brownout persiste à
    // l'identique malgré ces réglages, ce qui pointe vers une cause
    // matérielle (alim/câble USB) plutôt que logicielle. Cette désactivation
    // n'est qu'une mesure temporaire pour voir si le boot va au bout malgré
    // la sous-tension — elle ne corrige pas la cause et devrait être retirée
    // une fois l'alimentation fiabilisée (voir commentaires plus bas sur le
    // delay et la TX power).
    WRITE_PERI_REG(RTC_CNTL_BROWN_OUT_REG, 0);

    Serial.begin(115200);
    g_log.begin();

    pinMode(BUZZER_GPIO, OUTPUT);
    digitalWrite(BUZZER_GPIO, LOW);

    g_fsMutex = xSemaphoreCreateMutex();
    g_pendingScanMutex = xSemaphoreCreateMutex();

    // Cause du dernier redémarrage : permet de repérer depuis le backoffice
    // un brownout (voir ci-dessus) ou un crash (panic/watchdog) sans câble USB.
    g_log.printf("[boot] firmware %s (carte %s), cause du reset=%d (1=mise sous tension, 3=redémarrage logiciel, 4=panic, 5-7=watchdog, 9=brownout)\n",
                 FIRMWARE_VERSION, FIRMWARE_VARIANT, (int)esp_reset_reason());

    // Avant tout le reste : sans identité, il n'y a ni établissement à qui
    // envoyer les pointages ni WiFi auquel se connecter.
    identitySetup();

    setupStorage();
    recoverQueueRewrite();
    g_log.printf("[queue] %u paquet(s) en attente au démarrage\n", (unsigned)queueLength());

    // Laisse le régulateur 3.3V se stabiliser après la séquence de boot
    // (lecture flash + montage LittleFS) avant la première activité radio :
    // sur ce module (DevKit générique, pas de gros condensateur de découplage
    // ajouté), le pic de courant du démarrage BLE juste après le boot a
    // déclenché des reset en boucle par le détecteur de brownout ("Brownout
    // detector was triggered"). Ce délai réduit le risque en évitant de faire
    // chevaucher ce pic avec la fin de la séquence de boot flash — la vraie
    // cause reste probablement l'alimentation USB (câble/port) sur ce banc de
    // test, à vérifier si le problème persiste.
    delay(1000);

    /*
      État d'usine : ni BLE ni WiFi, et pas de tâche de synchro.
      La file locale est montée (les pointages d'avant un `clear` sont
      conservés et repartiront une fois la borne reprovisionnée), mais rien
      n'est mis en service.

      Ne pas démarrer le BLE est délibéré : une borne visible accepterait des
      pointages et répondrait « queued » au téléphone de l'enseignant, qui
      croirait avoir pointé. Mieux vaut une borne introuvable — ça se remarque
      et ça se répare — qu'une borne qui accuse réception sans savoir où
      envoyer.
    */
    if (!g_provisioned)
    {
        g_log.println("[identite] aucune identite en NVS : borne hors service");
        // Ouvert sans limite ici : c'est la voie de mise en service depuis
        // l'app mobile, pour qui n'a ni ordinateur ni câble USB sur site.
        startConfigAp();
        return;
    }

    // WiFi en client uniquement : le téléphone parle en BLE, plus besoin du
    // rôle AP (voir setupBle() ci-dessous). Mode réglé ici (pas encore de
    // trafic radio significatif) mais la recherche WiFi est décalée après
    // l'init BLE (voir plus bas) pour étaler les pics de courant plutôt que
    // de les cumuler, même précaution que sur esp32_borne/.
#if defined(BORNE_TCALL)
    // Modem alimenté AVANT le BLE : son appel de courant au démarrage (pics
    // de 2 A) ne se cumule pas avec celui de l'initialisation radio.
    modemPowerOn();
    delay(1000);
#else
    WiFi.mode(WIFI_STA);
#endif

    setupBle();

    delay(1500);

    // startConfigAp() bascule la radio en AP+STA avant la connexion
    // au modem ; le mode AP reste ainsi disponible pour l'admin.
    startConfigAp();

    WiFi.setTxPower(STA_TX_POWER);

#if defined(BORNE_TCALL)
    g_log.println("[gsm] connexion GPRS geree par la tache reseau");
#else

    // Rien n'est tente ici : la premiere connexion part de la tache reseau,
    // qui essaie les reseaux renseignes tour a tour (connectWifiIfNeeded()).
    size_t configures = 0;
    for (size_t i = 0; i < WIFI_NETWORK_COUNT; ++i)
    {
        if (!g_identity.ssids[i].isEmpty())
            ++configures;
    }
    g_log.printf("[wifi] %u reseau(x) configure(s), connexion geree par la tache reseau\n",
                 (unsigned)configures);
#endif

    // Cœur 1 (APP_CPU), comme loopTask par défaut sur Arduino-ESP32 — la pile
    // dédiée de 16 Ko est la partie qui compte ici, pas l'affinité de cœur.
    // BLE et pilote WiFi sont initialisés, le tas est encore propre : c'est le
    // moment de mettre de côté la mémoire du TLS (voir reserveTlsMemory()).
    reserveTlsMemory();
    logMemory("démarrage, réserve TLS constituée");

    xTaskCreatePinnedToCore(syncTask, "sync_task", 16384, nullptr, 1, nullptr, 1);
}

void loop()
{
    // Toujours en premier, et avant le filtre d'état d'usine : la console est
    // la seule voie de mise en service, elle ne doit dépendre de rien.
    handleProvisioningConsole();
    // Avant le filtre d'état d'usine : c'est justement là que le point d'accès
    // sert le plus.
    superviseConfigAp();

    if (!g_provisioned)
    {
        announceFactoryState();
        delay(50);
        return;
    }

    processPendingBleScan();
    superviseBle();

#if !defined(BORNE_TCALL)
    // T-Call : connexion et heure gérées dans syncTask (superviseGsm()), la
    // seule tâche autorisée à parler au modem.
    static bool wasConnected = false;
    bool isConnected = WiFi.status() == WL_CONNECTED;
    if (isConnected && !wasConnected)
        onWifiConnected();
    wasConnected = isConnected;
#endif

    // La synchro périodique tourne dans sa propre tâche (syncTask, voir
    // setup()) — pile dédiée assez grande pour la poignée de main TLS.

    delay(10);

    // Réaffiche l'adresse BLE dès le premier tour de loop() puis toutes les 3s
    // (à saisir dans le backoffice, Appareils & points d'accès > Bornes WiFi,
    // champ BSSID) : le port série "hoquette" parfois juste après le boot et
    // fait rater l'unique ligne imprimée au démarrage. Serial direct : déjà
    // remontée une fois au backoffice par setupBle(), inutile d'y noyer le
    // moniteur à distance sous une ligne identique toutes les 3 s.
    static uint32_t lastBleAddrPrint = 0;
    static bool bleAddrPrintedOnce = false;
    if (!bleAddrPrintedOnce || millis() - lastBleAddrPrint > 3000)
    {
        bleAddrPrintedOnce = true;
        lastBleAddrPrint = millis();
        Serial.print("[ble] adresse=");
        Serial.println(g_ble_address);
    }
}