import { useEffect, useState } from 'react'
import ClassesTable from '../components/ClassesTable'
import fetchAllPages from '../lib/fetchAllPages'
import ConseilPage from './ConseilPage'
import ConseilClassiquePage from './ConseilClassiquePage'

/**
 * Conseil de classe — point d'entrée unique. On choisit d'abord la classe,
 * puis l'écran s'adapte à son système de notation : l'APC (bulletins par
 * crédits) ou le classique (moyennes pondérées par coefficient). Une seule
 * page, deux calculs, selon la classe.
 */
export default function ConseilUnifiePage() {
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
      <ConseilClassiquePage {...commun} />
    ) : (
      <ConseilPage {...commun} />
    )
  }

  return (
    <div>
      <h1 className="page-title mb-4">Conseil de classe</h1>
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
