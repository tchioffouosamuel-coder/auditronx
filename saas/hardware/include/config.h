#pragma once

// ---- Nom BLE annoncé, auquel le téléphone de l'enseignant se connecte ----
// Cosmétique : l'app mobile découvre la borne par BLE_SERVICE_UUID, pas par
// ce nom (voir mobile/lib/services/ble_service.dart) — utile surtout pour
// distinguer plusieurs bornes au moniteur série.
//
// Ce n'est plus que la valeur par défaut : le nom réel est celui enregistré
// en NVS (`set label ...`, voir « Identité de la borne » plus bas), pour que
// le même binaire puisse servir des bornes portant des noms différents.
inline constexpr char BLE_DEFAULT_LABEL[] = "AUDITRON-BORNE";

// UUIDs du service/caractéristiques BLE — DOIVENT correspondre exactement à
// ceux déclarés côté app mobile (mobile/lib/services/ble_service.dart), donc
// identiques à esp32_borne/include/config.h.
inline constexpr char BLE_SERVICE_UUID[] = "b3a1a100-2c33-4e6f-9a1e-5f6a2e6c2b01";
inline constexpr char BLE_CHAR_SCAN_UUID[] = "b3a1a101-2c33-4e6f-9a1e-5f6a2e6c2b01";   // écriture : requête du téléphone
inline constexpr char BLE_CHAR_RESULT_UUID[] = "b3a1a102-2c33-4e6f-9a1e-5f6a2e6c2b01"; // lecture/notify : réponse de la borne

// ---- WiFi du modem/routeur qui fournit l'accès internet ----
// Uniquement en client (WIFI_STA) : le téléphone parle en BLE, pas en WiFi
// local. Le SSID et le mot de passe ne sont plus ici mais en NVS, avec le
// reste de l'identité de la borne (voir « Identité de la borne » plus bas).
//
// Puissance d'émission WiFi. Au maximum par défaut (19,5 dBm), chaque
// émission tire un pic de courant que l'alimentation de ce banc ne tient
// pas : la tension chute et la borne panique au moment de joindre le modem
// (exceptions aléatoires, voir setup() dans main.cpp). Portée réduite en
// contrepartie : à remonter (WIFI_POWER_11dBm, WIFI_POWER_15dBm...) une fois
// l'alimentation fiabilisée ou si le modem est loin.
inline constexpr wifi_power_t STA_TX_POWER = WIFI_POWER_8_5dBm;
// Limite de sécurité de la file. La carte SD permet de conserver beaucoup
// plus de scans hors ligne ; LittleFS conserve une limite basse lorsqu'elle
// sert de secours.
inline constexpr size_t MAX_QUEUE_SIZE_SD = 2000;
inline constexpr size_t MAX_QUEUE_SIZE_LITTLEFS = 70;

// ---- Protocole photo BLE (§anti-procuration) ----
// `scanChar` reçoit désormais plusieurs écritures GATT préfixées d'un octet
// de tag — DOIT correspondre exactement à mobile/lib/services/ble_service.dart.
// 0x01 = chunk photo (JPEG brut, pas de base64 : encoder avant l'envoi
// gonflerait le volume transmis sur l'air d'environ 33% pour rien — la borne
// encode elle-même juste avant l'injection dans le paquet JSON, comme
// esp32_borne/ le fait déjà pour sa propre caméra). 0x03 = chunk JSON
// intermédiaire (le JSON final peut lui aussi dépasser un seul chunk : un MTU
// négocié bas — 255o constaté sur un Itel bas de gamme, chipset MediaTek/
// Unisoc — peut être trop court pour un JSON avec un long token/qr_code).
// 0x02 = dernier morceau du JSON (chunk final, éventuellement vide si le JSON
// tenait dans une seule écriture — comportement historique) : à sa réception,
// la borne assemble le JSON complet et associe les chunks photo déjà reçus à
// ce scan avant de répondre.
inline constexpr uint8_t BLE_TAG_PHOTO_CHUNK = 0x01;
inline constexpr uint8_t BLE_TAG_SCAN_FINAL = 0x02;
inline constexpr uint8_t BLE_TAG_JSON_CHUNK = 0x03;

