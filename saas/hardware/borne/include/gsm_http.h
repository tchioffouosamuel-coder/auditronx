#pragma once

/*
 * Client HTTP/1.1 minimal sur un `Client` Arduino générique.
 *
 * Pourquoi pas HTTPClient d'arduino-esp32 : il n'accepte qu'un WiFiClient,
 * alors que la variante T-Call parle à l'API à travers SSLClient posé sur un
 * TinyGsmClient (socket ouvert par le SIM800L). Cette classe reprend
 * exactement le sous-ensemble de l'API de HTTPClient dont main.cpp se sert
 * (begin, addHeader, setTimeout, setReuse, GET, POST, getString,
 * getStreamPtr, connected, end) : les fonctions d'appel à l'API restent
 * identiques d'une variante à l'autre (voir ApiHttpClient dans main.cpp).
 *
 * Gère Content-Length, Transfer-Encoding: chunked et Connection: close, ce
 * que renvoie un Laravel derrière nginx/LiteSpeed. Pas de redirections, pas
 * de compression (Accept-Encoding: identity) : l'API n'en a pas besoin.
 */

#include <Arduino.h>
#include <Client.h>
#include <algorithm>

// Codes d'erreur alignés sur ceux de HTTPClient (HTTPC_ERROR_*) : noteTlsResult()
// et les journaux les interprètent de la même façon.
inline constexpr int GSM_HTTP_ERROR_CONNECTION_REFUSED = -1;
inline constexpr int GSM_HTTP_ERROR_SEND_HEADER_FAILED = -2;
inline constexpr int GSM_HTTP_ERROR_SEND_PAYLOAD_FAILED = -3;
inline constexpr int GSM_HTTP_ERROR_NOT_CONNECTED = -4;
inline constexpr int GSM_HTTP_ERROR_CONNECTION_LOST = -5;
inline constexpr int GSM_HTTP_ERROR_NO_HTTP_SERVER = -7;
inline constexpr int GSM_HTTP_ERROR_READ_TIMEOUT = -11;

class GsmHttpClient
{
public:
    /** Corps de la réponse, dé-chunké et borné : ce que getStreamPtr() expose. */
    class BodyStream : public Stream
    {
    public:
        explicit BodyStream(GsmHttpClient &owner) : _owner(owner) {}

        int available() override
        {
            if (_owner._bodyDone || !_owner._client)
                return 0;
            if (_owner._chunked && _owner._chunkRemaining == 0)
            {
                // Taille du prochain bloc pas encore lue : on ne sait pas
                // encore s'il reste quelque chose, read() le dira.
                return _owner._client->available() > 0 ? 1 : 0;
            }
            const int raw = _owner._client->available();
            if (raw <= 0)
                return 0;
            return (int)std::min<int64_t>(raw, _owner.remainingInSegment());
        }

        int read() override
        {
            uint8_t c;
            return _owner.readBody(&c, 1) == 1 ? c : -1;
        }

        int peek() override
        {
            return -1; // jamais utilisé par main.cpp
        }

        size_t readBytes(char *buffer, size_t length) override
        {
            return _owner.readBody(reinterpret_cast<uint8_t *>(buffer), length);
        }

        size_t write(uint8_t) override
        {
            return 0;
        }

    private:
        GsmHttpClient &_owner;
    };

    GsmHttpClient() : _body(*this) {}
    ~GsmHttpClient()
    {
        // Comme HTTPClient : la connexion ne survit pas à l'objet. La
        // réutilisation (setReuse) ne vaut que d'une requête à l'autre d'une
        // même instance (voir ApiSession dans main.cpp).
        closeConnection();
    }
    GsmHttpClient(const GsmHttpClient &) = delete;
    GsmHttpClient &operator=(const GsmHttpClient &) = delete;

