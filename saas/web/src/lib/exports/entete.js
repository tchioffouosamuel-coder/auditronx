import api from '../api'
import { chargerImagePng } from './image'

/**
 * En-tête officiel de l'établissement pour les documents générés côté client
 * (listes d'élèves en PDF / Word) : les deux colonnes bilingues, le logo, la
 * ligne de contact, la ville (« Fait à … ») et le signataire. Source :
 * GET /parametres/entete-etablissement (voir EnteteEtablissement côté API).
 *
 * Mis en cache le temps de la session : l'en-tête ne change pas entre deux
 * exports. `rafraichirEntete()` force une relecture après une modification.
 */
let cache = null

export function chargerEntete() {
  if (cache) return cache
  cache = (async () => {
    try {
      const { data } = await api.get('/parametres/entete-etablissement')
      const lignes = data.lignes ?? { gauche: [], droite: [] }
      const colonne = (c) => (lignes[c] ?? []).map((l) => (l.texte ?? '').trim()).filter(Boolean)
      const logo = await chargerImagePng(data.logo_url)
      return {
        gauche: colonne('gauche'),
        droite: colonne('droite'),
        contact: (data.contact || '').trim(),
        ville: (data.ville || '').trim(),
        signataire: (data.signataire || 'Le Proviseur').trim(),
        chef: (data.chef_etablissement || '').trim(),
        logo,
      }
    } catch {
      return { gauche: [], droite: [], contact: '', ville: '', signataire: 'Le Proviseur', chef: '', logo: null }
    }
  })()
  return cache
}

export function rafraichirEntete() {
  cache = null
}
