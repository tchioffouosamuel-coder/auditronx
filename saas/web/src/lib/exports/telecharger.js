/**
 * Déclenche le téléchargement d'un Blob déjà construit en mémoire. Les fichiers
 * d'export (Excel / PDF / Word) sont générés côté navigateur : pas d'URL
 * serveur à viser, on fabrique un lien jetable sur un object URL.
 */
export function telechargerBlob(blob, nom) {
  const url = URL.createObjectURL(blob)
  const lien = document.createElement('a')
  lien.href = url
  lien.download = nom
  document.body.appendChild(lien)
  lien.click()
  lien.remove()
  URL.revokeObjectURL(url)
}

const DIACRITIQUES = /[̀-ͯ]/g

/** Nom de fichier sûr : accents et séparateurs réduits à des tirets. */
export function nomFichierSafe(base) {
  return String(base)
    .normalize('NFD')
    .replace(DIACRITIQUES, '')
    .replace(/[^a-zA-Z0-9]+/g, '-')
    .replace(/^-+|-+$/g, '')
    .toLowerCase()
}