// Plafond du JSON brut accumulé par chunks avant le tag final : bien au-delà
// d'un scan normal (qr_code/token/motif tiennent large sous 1 Ko), protection
// contre un buffer non borné en cas de bug/version incompatible de l'app.
inline constexpr size_t MAX_JSON_CHUNK_BYTES = 4 * 1024;

// Plafond du selfie brut (avant base64) accepté par scan. Le téléphone vise
// ~160x120 JPEG qualité ~20 (quelques Ko) — ce plafond n'est qu'une
// protection contre un buffer non borné côté borne en cas de bug/version
// incompatible de l'app, pas un objectif de taille normal.
inline constexpr size_t MAX_PHOTO_BYTES = 24 * 1024;

// Fichier où la file est persistée (survit à une coupure secteur : tant qu'un
// paquet n'a pas été confirmé par l'API, il reste sur la borne). La carte
// micro-SD est utilisée si elle est détectée ; LittleFS sert de secours.
inline constexpr char QUEUE_FILE[] = "/queue.jsonl";

#if defined(BORNE_TCALL)
// T-Call : GPIO 23 (alimentation du modem) et GPIO 5 (reset du modem) sont
// pris par le SIM800L, les broches VSPI usuelles ne sont donc pas libres.
// MOSI et CS passent sur 32/33, sorties sur les connecteurs de la carte.
inline constexpr uint8_t SD_SCK_GPIO = 18;
inline constexpr uint8_t SD_MISO_GPIO = 19;
inline constexpr uint8_t SD_MOSI_GPIO = 32;
inline constexpr uint8_t SD_CS_GPIO = 33;
#else
// Lecteur micro-SD SPI pour ESP32 DevKit classique. Adapter ces broches au
// module SD utilisé ; ce sont les broches VSPI usuelles (SCK/MISO/MOSI/CS).
inline constexpr uint8_t SD_SCK_GPIO = 18;
inline constexpr uint8_t SD_MISO_GPIO = 19;
inline constexpr uint8_t SD_MOSI_GPIO = 23;
inline constexpr uint8_t SD_CS_GPIO = 5;
#endif
inline constexpr uint32_t SD_SPI_FREQUENCY_HZ = 10000000;

// Carte qui ne répond plus en service : la file bascule sur LittleFS, et le
// montage est retenté à cette cadence (voir superviseStorage() dans main.cpp).
inline constexpr uint32_t SD_RETRY_INTERVAL_MS = 30000;

// Durée maximale d'une connexion BLE sans pointage en attente. Un pointage
// complet prend moins de 30 s côté app (connexion 8 s + réponse 15 s) ;
// au-delà, le téléphone est déconnecté pour rendre la borne visible aux
// autres (une seule connexion à la fois, voir superviseBle() dans main.cpp).
inline constexpr uint32_t BLE_MAX_CONNECTION_MS = 60000;

// Buzzer actif : bip court à la réception complète d'un scan BLE.
inline constexpr uint8_t BUZZER_GPIO = 25;

// ---- API distante ----
// URL unique, identique pour toutes les bornes de tous les établissements
// abonnés : un seul firmware, et plus une variante par client à recompiler.
inline constexpr char API_BASE_URL[] = "https://api.auditronx.com";
inline constexpr char API_RELAY_SYNC_PATH[] = "/api/relay/sync";
inline constexpr char API_RELAY_HEARTBEAT_PATH[] = "/api/relay/heartbeat";
inline constexpr char API_RELAY_WIFI_CONFIG_PATH[] = "/api/relay/wifi-config";

inline constexpr char TENANT_HEADER[] = "X-Tenant";

