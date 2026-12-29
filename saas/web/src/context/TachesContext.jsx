import { createContext, useCallback, useContext, useEffect, useMemo, useRef, useState } from 'react'
import { toast } from '../lib/swal'

/**
 * Centre des actions longues (exports, et plus tard d'autres traitements).
 *
 * Une « tâche » naît ouverte dans une modale de progression que l'utilisateur
 * peut réduire pour continuer à travailler : elle poursuit alors son cours en
 * arrière-plan, suivie depuis le bouton de la topbar, et une alerte le prévient
 * quand elle se termine. Tout est côté client : `executer(maj)` fait le travail
 * et pousse l'avancement via `maj(fraction, etape)`.
 */
const TachesContext = createContext(null)

let compteur = 0

export function TachesProvider({ children }) {
  const [taches, setTaches] = useState([])
  // Tâche dont la modale de progression est affichée (null = aucune / réduite).
  const [actifId, setActifId] = useState(null)
  const [panneauOuvert, setPanneauOuvert] = useState(false)
  // Tâches terminées non encore « vues » (pastille sur le bouton topbar).
  const [nonVues, setNonVues] = useState(0)
  // Dernière valeur d'`actifId` lisible depuis les callbacks asynchrones (pour
  // savoir, à la fin d'une tâche, si sa modale est encore affichée). Synchronisée
  // via un effet plutôt qu'écrite en cours de rendu.
  const actifRef = useRef(actifId)
  useEffect(() => {
    actifRef.current = actifId
  }, [actifId])

  const majTache = useCallback((id, modif) => {
    setTaches((liste) => liste.map((t) => (t.id === id ? { ...t, ...modif } : t)))
  }, [])

  const reduire = useCallback(() => setActifId(null), [])

  const ouvrir = useCallback((id) => {
    setActifId(id)
    setPanneauOuvert(false)
  }, [])

  const fermerActif = useCallback(() => setActifId(null), [])

  const basculerPanneau = useCallback(() => {
    setPanneauOuvert((o) => {
      if (!o) setNonVues(0)
      return !o
    })
  }, [])

  const fermerPanneau = useCallback(() => setPanneauOuvert(false), [])

  const retirer = useCallback((id) => {
    setTaches((liste) => liste.filter((t) => t.id !== id))
    setActifId((a) => (a === id ? null : a))
  }, [])

  const viderTerminees = useCallback(() => {
    setTaches((liste) => liste.filter((t) => t.statut === 'en_cours'))
  }, [])

  const lancerTache = useCallback(
    async ({ titre, sousTitre, executer }) => {
      const id = ++compteur
      const tache = {
        id,
        titre,
        sousTitre: sousTitre ?? '',
        statut: 'en_cours',
        progression: 0,
        etape: 'Démarrage…',
        erreur: null,
        debut: Date.now(),
        fin: null,
      }
      setTaches((liste) => [tache, ...liste])
      setActifId(id)
      setPanneauOuvert(false)

      const maj = (fraction, etape) =>
        majTache(id, {
          progression: Math.max(0, Math.min(1, Number(fraction) || 0)),
          ...(etape !== undefined ? { etape } : {}),
        })

      try {
        const resultat = await executer(maj)
        majTache(id, { statut: 'termine', progression: 1, etape: 'Terminé', fin: Date.now() })
        // Réduite : l'utilisateur est ailleurs, on le prévient.
        if (actifRef.current !== id) {
          setNonVues((n) => n + 1)
          toast(`${titre} — terminé`, { icon: 'success' })
        }
        return resultat
      } catch (error) {
        const message = error?.message || 'Échec de l’action.'
        majTache(id, { statut: 'erreur', etape: 'Échec', erreur: message, fin: Date.now() })
        if (actifRef.current !== id) {
          setNonVues((n) => n + 1)
          toast(`${titre} — échec`, { icon: 'error' })
        }
        throw error
      }
    },
    [majTache],
  )

  const enCours = taches.filter((t) => t.statut === 'en_cours').length

  const valeur = useMemo(
    () => ({
      taches,
      actifId,
      tacheActive: taches.find((t) => t.id === actifId) ?? null,
      panneauOuvert,
      nonVues,
      enCours,
      lancerTache,
      reduire,
      ouvrir,
      fermerActif,
      basculerPanneau,
      fermerPanneau,
      retirer,
      viderTerminees,
    }),
    [
      taches,
      actifId,
      panneauOuvert,
      nonVues,
      enCours,
      lancerTache,
      reduire,
      ouvrir,
      fermerActif,
      basculerPanneau,
      fermerPanneau,
      retirer,
      viderTerminees,
    ],
  )

  return <TachesContext.Provider value={valeur}>{children}</TachesContext.Provider>
}

export function useTaches() {
  const ctx = useContext(TachesContext)
  if (!ctx) throw new Error('useTaches doit être utilisé dans un TachesProvider')
  return ctx
}
