/**
 * Stockage de la session (jeton + utilisateur) selon le choix « Se souvenir de
 * moi » fait à la connexion.
 *
 * - Coché  → `localStorage` : la session survit à la fermeture du navigateur.
 * - Décoché → `sessionStorage` : la session est effacée dès l'onglet fermé.
 *
 * La lecture regarde les deux stockages (localStorage d'abord) pour que le
 * reste de l'app (intercepteur HTTP, AuthContext) ignore lequel a été choisi.
 */
const CLE_TOKEN = 'auditron_token'
const CLE_USER = 'auditron_user'

/** Jeton courant, quel que soit le stockage où il a été rangé. */
export function getToken() {
  return localStorage.getItem(CLE_TOKEN) ?? sessionStorage.getItem(CLE_TOKEN)
}

/** Utilisateur sérialisé (JSON) courant, ou null. */
export function getUser() {
  return localStorage.getItem(CLE_USER) ?? sessionStorage.getItem(CLE_USER)
}

/** Le stockage qui détient actuellement le jeton (localStorage par défaut). */
function storeActif() {
  return localStorage.getItem(CLE_TOKEN) !== null ? localStorage : sessionStorage
}

/**
 * Écrit la session dans le stockage choisi et purge l'autre, pour qu'il ne
 * reste jamais un jeton fantôme dans le stockage non retenu.
 */
export function setSession(token, user, remember) {
  const retenu = remember ? localStorage : sessionStorage
  const autre = remember ? sessionStorage : localStorage

  retenu.setItem(CLE_TOKEN, token)
  retenu.setItem(CLE_USER, typeof user === 'string' ? user : JSON.stringify(user))
  autre.removeItem(CLE_TOKEN)
  autre.removeItem(CLE_USER)
}

/** Met à jour l'utilisateur dans le stockage où vit déjà le jeton. */
export function setUser(user) {
  storeActif().setItem(CLE_USER, typeof user === 'string' ? user : JSON.stringify(user))
}

/** Efface la session des deux stockages. */
export function clearSession() {
  for (const store of [localStorage, sessionStorage]) {
    store.removeItem(CLE_TOKEN)
    store.removeItem(CLE_USER)
  }
}
