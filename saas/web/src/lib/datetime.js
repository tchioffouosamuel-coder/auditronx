// Fuseau horaire de l'établissement (GMT+1, sans heure d'été), appliqué quel
// que soit le fuseau du navigateur qui consulte le backoffice.
export const TIME_ZONE = 'Africa/Lagos'

const isoDateFormat = new Intl.DateTimeFormat('en-CA', {
  timeZone: TIME_ZONE,
  year: 'numeric',
  month: '2-digit',
  day: '2-digit',
})

/** Date du jour `YYYY-MM-DD` dans le fuseau de l'établissement. */
export function todayIso() {
  return isoDateFormat.format(new Date())
}

/** Premier jour du mois courant `YYYY-MM-DD` dans le fuseau de l'établissement. */
export function startOfMonthIso() {
  return `${todayIso().slice(0, 7)}-01`
}

/** Dernier jour du mois courant `YYYY-MM-DD` dans le fuseau de l'établissement. */
export function endOfMonthIso() {
  const [year, month] = todayIso().split('-').map(Number)
  const lastDay = new Date(Date.UTC(year, month, 0)).getUTCDate()
  return `${todayIso().slice(0, 7)}-${String(lastDay).padStart(2, '0')}`
}

/**
 * Date seule au format `JJ-MM-AAAA`. Accepte une chaîne ISO (`AAAA-MM-JJ…`) ou
 * une valeur Date. Pour une date « pure » (sans heure) on réordonne la chaîne
 * telle quelle, sans passer par Date, pour éviter tout décalage de fuseau.
 */
export function formatDate(value) {
  if (!value) return '—'
  const texte = String(value)
  const iso = texte.match(/^(\d{4})-(\d{2})-(\d{2})/)
  if (iso) return `${iso[3]}-${iso[2]}-${iso[1]}`
  const date = new Date(value)
  if (Number.isNaN(date.getTime())) return '—'
  return new Intl.DateTimeFormat('en-GB', {
    timeZone: TIME_ZONE,
    year: 'numeric',
    month: '2-digit',
    day: '2-digit',
  })
    .format(date)
    .replace(/\//g, '-')
}

export function formatDateTime(value, options = { dateStyle: 'short', timeStyle: 'short' }) {
  if (!value) return '—'
  return new Date(value).toLocaleString('fr-FR', { ...options, timeZone: TIME_ZONE })
}

export function formatTime(value) {
  if (!value) return '—'
  return new Date(value).toLocaleTimeString('fr-FR', { timeZone: TIME_ZONE })
}