// ===========================================================================
// Identité de la borne — EN NVS, PLUS DANS LE BINAIRE
// ===========================================================================
//
// Quatre valeurs sont propres à chaque borne :
//
//   tenant   code de l'établissement, envoyé dans l'en-tête `X-Tenant` : il
//            désigne la base où les pointages sont écrits ;
//   token    token Sanctum du device `relay_gateway`, obtenu une fois via
//            POST /api/devices/provision-relay — chaque borne a le sien,
//            puisque chaque device relais est identifié individuellement ;
//   WiFi     jusqu'à cinq paires SSID/mot de passe du site ;
//   label    nom BLE annoncé (cosmétique).
//
// Elles vivaient ici, donc dans le binaire. Conséquence : un `.bin` ne
// servait qu'à UNE borne — c'est écrit noir sur blanc dans la migration
// `firmwares` côté API (« le même .bin ne peut donc pas servir à deux
// bornes ») — il fallait une compilation et un téléversement par borne, et un
// binaire activé sur la mauvaise ligne du backoffice repointait
// silencieusement une borne vers la base d'un autre établissement, après
// scellement du boîtier et à distance.
//
// Lues en NVS, la même image sert toute la flotte, de tous les
// établissements. La mise en service se fait au moniteur série :
//
//     set tenant LTM
//     set token 167|xxxxxxxx…
//     set ssid Mon Reseau
//     set wifi motdepasse
//     set ssid2 Reseau Secours
//     set wifi2 motdepasse2
//     set label AUDITRON-BORNE-02
//     show
//     reboot
//
// Tant que tenant, token et au moins un SSID ne sont pas renseignés, la borne
// reste en « état d'usine » : ni BLE ni réseau, et elle le dit sur le port
// série. Les commandes `ssid`/`wifi` configurent le premier réseau ; `ssid2`
// à `ssid5` et `wifi2` à `wifi5` configurent les réseaux de secours.
// Une borne muette se remarque et se répare ; une borne qui écrit dans la
// mauvaise base, non.
//
// `clear wifi<N>` retire un réseau ; `clear` efface l'identité (à faire avant
// de déplacer une borne d'un établissement à un autre), `help` liste les
// commandes.

inline constexpr char NVS_IDENTITY_NAMESPACE[] = "borne";
inline constexpr char NVS_KEY_TENANT[] = "tenant";
inline constexpr char NVS_KEY_TOKEN[] = "token";
inline constexpr char NVS_KEY_LABEL[] = "label";
inline constexpr size_t WIFI_NETWORK_COUNT = 5;
inline constexpr const char *NVS_WIFI_SSID_KEYS[WIFI_NETWORK_COUNT] = {
    "ssid", "ssid2", "ssid3", "ssid4", "ssid5"};
inline constexpr const char *NVS_WIFI_PASSWORD_KEYS[WIFI_NETWORK_COUNT] = {
    "wifipass", "wifipass2", "wifipass3", "wifipass4", "wifipass5"};

// Cadence du rappel imprimé sur le port série en état d'usine.
inline constexpr uint32_t PROVISION_PROMPT_INTERVAL_MS = 15000;

// ---- Point d'accès de configuration (app mobile, espace admin) ----
//
// La borne ouvre son propre réseau WiFi, auquel le téléphone de
// l'administrateur se connecte pour lire et écrire l'identité sans ouvrir le
// boîtier ni brancher d'ordinateur. L'API locale est servie sur
// http://192.168.4.1 (adresse par défaut du mode AP de l'ESP32).
inline constexpr char AP_SSID[] = "Borne Auditron";
inline constexpr char AP_PASSWORD[] = "1234567890";