    bool begin(Client &client, const String &url)
    {
        resetRequest();

        String rest = url;
        uint16_t port;
        if (rest.startsWith("https://"))
        {
            rest.remove(0, 8);
            port = 443;
        }
        else if (rest.startsWith("http://"))
        {
            rest.remove(0, 7);
            port = 80;
        }
        else
        {
            return false;
        }

        const int slash = rest.indexOf('/');
        String host = slash < 0 ? rest : rest.substring(0, slash);
        const String path = slash < 0 ? String("/") : rest.substring(slash);
        const int colon = host.indexOf(':');
        if (colon >= 0)
        {
            port = (uint16_t)host.substring(colon + 1).toInt();
            host.remove(colon);
        }

        // Connexion gardée ouverte réutilisable seulement vers le même serveur.
        if (_client && (_client != &client || _host != host || _port != port))
            closeConnection();

        _client = &client;
        _host = host;
        _port = port;
        _path = path;
        return true;
    }

    // Le délai d'ouverture est celui du transport (TinyGSM : AT+CIPSTART ;
    // SSLClient : setHandshakeTimeout) : conservé pour la compatibilité.
    void setConnectTimeout(int32_t) {}
    void setTimeout(uint16_t timeoutMs) { _timeoutMs = timeoutMs; }
    void setReuse(bool reuse) { _reuse = reuse; }

    void addHeader(const String &name, const String &value)
    {
        _headers += name;
        _headers += ": ";
        _headers += value;
        _headers += "\r\n";
    }

    int GET() { return sendRequest("GET", nullptr, 0); }
    int POST(const uint8_t *payload, size_t size) { return sendRequest("POST", payload, size); }
    int POST(const String &payload) { return POST(reinterpret_cast<const uint8_t *>(payload.c_str()), payload.length()); }

    /** Corps complet de la réponse (lu en entier : la connexion reste propre
     * pour la requête suivante). */
    String getString()
    {
        String out;
        if (_contentLength > 0)
            out.reserve((unsigned)_contentLength);
        uint8_t buf[256];
        for (;;)
        {
            const size_t n = readBody(buf, sizeof(buf));
            if (n == 0)
                break;
            out.concat(reinterpret_cast<const char *>(buf), n);
        }
        return out;
    }

    Stream *getStreamPtr() { return _client ? &_body : nullptr; }
    int getSize() const { return (int)_contentLength; }

    bool connected()
    {
        return _client && (_client->connected() || _client->available() > 0);
    }

    /** Fin de la requête : reste du corps lu (connexion réutilisable), ou
     * connexion fermée si la réutilisation n'est pas possible. */
    void end()
    {
        if (!_client)
            return;
        if (_reuse && _keepAlive && _connectionOpen && _client->connected())
        {
            drainBody();
            if (_bodyDone)
            {
                resetRequest();
                return;
            }
        }
        closeConnection();
        resetRequest();
    }

private:
    friend class BodyStream;

    void resetRequest()
    {
        _headers = "";
        _contentLength = -1;
        _chunked = false;
        _chunkRemaining = 0;
        _bodyDone = true;
        _keepAlive = false;
    }

    void closeConnection()
    {
        if (_client && _connectionOpen)
            _client->stop();
        _connectionOpen = false;
        _bodyDone = true;
    }

    int64_t remainingInSegment() const
    {
        if (_chunked)
            return (int64_t)_chunkRemaining;
        if (_contentLength >= 0)
            return _contentLength - _bodyRead;
        return INT32_MAX; // corps jusqu'à la fermeture
    }

    /** Attend un octet du transport ; -1 à l'expiration du délai ou à la
     * fermeture. Le délai repart à chaque octet reçu. */
    int readRawByte()
    {
        const uint32_t startedAt = millis();
        for (;;)
        {
            if (_client->available() > 0)
            {
                const int c = _client->read();
                if (c >= 0)
                    return c;
            }
            else if (!_client->connected())
            {
                return -1;
            }
            if (millis() - startedAt >= _timeoutMs)
                return -1;
            delay(2);
        }
    }

    bool readLine(String &line)
    {
        line = "";
        for (;;)
        {
            const int c = readRawByte();
            if (c < 0)
                return false;
            if (c == '\n')
            {
                if (line.endsWith("\r"))
                    line.remove(line.length() - 1);
                return true;
            }
            if (line.length() < 1024)
                line += static_cast<char>(c);
        }
    }

