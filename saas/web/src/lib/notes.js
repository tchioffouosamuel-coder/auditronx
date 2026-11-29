import { downloadFile } from './download'
import { notify } from './swal'

/*
 * Calculs et téléchargements partagés par les écrans de notes
 * (administration et enseignant) — voir components/notes/GrilleNotes.jsx.
 */

/** Messages de validation Laravel aplatis en une phrase. */
export function messageErreur(error, defaut) {
  const erreurs = error.response?.data?.errors
  return erreurs ? Object.values(erreurs).flat().join(' ') : (error.response?.data?.message ?? defaut)
}

export const CHAMPS_SEQUENCES = ['seq1_uea', 'seq1_integratrice', 'seq2_uea', 'seq2_integratrice']

export const vide = (valeur) => valeur === null || valeur === undefined || valeur === ''

/**
 * Cohérence d'une note saisie avec son barème — mêmes bornes que la
 * validation de l'API (numeric, min:0, max:barème). null si la note est
 * vide ou valide, sinon un message court affichable sous le champ.
 */
export function erreurNote(valeur, max) {
  if (vide(valeur)) return null
  const note = Number(valeur)
  if (!Number.isFinite(note)) return 'Nombre attendu'
  if (note < 0) return 'Min. 0'
  if (note > max) return `Max. ${max}`
  return null
}

/** Arrondi au dixième, comme BaremeApc::arrondir. */
const arrondir = (note) => Math.round(note * 10) / 10

/** Note sur 100 d'une séquence : ses deux volets, ou rien tant qu'il en manque un. */
export function noteSequence(uea, integratrice, bareme) {
  if (vide(uea) || vide(integratrice)) return null
  if (bareme && (erreurNote(uea, bareme.uea) || erreurNote(integratrice, bareme.integratrice))) return null
  return arrondir(Number(uea) + Number(integratrice))
}

/**
 * Note trimestrielle d'une ligne, telle que le serveur la calculera : la
 * moyenne de chaque volet sur les deux séquences, puis leur somme. Une
 * séquence manquante laisse le trimestre incomplet — elle ne vaut pas zéro.
 * Une ligne saisie par parts, sans séquences, garde ses parts.
 */
export function noteTrimestre(ligne, bareme) {
  if (aDesSequences(ligne)) {
    if (CHAMPS_SEQUENCES.some((champ) => vide(ligne[champ]))) return null
    if (bareme && erreursLigne(ligne, bareme).length) return null
    const uea = Math.round(((Number(ligne.seq1_uea) + Number(ligne.seq2_uea)) / 2) * 100) / 100
    const integratrice =
      Math.round(((Number(ligne.seq1_integratrice) + Number(ligne.seq2_integratrice)) / 2) * 100) / 100
    return arrondir(uea + integratrice)
  }
  return noteSequence(ligne.moyenne_uea, ligne.note_integratrice)
}

/** Champs de séquence incohérents d'une ligne (hors barème). */
export function erreursLigne(ligne, bareme) {
  return CHAMPS_SEQUENCES.filter((champ) =>
    erreurNote(ligne[champ], champ.endsWith('_uea') ? bareme.uea : bareme.integratrice),
  )
}

export function aDesSequences(ligne) {
  return ligne.par_sequences || CHAMPS_SEQUENCES.some((champ) => !vide(ligne[champ]))
}

/** Paramètres du relevé PDF, vierge ou rempli. */
export function urlReleve(contexte, { classeModuleId, vierge }) {
  const params = new URLSearchParams({ classe_id: contexte.classe_id, trimestre: contexte.trimestre })
  if (contexte.annee) params.set('annee', contexte.annee)
  if (classeModuleId) params.set('classe_module_id', classeModuleId)
  if (vierge) params.set('vierge', '1')
  return `/notes/releve?${params.toString()}`
}

export async function telechargerReleve(contexte, { classeModuleId, code, vierge }) {
  try {
    await downloadFile(
      urlReleve(contexte, { classeModuleId, vierge }),
      `${vierge ? 'releve-vierge' : 'releve-notes'}${code ? `-${code}` : ''}-T${contexte.trimestre}.pdf`,
    )
  } catch (error) {
    // La réponse d'erreur arrive en Blob (responseType) : on la relit.
    let message = 'Le relevé n’a pas pu être généré.'
    try {
      message = JSON.parse(await error.response?.data?.text?.())?.message ?? message
    } catch {
      /* message par défaut */
    }
    notify(message, { icon: 'error' })
  }
}

