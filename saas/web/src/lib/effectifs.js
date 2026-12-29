import { comparerNiveaux } from './niveaux'

/**
 * Tableau des effectifs : regroupe les classes de GET /classes/effectifs selon
 * un axe d'affichage, avec sous-totaux facultatifs selon un second axe. Même
 * résultat pour l'écran, le PDF et l'Excel.
 */
export const AXES = {
  classe: { label: 'Classes', titre: 'Effectifs par classe', colonne: 'Classe' },
  niveau: { label: 'Niveaux', titre: 'Effectifs par niveau', colonne: 'Niveau' },
  specialite: { label: 'Spécialités', titre: 'Effectifs par spécialité', colonne: 'Spécialité' },
  section: { label: 'Sections', titre: 'Effectifs par section', colonne: 'Section' },
  cycle: { label: 'Cycles', titre: 'Effectifs par cycle', colonne: 'Cycle' },
}

/** Les neuf colonnes chiffrées, dans l'ordre d'affichage. */
export const BLOCS = [
  { titre: 'Redoublants', cles: ['rg', 'rf', 'rt'] },
  { titre: 'Nouveaux', cles: ['ng', 'nf', 'nt'] },
  { titre: 'Effectif total', cles: ['g', 'f', 't'] },
]
export const CLES = BLOCS.flatMap((b) => b.cles)

function mesures(c) {
  return {
    rg: c.redoublants_garcons,
    rf: c.redoublants_filles,
    rt: c.redoublants,
    ng: c.garcons - c.redoublants_garcons,
    nf: c.filles - c.redoublants_filles,
    nt: c.total - c.redoublants,
    g: c.garcons,
    f: c.filles,
    t: c.total,
  }
}

function somme(classes) {
  const total = Object.fromEntries(CLES.map((k) => [k, 0]))
  for (const c of classes) {
    const m = mesures(c)
    for (const k of CLES) total[k] += m[k]
  }
  return total
}

/** Partitionne les classes selon un axe ; les valeurs absentes viennent en dernier. */
function partitionner(classes, axe) {
  if (axe === 'classe') {
    return classes.map((c) => ({
      cle: `classe-${c.id}`,
      libelle: c.nom || c.code,
      detail: [c.section, c.specialite].filter(Boolean).join(' · '),
      classes: [c],
    }))
  }

  const paquets = new Map()
  for (const c of classes) {
    const valeur = c[axe] || ''
    if (!paquets.has(valeur)) paquets.set(valeur, [])
    paquets.get(valeur).push(c)
  }

  const parNiveau = comparerNiveaux(new Map(classes.map((c) => [c.niveau, c.cycle])))
  const comparer =
    axe === 'niveau' ? parNiveau : (a, b) => String(a).localeCompare(String(b), 'fr', { numeric: true })

  return [...paquets.keys()]
    .sort((a, b) => (a === '') - (b === '') || comparer(a, b))
    .map((valeur) => {
      const membres = paquets.get(valeur)
      const libelle = axe === 'cycle' && valeur ? `Cycle ${valeur}` : valeur
      return {
        cle: `${axe}-${valeur}`,
        libelle: libelle || 'Non renseigné',
        detail: `${membres.length} classe${membres.length > 1 ? 's' : ''}`,
        classes: membres,
      }
    })
}

export function construireTableau(classes, affichage, sousTotal) {
  const versLigne = ({ cle, libelle, detail, classes: membres }) => ({ cle, libelle, detail, ...somme(membres) })
  const groupes =
    sousTotal && sousTotal !== affichage
      ? partitionner(classes, sousTotal).map((g) => ({
          cle: g.cle,
          titre: g.libelle,
          lignes: partitionner(g.classes, affichage).map(versLigne),
          total: somme(g.classes),
        }))
      : [{ cle: 'tout', titre: null, lignes: partitionner(classes, affichage).map(versLigne), total: null }]

  return {
    groupes,
    total: somme(classes),
    nbLignes: groupes.reduce((n, g) => n + g.lignes.length, 0),
  }
}