    /** Lit jusqu'à `len` octets du corps. 0 : corps terminé (ou délai dépassé,
     * auquel cas la connexion n'est plus réutilisable). */
    size_t readBody(uint8_t *buf, size_t len)
    {
        size_t total = 0;
        while (total < len && !_bodyDone && _client)
        {
            if (_chunked && _chunkRemaining == 0)
            {
                if (_chunkNeedsCrlf)
                {
                    String crlf;
                    if (!readLine(crlf))
                    {
                        failBody();
                        break;
                    }
                    _chunkNeedsCrlf = false;
                }
                String sizeLine;
                if (!readLine(sizeLine))
                {
                    failBody();
                    break;
                }
                const int ext = sizeLine.indexOf(';');
                if (ext >= 0)
                    sizeLine.remove(ext);
                sizeLine.trim();
                _chunkRemaining = strtoul(sizeLine.c_str(), nullptr, 16);
                if (_chunkRemaining == 0)
                {
                    // Dernier bloc : en-têtes de fin éventuels, puis ligne vide.
                    String trailer;
                    while (readLine(trailer) && trailer.length() > 0)
                    {
                    }
                    _bodyDone = true;
                    break;
                }
                continue;
            }

            const int64_t remaining = remainingInSegment();
            if (remaining <= 0)
            {
                _bodyDone = true;
                break;
            }
            const size_t want = (size_t)std::min<int64_t>((int64_t)(len - total), remaining);

            int n = 0;
            const uint32_t startedAt = millis();
            while (n <= 0)
            {
                if (_client->available() > 0)
                {
                    n = _client->read(buf + total, want);
                }
                else if (!_client->connected())
                {
                    break;
                }
                else if (millis() - startedAt >= _timeoutMs)
                {
                    break;
                }
                else
                {
                    delay(2);
                }
            }
            if (n <= 0)
            {
                // Corps sans longueur annoncée : la fermeture en marque la fin.
                if (!_chunked && _contentLength < 0 && !_client->connected())
                    _bodyDone = true;
                else
                    failBody();
                break;
            }

            total += (size_t)n;
            _bodyRead += n;
            if (_chunked)
            {
                _chunkRemaining -= (size_t)n;
                if (_chunkRemaining == 0)
                    _chunkNeedsCrlf = true;
            }
            else if (_contentLength >= 0 && _bodyRead >= _contentLength)
            {
                _bodyDone = true;
            }
        }
        return total;
    }

    void failBody()
    {
        _bodyDone = true;
        _keepAlive = false; // corps incomplet : la connexion est désynchronisée
    }

    void drainBody()
    {
        uint8_t buf[128];
        while (!_bodyDone && readBody(buf, sizeof(buf)) > 0)
        {
        }
    }

    bool writeAll(const uint8_t *data, size_t size)
    {
        // Par blocs : un SIM800 n'accepte pas plus de 1460 octets par
        // AT+CIPSEND (SSLClient découpe déjà, une socket en clair non).
        size_t sent = 0;
        while (sent < size)
        {
            const size_t n = std::min<size_t>(size - sent, 1024);
            const size_t written = _client->write(data + sent, n);
            if (written == 0)
                return false;
            sent += written;
        }
        return true;
    }