/*
  Le point d'accès n'est PAS ouvert en permanence.

  Il l'est pendant cette fenêtre après chaque mise sous tension, puis se
  referme seul. La raison est une limite qu'il faut assumer : la borne n'a
  aucun moyen de savoir si le téléphone qui lui parle appartient à la
  direction de l'école ou à l'éditeur — elle est hors ligne sur son propre
  réseau, elle ne peut vérifier aucun compte. Le partage des droits vit dans
  l'application, pas ici.

  Fermer le point d'accès après quelques minutes ramène donc l'autorisation à
  ce que la borne peut réellement constater : la présence physique de
  quelqu'un qui vient de la mettre sous tension. À portée WiFi un jour
  quelconque, il n'y a plus rien à joindre.

  En état d'usine, en revanche, il reste ouvert sans limite : la borne n'est
  pas en service, et c'est précisément le moment où on a besoin d'elle.
*/
inline constexpr uint32_t AP_WINDOW_MS = 10UL * 60UL * 1000UL;

// ---- Graines de transition (laisser vides sur un binaire neuf) ----
//
// Écrites en NVS au premier démarrage, et UNIQUEMENT si la NVS est vide :
// jamais par-dessus une borne déjà provisionnée, sans quoi un OTA
// repointerait la flotte sur l'établissement de la graine.
//
// Elles n'existent que pour la bascule des bornes déjà scellées. Celles-ci
// tournent avec une identité compilée : leur livrer directement un binaire
// neutre les rendrait muettes et imposerait une visite sur site (le rollback
// automatique du bootloader n'est pas activé dans ce build, voir
// platformio.ini — rien ne les ramènerait au firmware précédent). Le passage
// se fait donc en deux temps :
//
//   1. une dernière compilation par borne, graines renseignées : au premier
//      démarrage la borne recopie son identité en NVS et continue de tourner ;
//   2. à partir de la version suivante, graines vides : un seul binaire
//      neutre pour toute la flotte, les bornes ayant déjà leur NVS.
//
// Une fois la flotte passée, ces quatre constantes peuvent disparaître.
inline constexpr char PROVISION_SEED_TENANT[] = "";
inline constexpr char PROVISION_SEED_TOKEN[] = "";
inline constexpr char PROVISION_SEED_SSID[] = "";
inline constexpr char PROVISION_SEED_WIFI_PASSWORD[] = "";

// Plus de capacité fixe de document JSON par paquet : les documents sont
// dimensionnés sur le contenu réel et le selfie est écrit dans la file par
// blocs, sans passer par un document (voir processScan/appendToQueue dans
// main.cpp). L'ancien bloc fixe de 20 Ko d'un seul tenant n'était plus
// allouable dès que BLE et TLS avaient morcelé le tas.

// Cadence de synchro : toutes les 3 s tant que la file n'est pas vide, un
// paquet par requête (la négociation TLS consomme déjà l'essentiel de la RAM
// libre sur cet ESP32 sans PSRAM) mais plusieurs requêtes par connexion (voir
// API_BURST_MAX_* ci-dessous). File vide : simple lecture de la file, aucune
// connexion réseau. Après un échec (pas d'internet, API injoignable), la
// tentative suivante attend SYNC_RETRY_INTERVAL_MS.
inline constexpr uint32_t SYNC_INTERVAL_MS = 3000;
// Bornes d'une connexion gardée ouverte pour vider la file (voir ApiSession
// dans main.cpp) : au-delà, elle est fermée et la suite attend le cycle
// suivant — le temps de rendre la mémoire du TLS et la publicité BLE.
inline constexpr unsigned API_BURST_MAX_PACKETS = 10;
#if defined(BORNE_TCALL)
// GPRS : quelques Ko/s et une poignée de main TLS de 5 à 15 s. Une rafale
// plus longue amortit mieux chaque connexion ouverte.
inline constexpr uint32_t API_BURST_MAX_MS = 45000;
#else
inline constexpr uint32_t API_BURST_MAX_MS = 15000;
#endif
inline constexpr uint32_t SYNC_RETRY_INTERVAL_MS = 5000;
#if defined(BORNE_TCALL)
// Chaque heartbeat coûte une poignée de main TLS complète (~6 Ko de data
// mobile) : 90 s reste sous le seuil « en ligne » du backoffice (2 min, voir
// borneEnLigne() dans web/src/pages/AppareilsPage.jsx) en divisant par trois
// la consommation par rapport aux 30 s de la version WiFi. Les journaux en
// attente partent sur la même connexion (voir sendRelayHeartbeat()).
inline constexpr uint32_t RELAY_HEARTBEAT_INTERVAL_MS = 90000;
#else
inline constexpr uint32_t RELAY_HEARTBEAT_INTERVAL_MS = 30000;
#endif
// API injoignable (connexion impossible, pas une réponse d'erreur) : l'attente
// double à chaque échec consécutif, de SYNC_RETRY_INTERVAL_MS jusqu'à ce
// plafond, et vaut pour tous les appels à l'API (synchro, journaux, OTA).
inline constexpr uint32_t API_RETRY_MAX_INTERVAL_MS = 60000;

