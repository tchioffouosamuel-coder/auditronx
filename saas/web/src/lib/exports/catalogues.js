import { formatDate } from '../datetime'

/**
 * Catalogues de colonnes exportables, par contexte. Chaque colonne porte sa
 * clé (stable, c'est elle qu'on enregistre dans une disposition), son intitulé
 * imprimé, un drapeau `defaut` (dans le modèle prédéfini) et un extracteur
 * `valeur(row, index)` qui en tire la cellule texte.
 *
 * La génération des fichiers (Excel / PDF / Word) est entièrement côté client :
 * ces catalogues sont la seule source de vérité des colonnes et de leur ordre.
 */

/** Date lisible JJ-MM-AAAA, ou vide (et non « — ») pour une cellule exportée. */
function dateFr(valeur) {
  if (!valeur) return ''
  const rendu = formatDate(valeur)
  return rendu === '—' ? '' : rendu
}

function inscription(row) {
  return row?.inscriptions?.[0] ?? null
}

/** Colonnes d'une liste d'élèves (fiche + inscription de l'année affichée). */
const ELEVES = [
  { key: 'numero', label: 'N°', defaut: true, largeur: 6, valeur: (_row, i) => String(i + 1) },
  {
    key: 'nom',
    label: 'Noms et prénoms',
    defaut: true,
    largeur: 34,
    valeur: (row) => row.nom_complet || [row.nom, row.prenoms].filter(Boolean).join(' '),
  },
  { key: 'matricule_national', label: 'Matricule national', defaut: true, largeur: 22, valeur: (row) => row.matricule_national || '' },
  { key: 'sexe', label: 'Sexe', defaut: true, largeur: 8, valeur: (row) => row.sexe || '' },
  { key: 'date_naissance', label: 'Date de naissance', defaut: true, largeur: 16, valeur: (row) => dateFr(row.date_naissance) },
  { key: 'lieu_naissance', label: 'Lieu de naissance', defaut: true, largeur: 20, valeur: (row) => row.lieu_naissance || '' },
  { key: 'telephone', label: 'Téléphone', defaut: false, largeur: 16, valeur: (row) => row.telephone || '' },
  {
    key: 'statut',
    label: 'Statut',
    defaut: true,
    largeur: 12,
    valeur: (row) => {
      const i = inscription(row)
      if (!i) return ''
      return i.statut === 'redoublant' ? 'Redoublant' : 'Régulier'
    },
  },
  {
    key: 'classe',
    label: 'Classe',
    defaut: false,
    largeur: 14,
    valeur: (row) => inscription(row)?.classe?.code ?? '',
  },
]

/** Colonnes d'une liste de classes (tuiles d'effectifs enrichies). */
const CLASSES = [
  { key: 'numero', label: 'N°', defaut: true, largeur: 6, valeur: (_row, i) => String(i + 1) },
  { key: 'code', label: 'Classe', defaut: true, largeur: 16, valeur: (row) => row.code || '' },
  { key: 'nom', label: 'Nom', defaut: true, largeur: 28, valeur: (row) => row.nom || '' },
  { key: 'niveau', label: 'Niveau', defaut: true, largeur: 16, valeur: (row) => row.niveau || '' },
  { key: 'cycle', label: 'Cycle', defaut: false, largeur: 10, valeur: (row) => (row.cycle ? `Cycle ${row.cycle}` : '') },
  { key: 'section', label: 'Section', defaut: true, largeur: 22, valeur: (row) => row.section || '' },
  { key: 'specialite', label: 'Spécialité', defaut: true, largeur: 24, valeur: (row) => row.specialite || '' },
  { key: 'filles', label: 'Filles', defaut: true, largeur: 10, valeur: (row) => String(row.filles ?? 0) },
  { key: 'garcons', label: 'Garçons', defaut: true, largeur: 10, valeur: (row) => String(row.garcons ?? 0) },
  { key: 'total', label: 'Total', defaut: true, largeur: 10, valeur: (row) => String(row.total ?? 0) },
]

export const CATALOGUES = { eleves: ELEVES, classes: CLASSES }

/** La colonne d'un contexte, par clé. */
export function colonne(contexte, key) {
  return (CATALOGUES[contexte] ?? []).find((c) => c.key === key) ?? null
}

/** Les clés du modèle prédéfini (colonnes `defaut`), dans l'ordre du catalogue. */
export function dispositionParDefaut(contexte) {
  return (CATALOGUES[contexte] ?? []).filter((c) => c.defaut).map((c) => c.key)
}

/**
 * Résout une liste ordonnée de clés en colonnes concrètes, en ignorant les
 * clés inconnues (une disposition enregistrée peut référencer une colonne
 * retirée depuis).
 */
export function resoudreColonnes(contexte, keys) {
  return keys.map((key) => colonne(contexte, key)).filter(Boolean)
}