    int sendRequest(const char *method, const uint8_t *payload, size_t size)
    {
        if (!_client)
            return GSM_HTTP_ERROR_NOT_CONNECTED;

        if (!(_connectionOpen && _client->connected()))
        {
            if (_connectionOpen)
                _client->stop();
            _connectionOpen = false;
            if (!_client->connect(_host.c_str(), _port))
                return GSM_HTTP_ERROR_CONNECTION_REFUSED;
            _connectionOpen = true;
        }

        // En-têtes en un seul envoi : un enregistrement TLS et un AT+CIPSEND
        // de moins à chaque requête, ce qui compte en GPRS.
        String head;
        head.reserve(192 + _path.length() + _host.length() + _headers.length());
        head += method;
        head += ' ';
        head += _path;
        head += " HTTP/1.1\r\nHost: ";
        head += _host;
        if (_port != 80 && _port != 443)
        {
            head += ':';
            head += String(_port);
        }
        head += "\r\nUser-Agent: AuditronBorne\r\nAccept-Encoding: identity\r\nConnection: ";
        head += _reuse ? "keep-alive" : "close";
        head += "\r\n";
        if (payload || strcmp(method, "POST") == 0)
        {
            head += "Content-Length: ";
            head += String((unsigned)size);
            head += "\r\n";
        }
        head += _headers;
        head += "\r\n";

        if (!writeAll(reinterpret_cast<const uint8_t *>(head.c_str()), head.length()))
        {
            closeConnection();
            return GSM_HTTP_ERROR_SEND_HEADER_FAILED;
        }
        head = String();
        if (payload && size > 0 && !writeAll(payload, size))
        {
            closeConnection();
            return GSM_HTTP_ERROR_SEND_PAYLOAD_FAILED;
        }

        return readResponseHead(method);
    }

    int readResponseHead(const char *method)
    {
        for (;;)
        {
            String statusLine;
            if (!readLine(statusLine))
            {
                const bool lost = !_client->connected();
                closeConnection();
                return lost ? GSM_HTTP_ERROR_CONNECTION_LOST : GSM_HTTP_ERROR_READ_TIMEOUT;
            }
            if (!statusLine.startsWith("HTTP/"))
            {
                closeConnection();
                return GSM_HTTP_ERROR_NO_HTTP_SERVER;
            }
            const int space = statusLine.indexOf(' ');
            const int code = space > 0 ? statusLine.substring(space + 1, space + 4).toInt() : 0;
            if (code <= 0)
            {
                closeConnection();
                return GSM_HTTP_ERROR_NO_HTTP_SERVER;
            }

            _contentLength = -1;
            _chunked = false;
            _keepAlive = statusLine.startsWith("HTTP/1.1");
            String line;
            for (;;)
            {
                if (!readLine(line))
                {
                    closeConnection();
                    return GSM_HTTP_ERROR_CONNECTION_LOST;
                }
                if (line.length() == 0)
                    break;
                const int colon = line.indexOf(':');
                if (colon <= 0)
                    continue;
                String name = line.substring(0, colon);
                String value = line.substring(colon + 1);
                name.trim();
                value.trim();
                if (name.equalsIgnoreCase("Content-Length"))
                    _contentLength = value.toInt();
                else if (name.equalsIgnoreCase("Transfer-Encoding") && value.equalsIgnoreCase("chunked"))
                    _chunked = true;
                else if (name.equalsIgnoreCase("Connection"))
                    _keepAlive = !value.equalsIgnoreCase("close");
            }

            if (code == 100)
                continue; // « 100 Continue » : la vraie réponse suit

            _bodyRead = 0;
            _chunkRemaining = 0;
            _chunkNeedsCrlf = false;
            const bool noBody = code == 204 || code == 304 || (code >= 100 && code < 200) ||
                                strcmp(method, "HEAD") == 0 || (!_chunked && _contentLength == 0);
            _bodyDone = noBody;
            if (_chunked)
                _contentLength = -1;
            // Corps délimité par la fermeture : connexion non réutilisable.
            if (!_chunked && _contentLength < 0 && !noBody)
                _keepAlive = false;
            return code;
        }
    }

    Client *_client = nullptr;
    BodyStream _body;
    String _host;
    String _path;
    String _headers;
    uint16_t _port = 0;
    uint16_t _timeoutMs = 10000;
    bool _reuse = false;
    bool _keepAlive = false;
    bool _connectionOpen = false;
    bool _chunked = false;
    bool _chunkNeedsCrlf = false;
    bool _bodyDone = true;
    int64_t _contentLength = -1;
    int64_t _bodyRead = 0;
    size_t _chunkRemaining = 0;
};