// Auto-test de connectivité lancé quand l'API ne répond pas (voir
// diagnoseConnectivity() dans main.cpp) : au premier échec, puis au plus
// toutes les NET_DIAG_INTERVAL_MS tant que les échecs durent.
inline constexpr char NET_DIAG_HTTPS_URL[] = "https://www.google.com/generate_204";
// Page volumineuse servie SANS TLS (~80 Ko) : teste la réception de trames pleines.
inline constexpr char NET_DIAG_HTTP_LARGE_URL[] = "http://www.google.com/";
inline constexpr size_t NET_DIAG_LARGE_BYTES = 20000;
inline constexpr uint32_t NET_DIAG_INTERVAL_MS = 10UL * 60UL * 1000UL;
// Délai de l'ouverture TCP seule vers l'API (voir diagnoseApiRoute()) : bien
// plus long que HTTPS_CONNECT_TIMEOUT_MS, pour laisser passer les
// retransmissions.
inline constexpr int32_t NET_DIAG_TCP_TIMEOUT_MS = 20000;

// ---- Délais des connexions HTTPS vers l'API ----
// Courts à dessein : une tentative qui n'aboutit pas doit libérer vite la
// tâche de synchro pour réessayer (SYNC_RETRY_INTERVAL_MS), au lieu de la
// bloquer 120 s (délai de poignée de main par défaut du core).
#if defined(BORNE_TCALL)
// GPRS : ouverture TCP par le modem (AT+CIPSTART) et poignée de main TLS
// bien plus lentes qu'en WiFi. Les délais WiFi feraient échouer des
// connexions qui auraient abouti.
inline constexpr int32_t HTTPS_CONNECT_TIMEOUT_MS = 30000;
inline constexpr unsigned long HTTPS_HANDSHAKE_TIMEOUT_S = 45;
#else
inline constexpr int32_t HTTPS_CONNECT_TIMEOUT_MS = 8000;
inline constexpr unsigned long HTTPS_HANDSHAKE_TIMEOUT_S = 20;
#endif

// ---- Mémoire réservée au TLS (voir reserveTlsMemory() dans main.cpp) ----
// Deux tampons d'enregistrement mbedTLS de ~16,7 Ko + la poignée de main.
inline constexpr size_t TLS_RESERVE_BLOCK_SIZES[] = {17 * 1024, 17 * 1024, 10 * 1024};
// Échecs TLS consécutifs "faute de mémoire" avant un redémarrage de secours.
inline constexpr uint8_t TLS_MEMORY_FAILURES_BEFORE_RESTART = 6;
// Cadence de la ligne de suivi "[mem] ..." (moniteur série et backoffice).
inline constexpr uint32_t MEMORY_LOG_INTERVAL_MS = 10UL * 60UL * 1000UL;

