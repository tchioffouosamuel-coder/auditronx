/** Rang des niveaux du second cycle, que l'ordre alphabétique mélangerait. */
export function rangNiveau(niveau) {
  const n = String(niveau).trim()
  // « 1ère année » du technique n'est pas la Première.
  if (/ann[eé]e/i.test(n)) return 0
  if (/^(2 ?(nde|nd|de)\b|seconde)/i.test(n)) return 1
  if (/^(1 ?([eè]re|i[eè]re|re)\b|premi[eè]re|probatoire)/i.test(n)) return 2
  if (/^(tle|terminale)/i.test(n)) return 3
  return 0
}

/** Trie des niveaux dans l'ordre de la scolarité ; `cycles` : Map niveau → cycle. */
export function comparerNiveaux(cycles) {
  return (a, b) =>
    (cycles.get(a) ?? 3) - (cycles.get(b) ?? 3) ||
    rangNiveau(a) - rangNiveau(b) ||
    String(a).localeCompare(String(b), 'fr', { numeric: true })
}
