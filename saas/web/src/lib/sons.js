// Petits sons synthétisés (Web Audio) — pas de fichier à charger. Le navigateur
// n'expose pas les sons système de Windows ; on imite le « ding » d'action
// refusée par deux brèves notes descendantes.

let contexte = null

function audio() {
  if (contexte) return contexte
  const Ctor = window.AudioContext || window.webkitAudioContext
  if (!Ctor) return null
  contexte = new Ctor()
  return contexte
}

/**
 * Son d'action refusée (clic hors d'une modale) — l'équivalent du « Astérisque »
 * de Windows. Deux bips courts, volume discret.
 */
export function jouerClicInterdit() {
  const ctx = audio()
  if (!ctx) return
  // Un geste utilisateur a eu lieu (le clic) : on peut réveiller le contexte.
  if (ctx.state === 'suspended') ctx.resume()

  const notes = [
    [660, 0],
    [520, 0.09],
  ]
  for (const [freq, debut] of notes) {
    const t = ctx.currentTime + debut
    const osc = ctx.createOscillator()
    const gain = ctx.createGain()
    osc.type = 'sine'
    osc.frequency.value = freq
    gain.gain.setValueAtTime(0.0001, t)
    gain.gain.exponentialRampToValueAtTime(0.14, t + 0.012)
    gain.gain.exponentialRampToValueAtTime(0.0001, t + 0.085)
    osc.connect(gain).connect(ctx.destination)
    osc.start(t)
    osc.stop(t + 0.1)
  }
}
