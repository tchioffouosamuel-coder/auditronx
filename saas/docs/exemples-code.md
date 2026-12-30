# Exemples de code d'intégration

Les trois exemples réalisent le même scénario : se connecter, puis lire la
liste de classes de l'établissement `LTM`. Pensez à toujours envoyer **à la
fois** `Authorization: Bearer <token>` et `X-Tenant`.

## curl

```bash
BASE="https://api.auditronx.com/api"
TENANT="LTM"

# 1) Connexion → token
TOKEN=$(curl -s -X POST "$BASE/login" \
  -H "X-Tenant: $TENANT" \
  -H "Content-Type: application/json" \
  -H "Accept: application/json" \
  -d '{"identifier":"direction@ltm.cm","password":"secret"}' \
  | sed -n 's/.*"token":"\([^"]*\)".*/\1/p')

# 2) Appel authentifié
curl -s "$BASE/classes" \
  -H "X-Tenant: $TENANT" \
  -H "Authorization: Bearer $TOKEN" \
  -H "Accept: application/json"
```

## JavaScript (fetch)

```js
const BASE = "https://api.auditronx.com/api";
const TENANT = "LTM";

async function auditron(path, { token, method = "GET", body } = {}) {
  const headers = {
    "X-Tenant": TENANT,
    Accept: "application/json",
  };
  if (token) headers.Authorization = `Bearer ${token}`;
  if (body) headers["Content-Type"] = "application/json";

  const res = await fetch(`${BASE}${path}`, {
    method,
    headers,
    body: body ? JSON.stringify(body) : undefined,
  });

  if (!res.ok) {
    const err = await res.json().catch(() => ({}));
    throw new Error(err.message || `HTTP ${res.status}`);
  }
  return res.json();
}

const { token } = await auditron("/login", {
  method: "POST",
  body: { identifier: "direction@ltm.cm", password: "secret" },
});

const classes = await auditron("/classes", { token });
console.log(classes.data);
```

## PHP

```php
<?php

$base   = 'https://api.auditronx.com/api';
$tenant = 'LTM';

function auditron(string $base, string $tenant, string $path, array $opts = []): array
{
    $headers = [
        'X-Tenant: ' . $tenant,
        'Accept: application/json',
    ];
    if (!empty($opts['token'])) {
        $headers[] = 'Authorization: Bearer ' . $opts['token'];
    }

    $ch = curl_init($base . $path);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CUSTOMREQUEST  => $opts['method'] ?? 'GET',
    ]);

    if (!empty($opts['body'])) {
        $headers[] = 'Content-Type: application/json';
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($opts['body']));
    }
    curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);

    $raw    = curl_exec($ch);
    $status = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    $data = json_decode($raw, true) ?? [];
    if ($status >= 400) {
        throw new RuntimeException($data['message'] ?? "HTTP {$status}");
    }
    return $data;
}

$login = auditron($base, $tenant, '/login', [
    'method' => 'POST',
    'body'   => ['identifier' => 'direction@ltm.cm', 'password' => 'secret'],
]);

$classes = auditron($base, $tenant, '/classes', ['token' => $login['token']]);
print_r($classes['data']);
```

## Bonnes pratiques

- **Ne journalisez jamais le token en clair.** Stockez-le en variable
  d'environnement / coffre de secrets.
- Réutilisez le token entre appels ; n'appelez `POST /api/login` qu'au besoin.
- Gérez le **401** (token invalide/révoqué) en reconnectant, et le **402 /
  `etablissement_inconnu`** en vérifiant le code établissement.
- Un token est lié à son établissement : conservez une paire (tenant, token)
  par établissement intégré.
