import api from './api'

/**
 * Import groupé de photos, côté navigateur (§photos & carte scolaire).
 *
 * Porté de la logique serveur du projet « photos » : on rapproche chaque
 * fichier d'un sujet (élève ou candidat libre) par son nom de fichier, puis on
 * téléverse via l'endpoint photo existant (`POST /…/{id}/photo`). Chaque fichier
 * est traité indépendamment — un fichier non reconnu n'empêche pas les autres —
 * et le compte rendu détaille le sort de chacun pour que l'utilisateur sache
 * quoi corriger.
 */

/**
 * Clé de rapprochement d'un nom de fichier ou d'une donnée de sujet. Tous les
 * caractères non alphanumériques sont supprimés et les accents aplatis, de
 * sorte que « N'DIAYE Jean », « ndiaye-jean » et « N_DIAYE_JEAN » mènent à la
 * même clé — l'utilisateur peut nommer ses fichiers librement.
 */
export function matchKey(valeur) {
  return String(valeur ?? '')
    .normalize('NFD')
    .replace(/[̀-ͯ]/g, '')
    .replace(/[^a-zA-Z0-9]/g, '')
    .toUpperCase()
}

/**
 * Index clé → sujets. Une clé peut viser plusieurs sujets (homonymes sans
 * référence) : le cas est alors signalé plutôt que tranché au hasard.
 *
 * @param {Array} sujets  fiches {id, nom, prenoms, nom_complet, matricule_national?, numero_candidat?}
 */
export function construireIndex(sujets) {
  const index = new Map()

  const ajouter = (valeur, sujet) => {
    const cle = matchKey(valeur)
    if (!cle) return
    const deja = index.get(cle) ?? []
    if (deja.some((s) => s.id === sujet.id)) return
    deja.push(sujet)
    index.set(cle, deja)
  }

  for (const sujet of sujets) {
    ajouter(sujet.matricule_national, sujet)
    ajouter(sujet.numero_candidat, sujet)
    ajouter(`${sujet.nom ?? ''}_${sujet.prenoms ?? ''}`, sujet)
    ajouter(`${sujet.prenoms ?? ''}_${sujet.nom ?? ''}`, sujet)
    ajouter(sujet.nom_complet, sujet)
    ajouter(`ID${sujet.id}`, sujet)
  }

  return index
}

/** Libellé lisible d'un sujet pour le compte rendu. */
function libelle(sujet) {
  return (sujet.nom_complet || `${sujet.nom ?? ''} ${sujet.prenoms ?? ''}`).trim()
}

/** Nom de fichier sans extension. */
function sansExtension(nom) {
  return String(nom).replace(/\.[^.]+$/, '')
}

/** « im_NOM_PRENOMS_CLASSE_2026_2027_20261230 » ; une copie peut finir par « (1) ». */
const FORMAT_APPAREIL = /^im[_\s-]+(.+?)[_\s-]+\d{4}[_\s-]+\d{4}[_\s-]+\d{8}(?:[_\s-]*\(?\d{1,3}\)?)?$/i

/**
 * Sujets désignés par un nom de fichier : tel quel, sinon au format de
 * l'application de prise de vue.
 *
 * Dans ce second cas, la classe est retirée puis le nom complet doit
 * correspondre exactement. Se contenter du début du nom donnerait la photo de
 * « FADIMATOU LAMI » à « FADIMATOU ».
 *
 * @param {{code?:string, nom?:string}} [classe]  classe ouverte à l'écran
 * @returns {{trouves: Array, raison?: string}}
 */
export function rapprocher(nomFichier, index, classe) {
  const base = sansExtension(nomFichier).trim()
  const direct = index.get(matchKey(base))
  if (direct) return { trouves: direct }

  const raison = 'Aucun sujet ne correspond à ce nom de fichier'
  const format = base.match(FORMAT_APPAREIL)
  if (!format) return { trouves: [], raison }

  const cle = matchKey(format[1])
  if (!classe) return { trouves: index.get(cle) ?? [], raison }

  const suffixe = [classe.code, classe.nom].map(matchKey).find((c) => c && cle.endsWith(c))
  if (!suffixe) {
    return { trouves: [], raison: `Ce fichier n’est pas de la classe ouverte (${classe.nom || classe.code})` }
  }
  return {
    trouves: index.get(cle.slice(0, -suffixe.length)) ?? [],
    raison: 'Aucun élève de cette classe ne porte ce nom',
  }
}

/**
 * Rapproche et téléverse un lot de photos.
 *
 * @param {File[]} fichiers
 * @param {Array}  sujets          fiches cibles (cf. construireIndex)
 * @param {object} opts
 * @param {(sujet)=>string} opts.uploadUrlFor  URL d'envoi pour un sujet donné
 * @param {{code?:string, nom?:string}} [opts.classe]  classe des sujets, si elle est connue
 * @param {boolean} [opts.remplacer=false]     écraser une photo déjà présente
 * @param {(fraction:number, etape?:string)=>void} [maj]
 * @returns {Promise<{attribues:[], ignores:[], inconnus:[], echecs:[]}>}
 */
export async function importerPhotos(fichiers, sujets, { uploadUrlFor, remplacer = false, classe }, maj) {
  const index = construireIndex(sujets)
  const attribues = []
  const ignores = []
  const inconnus = []
  const echecs = []

  const total = fichiers.length || 1

  for (let i = 0; i < fichiers.length; i++) {
    const fichier = fichiers[i]
    const nom = fichier.name
    maj?.(i / total, `${nom} (${i + 1}/${fichiers.length})`)

    const { trouves, raison } = rapprocher(nom, index, classe)

    if (trouves.length === 0) {
      inconnus.push({ fichier: nom, raison })
      continue
    }
    if (trouves.length > 1) {
      ignores.push({ fichier: nom, raison: `Plusieurs correspondances (${trouves.length}) : renommez le fichier avec la référence` })
      continue
    }

    const sujet = trouves[0]

    if (sujet.photo_url && !remplacer) {
      ignores.push({ fichier: nom, sujet: libelle(sujet), raison: 'Ce sujet a déjà une photo' })
      continue
    }

    try {
      const donnees = new FormData()
      donnees.append('photo', fichier)
      const { data } = await api.post(uploadUrlFor(sujet), donnees)
      // Garde la vignette à jour pour les traitements suivants du même lot.
      sujet.photo_url = data.photo_url
      attribues.push({ fichier: nom, sujet: libelle(sujet), id: sujet.id, photo_url: data.photo_url })
    } catch (error) {
      echecs.push({
        fichier: nom,
        sujet: libelle(sujet),
        raison: error.response?.data?.message ?? "L'envoi a échoué",
      })
    }
  }

  maj?.(1, 'Terminé')
  return { attribues, ignores, inconnus, echecs }
}
