/** Teintes nettement distinctes, dans l'ordre du cercle chromatique. */
const TEINTES = [0, 28, 50, 80, 140, 172, 195, 217, 245, 272, 300, 335]

/** Un cours : une matière dans une classe. */
export const cleCours = (creneau) =>
  `${creneau.discipline_id ?? creneau.discipline?.nom ?? creneau.id}|${creneau.classe_id ?? ''}`

const ecart = (a, b) => {
  const d = Math.abs(a - b)
  return Math.min(d, TEINTES.length - d)
}

/**
 * Couleurs des cours d'une grille : Map clé de cours → style. Chaque cours a sa
 * teinte tant qu'il en reste de libres, et deux cours voisins (à la suite ou en
 * parallèle dans la journée, ou côte à côte d'un jour à l'autre) reçoivent des teintes
 * éloignées, jamais la même. `minutes` convertit une heure en nombre comparable.
 */
export function couleursCours(creneaux, minutes) {
  const tries = [...creneaux].sort(
    (a, b) => a.jour - b.jour || minutes(a.heure_debut) - minutes(b.heure_debut) || a.id - b.id,
  )

  const voisins = new Map(tries.map((c) => [cleCours(c), new Set()]))
  const relier = (a, b) => {
    const [ka, kb] = [cleCours(a), cleCours(b)]
    if (ka === kb) return
    voisins.get(ka).add(kb)
    voisins.get(kb).add(ka)
  }
  tries.forEach((a, i) => {
    const suivant = tries[i + 1]
    if (suivant && Number(suivant.jour) === Number(a.jour)) relier(a, suivant)
    for (const b of tries) {
      const seCroisent =
        minutes(a.heure_debut) < minutes(b.heure_fin) && minutes(b.heure_debut) < minutes(a.heure_fin)
      const ecartJours = Number(b.jour) - Number(a.jour)
      if (seCroisent && (ecartJours === 0 || ecartJours === 1)) relier(a, b)
    }
  })

  const rangs = new Map()
  const usages = TEINTES.map(() => 0)
  const styles = new Map()
  // Les cours aux voisins les plus nombreux d'abord : ils ont le moins de choix.
  for (const cle of [...voisins.keys()].sort((a, b) => voisins.get(b).size - voisins.get(a).size)) {
    const autour = [...voisins.get(cle)].filter((v) => rangs.has(v)).map((v) => rangs.get(v))
    const distance = (rang) => Math.min(TEINTES.length, ...autour.map((v) => ecart(rang, v)))
    const rang = TEINTES.map((_, i) => i).sort(
      (a, b) =>
        // Au moins deux crans d'écart avec les voisins, puis la moins utilisée.
        Math.min(distance(b), 2) - Math.min(distance(a), 2) || usages[a] - usages[b] || distance(b) - distance(a) || a - b,
    )[0]
    rangs.set(cle, rang)
    // Teinte réutilisée : fond plus soutenu, pour la distinguer de la première.
    const fond = usages[rang]++ % 2 ? 85 : 93
    styles.set(cle, {
      backgroundColor: `hsl(${TEINTES[rang]} 78% ${fond}%)`,
      borderLeft: `4px solid hsl(${TEINTES[rang]} 60% 55%)`,
    })
  }
  return styles
}