// ---- Moniteur série à distance (backoffice > Moniteur des bornes) ----
// Chaque ligne imprimée sur le port série est aussi gardée dans un tampon RAM
// et poussée vers POST /api/relay/logs. Sans internet, les lignes les plus
// anciennes sont écrasées au-delà de LOG_BUFFER_MAX_LINES : diagnostic
// uniquement, rien de critique n'y transite (contrairement à la file de scans).
inline constexpr bool REMOTE_LOG_ENABLED = true;
inline constexpr char API_RELAY_LOGS_PATH[] = "/api/relay/logs";
// 10 s : chaque envoi ouvre puis ferme une connexion TLS (plus de keep-alive,
// pour rendre la mémoire aux scans) — inutile d'en ouvrir une toutes les 5 s.
#if defined(BORNE_TCALL)
// GPRS : les journaux partent surtout avec le heartbeat et la synchro (même
// connexion) ; cette cadence propre n'est qu'un filet de sécurité.
inline constexpr uint32_t LOG_FLUSH_INTERVAL_MS = 5UL * 60UL * 1000UL;
#else
inline constexpr uint32_t LOG_FLUSH_INTERVAL_MS = 10000;
#endif
inline constexpr uint32_t LOG_RETRY_INTERVAL_MS = 30000;
inline constexpr size_t LOG_BUFFER_MAX_LINES = 80;
inline constexpr size_t LOG_LINE_MAX_LEN = 240;
inline constexpr size_t LOG_BATCH_MAX_LINES = 30;

inline constexpr char NTP_SERVER[] = "pool.ntp.org";

// ---- Mises à jour OTA (backoffice > Mises à jour firmware) ----
// Version de CE binaire, au format x.y.z. À incrémenter avant chaque build
// destiné à l'OTA et à saisir à l'identique dans le backoffice lors de
// l'upload : la borne flashe dès que la version active côté serveur diffère
// de celle-ci (activer une version plus ancienne fait donc un rollback).
inline constexpr char FIRMWARE_VERSION[] = "1.1.4";
inline constexpr char API_RELAY_FIRMWARE_MANIFEST_PATH[] = "/api/relay/firmware/manifest";
// Cadence de vérification du manifest (en plus d'une vérification dès la
// première connexion WiFi). Pas de canal push ici, contrairement au MQTT de
// campuspass : c'est le délai max entre l'activation et la mise à jour.
#if defined(BORNE_TCALL)
inline constexpr uint32_t OTA_CHECK_INTERVAL_MS = 30UL * 60UL * 1000UL;
#else
inline constexpr uint32_t OTA_CHECK_INTERVAL_MS = 10UL * 60UL * 1000UL;
#endif
inline constexpr uint32_t WIFI_CONFIG_CHECK_INTERVAL_MS = 5UL * 60UL * 1000UL;
inline constexpr uint32_t OTA_CONNECT_TIMEOUT_MS = 6000;
// Timeout d'INACTIVITÉ du téléchargement (le chrono repart à chaque paquet
// reçu), pas un timeout global : un lien lent mais vivant va au bout.
#if defined(BORNE_TCALL)
// GPRS : le SIM800 livre les données par paquets espacés (AT+CIPRXGET).
inline constexpr uint32_t OTA_STALL_TIMEOUT_MS = 45000;
#else
inline constexpr uint32_t OTA_STALL_TIMEOUT_MS = 15000;
#endif

// ---- Variante matérielle du binaire ----
// Gravée dans l'image (FIRMWARE_VARIANT_MARKER) et contrôlée pendant chaque
// téléchargement OTA (voir VariantScanner dans main.cpp) : une borne refuse
// un binaire compilé pour une autre carte. Sans ce contrôle, activer le .bin
// DevKit sur une borne T-Call (ou l'inverse) la rendrait muette — mauvais
// transport réseau — sans retour possible à distance (pas de rollback
// automatique du bootloader). Une image sans marqueur est une image DevKit
// antérieure à ce contrôle.
#if defined(BORNE_TCALL)
#define AUDITRON_FIRMWARE_VARIANT "tcall-sim800l"
#else
#define AUDITRON_FIRMWARE_VARIANT "devkit"
#endif
inline constexpr char FIRMWARE_VARIANT[] = AUDITRON_FIRMWARE_VARIANT;
inline constexpr char FIRMWARE_VARIANT_LEGACY[] = "devkit";
inline constexpr char FIRMWARE_VARIANT_MARKER[] = "AUDITRON-FW-VARIANT=" AUDITRON_FIRMWARE_VARIANT ";";
inline constexpr size_t FIRMWARE_VARIANT_PREFIX_LEN = sizeof("AUDITRON-FW-VARIANT=") - 1;

