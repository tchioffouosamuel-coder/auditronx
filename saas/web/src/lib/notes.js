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

export const CHAMPS_EVALUATIONS = ['moyenne_uea', 'note_integratrice']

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

/**
 * Note sur 100 du trimestre : la somme de ses deux évaluations, ou rien tant
 * qu'il en manque une. Une épreuve intégratrice absente ne vaut pas zéro —
 * elle n'a pas encore eu lieu.
 */
export function noteTrimestre(ligne, bareme) {
  const { moyenne_uea: uea, note_integratrice: integratrice } = ligne
  if (vide(uea) || vide(integratrice)) return null
  if (bareme && erreursLigne(ligne, bareme).length) return null
  return arrondir(Number(uea) + Number(integratrice))
}

/** Champs hors barème d'une ligne. */
export function erreursLigne(ligne, bareme) {
  return CHAMPS_EVALUATIONS.filter((champ) =>
    erreurNote(ligne[champ], champ === 'moyenne_uea' ? bareme.uea : bareme.integratrice),
  )
}

/**
 * Paramètres du relevé PDF. `sansModule` produit le modèle à compléter au
 * stylo : module et enseignant vides, seule la liste des élèves imprimée.
 */
export function urlReleve(contexte, { classeModuleId, vierge, sansModule } = {}) {
  const params = new URLSearchParams({ classe_id: contexte.classe_id })
  if (contexte.annee) params.set('annee', contexte.annee)
  if (sansModule) {
    params.set('sans_module', '1')
    return `/notes/releve?${params.toString()}`
  }
  if (classeModuleId) params.set('classe_module_id', classeModuleId)
  if (vierge) params.set('vierge', '1')
  return `/notes/releve?${params.toString()}`
}

export async function telechargerReleve(contexte, { classeModuleId, code, vierge, sansModule } = {}) {
  try {
    const nom = sansModule
      ? 'releve-modele-vierge-annuel.pdf'
      : `${vierge ? 'releve-vierge' : 'releve-notes'}${code ? `-${code}` : ''}-annuel.pdf`
    await downloadFile(urlReleve(contexte, { classeModuleId, vierge, sansModule }), nom)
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

