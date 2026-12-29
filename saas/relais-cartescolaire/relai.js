'use strict'

/**
 * Relais cartescolaire.cm — à faire tourner sur une connexion CAMEROUNAISE.
 *
 * Le serveur Auditron (Hostinger, Europe) ne peut pas joindre cartescolaire.cm :
 * le réseau camerounais laisse tomber les connexions venant de l'IP du
 * datacenter. Ce petit relais, hébergé sur une IP camerounaise, reçoit la
 * requête de recherche d'Auditron et la retransmet à cartescolaire — la
 * connexion vers cartescolaire part alors d'une IP acceptée.
 *
 * Il ne fait QUE transmettre la requête GET et renvoyer la réponse telle quelle
 * (le HTML que l'API Auditron sait déjà analyser). Aucune dépendance : modules
 * Node intégrés seulement.
 *
 * Lancement :
 *   RELAI_CLE=unSecretLongEtAleatoire node relai.js
 *
 * Variables d'environnement :
 *   RELAI_CLE  (obligatoire) segment secret du chemin : le relais ne répond que
 *              sur /<RELAI_CLE>/get-matricule — évite un proxy ouvert à tous.
 *   PORT       (défaut 8787) port d'écoute local.
 *   RELAI_IPS  (optionnel) liste d'IP autorisées séparées par des virgules
 *              (ex. l'IP sortante d'Auditron : 46.17.175.151). Via un tunnel
 *              Cloudflare, l'IP d'origine arrive dans l'en-tête CF-Connecting-IP.
 */

const http = require('http')
const https = require('https')
const { URL } = require('url')

const PORT = Number(process.env.PORT || 8787)
const CLE = (process.env.RELAI_CLE || '').trim()
const CIBLE = 'https://cartescolaire.cm/get-matricule'
const IPS = (process.env.RELAI_IPS || '')
  .split(',')
  .map((s) => s.trim())
  .filter(Boolean)

if (!CLE) {
  console.error('RELAI_CLE manquant : définissez un secret, ex. RELAI_CLE=xxxxx node relai.js')
  process.exit(1)
}

const CHEMIN = `/${CLE}/get-matricule`

const serveur = http.createServer((req, res) => {
  const recue = new URL(req.url, 'http://relais.local')

  if (recue.pathname === '/sante') {
    res.writeHead(200, { 'content-type': 'text/plain' })
    return res.end('ok')
  }

  if (recue.pathname !== CHEMIN) {
    res.writeHead(404, { 'content-type': 'text/plain' })
    return res.end('introuvable')
  }

  if (IPS.length) {
    const ip = String(req.headers['cf-connecting-ip'] || req.socket.remoteAddress || '').replace('::ffff:', '')
    if (!IPS.includes(ip)) {
      res.writeHead(403, { 'content-type': 'text/plain' })
      return res.end('interdit')
    }
  }

  // On transmet la chaîne de requête telle quelle (student_name, school_code,
  // _token) et on rejoue les en-têtes « navigateur » attendus par le registre.
  const cible = new URL(CIBLE)
  cible.search = recue.search

  const amont = https.request(
    cible,
    {
      method: 'GET',
      headers: {
        'User-Agent': 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) Chrome/120.0.0.0 Safari/537.36',
        Accept: 'text/html,application/xhtml+xml',
        Referer: 'https://cartescolaire.cm/',
      },
      timeout: 30000,
    },
    (reponse) => {
      res.writeHead(reponse.statusCode || 502, {
        'content-type': reponse.headers['content-type'] || 'text/html; charset=utf-8',
      })
      // Une coupure du flux amont en cours de transfert ne doit pas crasher le
      // process : on ferme simplement la réponse.
      reponse.on('error', () => res.destroy())
      reponse.pipe(res)
    },
  )

  amont.on('timeout', () => amont.destroy(new Error('timeout cartescolaire')))
  amont.on('error', (e) => {
    // Si rien n'a encore été envoyé, on répond 502 ; sinon les en-têtes sont
    // déjà partis (transfert commencé puis coupé) et on se contente de fermer.
    if (!res.headersSent) {
      res.writeHead(502, { 'content-type': 'text/plain' })
      res.end('erreur relais : ' + e.message)
    } else {
      res.destroy()
    }
  })
  // Si le client se déconnecte (navigation annulée, timeout côté appelant), on
  // abandonne l'appel vers cartescolaire plutôt que de le laisser pendre.
  res.on('close', () => {
    if (!amont.destroyed) amont.destroy()
  })
  amont.end()
})

// Filet de sécurité : aucun imprévu ne doit tuer le relais (il tourne sans
// surveillance). On journalise et on continue.
process.on('uncaughtException', (e) => console.error('Exception non rattrapée :', e && e.message))

serveur.listen(PORT, () => {
  console.log(`Relais cartescolaire à l'écoute sur http://localhost:${PORT}${CHEMIN}`)
})