#if defined(BORNE_TCALL)
// ===========================================================================
// LilyGO TTGO T-Call V1.3 (ESP32-WROVER-B + SIM800L) : accès internet par le
// modem GPRS de la carte, sans WiFi
// ===========================================================================
//
// Le WiFi de l'ESP32 ne sert plus qu'au point d'accès de configuration
// (fenêtre AP_WINDOW_MS après la mise sous tension). Pointages, journaux,
// heartbeat et OTA passent par le SIM800L : TCP ouvert par le modem
// (TinyGSM), TLS fait par l'ESP32 (SSLClient/mbedTLS). Le TLS intégré au
// SIM800 n'est pas utilisable : TLS 1.0 seulement, refusé par l'API.
//
// Le SIM800L est un modem 2G (GSM/GPRS) : la SIM et l'opérateur doivent
// encore offrir la 2G sur le site.

// Broches du SIM800L câblées sur la carte T-Call V1.3 (non modifiables).
inline constexpr uint8_t MODEM_PWKEY_GPIO = 4;
inline constexpr uint8_t MODEM_RST_GPIO = 5;
inline constexpr uint8_t MODEM_POWER_ON_GPIO = 23;
inline constexpr uint8_t MODEM_TX_GPIO = 27;
inline constexpr uint8_t MODEM_RX_GPIO = 26;
inline constexpr uint32_t MODEM_BAUD = 115200;

// Gestionnaire d'alimentation IP5306 (I2C) : sans « keep on », il coupe le
// boost 5 V quand le courant tiré semble trop faible pour une charge — le
// modem s'éteint alors entre deux émissions.
inline constexpr uint8_t IP5306_SDA_GPIO = 21;
inline constexpr uint8_t IP5306_SCL_GPIO = 22;
inline constexpr uint8_t IP5306_I2C_ADDR = 0x75;
inline constexpr uint8_t IP5306_REG_SYS_CTL0 = 0x00;
inline constexpr uint8_t IP5306_BOOST_KEEP_ON = 0x37;

// Identité réseau, en NVS avec le reste (voir « Identité de la borne ») :
//
//     set apn internet        APN de l'opérateur (obligatoire)
//     set apnuser ...         identifiant APN (souvent vide)
//     set apnpass ...         mot de passe APN (souvent vide)
//     set pin 1234            code PIN de la SIM (vide si désactivé)
//
// Tenant, token et APN sont requis ; les réseaux WiFi ne le sont plus.
inline constexpr char NVS_KEY_APN[] = "apn";
inline constexpr char NVS_KEY_APN_USER[] = "apnuser";
inline constexpr char NVS_KEY_APN_PASS[] = "apnpass";
inline constexpr char NVS_KEY_SIM_PIN[] = "simpin";
inline constexpr char PROVISION_SEED_APN[] = "";

// Attente d'enregistrement sur le réseau GSM à chaque tentative.
inline constexpr uint32_t GSM_NETWORK_WAIT_MS = 60000;
// Intervalle minimal entre deux tentatives de connexion GPRS.
inline constexpr uint32_t GSM_CONNECT_RETRY_MS = 15000;
// Tentatives GPRS ratées d'affilée avant un redémarrage complet du modem
// (coupure de son alimentation) : un SIM800 bloqué ne répond plus aux AT.
inline constexpr uint8_t GSM_FAILURES_BEFORE_MODEM_RESET = 4;
// Contrôle de l'état GPRS (AT+CGATT? / AT+CIFSR) au plus à cette cadence.
inline constexpr uint32_t GSM_STATUS_POLL_MS = 15000;
#endif