/** Série de la pyramide : couleurs validées (contraste et daltonisme) sur fond blanc. */
export const SERIES = {
  garcons: { label: 'Garçons', couleur: '#155dfc' },
  filles: { label: 'Filles', couleur: '#e60076' },
}

/**
 * Agrège les comptes de GET /eleves/pyramide-ages pour un ensemble de classes :
 * une rangée par âge, du plus âgé au plus jeune, sans trou entre les extrêmes.
 */
export function construirePyramide(comptes, idsClasses) {
  const parAge = new Map()
  for (const c of comptes) {
    if (!idsClasses.has(c.classe_id)) continue
    const rangee = parAge.get(c.age) ?? { age: c.age, garcons: 0, filles: 0 }
    rangee.garcons += c.garcons
    rangee.filles += c.filles
    parAge.set(c.age, rangee)
  }

  const ages = [...parAge.keys()]
  const rangees = []
  if (ages.length) {
    for (let age = Math.max(...ages); age >= Math.min(...ages); age--) {
      rangees.push(parAge.get(age) ?? { age, garcons: 0, filles: 0 })
    }
  }

  const garcons = rangees.reduce((n, r) => n + r.garcons, 0)
  const filles = rangees.reduce((n, r) => n + r.filles, 0)
  const total = garcons + filles
  return {
    rangees,
    garcons,
    filles,
    total,
    // Même échelle des deux côtés : les barres se comparent d'un sexe à l'autre.
    max: Math.max(1, ...rangees.flatMap((r) => [r.garcons, r.filles])),
    ageMoyen: total ? rangees.reduce((n, r) => n + r.age * (r.garcons + r.filles), 0) / total : null,
  }
}

/** « 16,4 » — une décimale, virgule française. */
export function formaterAge(age) {
  return age === null ? '—' : age.toFixed(1).replace('.', ',')
}
