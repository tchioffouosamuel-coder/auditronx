import { useCallback, useEffect, useState } from 'react'
import api from './api'

/** Tous les inscrits actifs d'une année, avec leurs classes (GET /eleves/inscrits). */
export function useInscrits(annee) {
  const [donnees, setDonnees] = useState(null)
  const [erreur, setErreur] = useState(false)

  const recharger = useCallback(async () => {
    try {
      const { data } = await api.get('/eleves/inscrits', { params: annee ? { annee } : {} })
      setDonnees(data)
      setErreur(false)
    } catch {
      setErreur(true)
    }
  }, [annee])

  useEffect(() => {
    setDonnees(null)
    recharger()
  }, [recharger])

  return { donnees, erreur, recharger }
}
