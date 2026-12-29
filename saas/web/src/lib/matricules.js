/** Paliers de complétude, du meilleur au pire. */
export const PALIERS = [
  { min: 95, label: '95 à 100 %', classe: 'bg-green-600' },
  { min: 80, label: '80 à 94,9 %', classe: 'bg-sky-500' },
  { min: 50, label: '50 à 79,9 %', classe: 'bg-amber-500' },
  { min: 0, label: 'Moins de 50 %', classe: 'bg-red-600' },
]
export const palier = (taux) => PALIERS.find((p) => taux >= p.min)

/** Tronqué et non arrondi : 100 % ne s'affiche que si rien ne manque. */
export const formaterTaux = (taux) => `${(Math.floor(taux * 10) / 10).toFixed(1).replace('.', ',')} %`

export const national = (eleve) => (eleve.matricule_national ?? '').trim()

/** Matricules nationaux portés par plusieurs élèves. */
export function matriculesEnDouble(eleves) {
  const comptes = new Map()
  for (const e of eleves) if (national(e)) comptes.set(national(e), (comptes.get(national(e)) ?? 0) + 1)
  return new Set([...comptes].filter(([, n]) => n > 1).map(([m]) => m))
}

export function bilan(eleves, doubles) {
  const avec = eleves.filter(national).length
  return {
    effectif: eleves.length,
    avec,
    sans: eleves.length - avec,
    doublons: eleves.filter((e) => doubles.has(national(e))).length,
    taux: eleves.length ? (avec / eleves.length) * 100 : 0,
  }
}

const normaliser = (texte) =>
  String(texte ?? '')
    .normalize('NFD')
    .replace(/[\u0300-\u036f]/g, '')
    .toLowerCase()
    .replace(/[^a-z0-9]+/g, ' ')
    .trim()

/**
 * Lignes `{ matricule, matricule_national }` d'un classeur : on y cherche la
 * ligne d'en-têtes, où qu'elle soit, sur chaque feuille.
 */
export async function lireClasseur(fichier) {
  const XLSX = await import('xlsx')
  const classeur = XLSX.read(await fichier.arrayBuffer())
  const lignes = []
  for (const nom of classeur.SheetNames) {
    const rangees = XLSX.utils.sheet_to_json(classeur.Sheets[nom], { header: 1, raw: false, defval: '' })
    let interne = -1
    let nationale = -1
    for (const rangee of rangees) {
      if (interne < 0) {
        const titres = rangee.map(normaliser)
        const i = titres.indexOf('matricule interne')
        const n = titres.indexOf('matricule national')
        if (i >= 0 && n >= 0) [interne, nationale] = [i, n]
        continue
      }
      const matricule = String(rangee[interne] ?? '').trim()
      if (matricule) lignes.push({ matricule, matricule_national: String(rangee[nationale] ?? '').trim() })
    }
  }
  if (!lignes.length) {
    throw new Error('Colonnes « Matricule interne » et « Matricule national » introuvables. Partez du fichier exporté depuis cette page.')
  }
  return lignes
}
