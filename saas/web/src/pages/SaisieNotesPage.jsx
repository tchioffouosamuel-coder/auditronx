import { useEffect, useState } from 'react'
import ClassesTable from '../components/ClassesTable'
import fetchAllPages from '../lib/fetchAllPages'
import NotesPage from './NotesPage'
import NotesClassiquesPage from './NotesClassiquesPage'

/**
 * Saisie des notes — point d'entrée unique. On choisit d'abord la classe, puis
 * l'écran s'adapte à son système de notation : l'APC (modules, UEA + épreuve
 * intégratrice) ou le classique (matières, séquences S1/S2 sur 20). Une seule
 * page, deux calculs, selon la classe.
 */
export default function SaisieNotesPage() {
  const [classes, setClasses] = useState([])
  const [chargement, setChargement] = useState(true)
  const [recherche, setRecherche] = useState('')
  const [classe, setClasse] = useState(null)

  useEffect(() => {
    fetchAllPages('/classes')
      .then(setClasses)
      .finally(() => setChargement(false))
  }, [])

  if (classe) {
    const commun = { classeImposee: classe, onRetour: () => setClasse(null) }
    return classe.systeme_notation === 'classique' ? (
      <NotesClassiquesPage {...commun} />
    ) : (
      <NotesPage {...commun} />
    )
  }

  return (
    <div>
      <h1 className="page-title mb-4">Saisie des notes</h1>
      <ClassesTable
        classes={classes}
        recherche={recherche}
        onRecherche={setRecherche}
        onPick={(id) => setClasse(classes.find((c) => String(c.id) === String(id)) ?? null)}
        loading={chargement}
      />
    </div>
  )
}
