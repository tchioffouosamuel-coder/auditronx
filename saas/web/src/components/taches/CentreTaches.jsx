import { useEffect, useRef } from 'react'
import { useTaches } from '../../context/TachesContext'

const ETAT_ICONE = {
  en_cours: { icone: 'progress_activity', anim: 'animate-spin', teinte: 'text-brand-600' },
  termine: { icone: 'check_circle', anim: '', teinte: 'text-brand-600' },
  erreur: { icone: 'error', anim: '', teinte: 'text-red-600' },
}

function Ligne({ tache, onOuvrir, onRetirer }) {
  const etat = ETAT_ICONE[tache.statut] ?? ETAT_ICONE.en_cours
  const pct = Math.round((tache.progression ?? 0) * 100)

  return (
    <div className="flex items-start gap-2.5 px-3 py-2.5 hover:bg-ink-50">
      <span aria-hidden="true" className={`material-symbols-rounded mt-0.5 text-[20px] ${etat.teinte} ${etat.anim}`}>
        {etat.icone}
      </span>
      <button type="button" onClick={() => onOuvrir(tache.id)} className="min-w-0 flex-1 text-left">
        <span className="block truncate text-sm font-medium text-ink-900">{tache.titre}</span>
        <span className="block truncate text-xs text-ink-500">{tache.etape}</span>
        {tache.statut === 'en_cours' && (
          <span className="mt-1 block h-1.5 w-full overflow-hidden rounded-full bg-ink-100">
            <span className="block h-full rounded-full bg-brand-600 transition-[width]" style={{ width: `${pct}%` }} />
          </span>
        )}
      </button>
      {tache.statut !== 'en_cours' && (
        <button
          type="button"
          onClick={() => onRetirer(tache.id)}
          aria-label="Retirer"
          className="shrink-0 rounded-lg p-1 text-ink-300 transition hover:bg-ink-100 hover:text-ink-600"
        >
          <span aria-hidden="true" className="material-symbols-rounded text-[16px]">close</span>
        </button>
      )}
    </div>
  )
}

/**
 * Bouton de la topbar donnant à voir les actions en cours et récentes (exports
 * notamment). Une pastille signale les tâches qui tournent ou qui viennent de
 * se terminer sans avoir été vues ; cliquer une ligne rouvre sa modale.
 */
export default function CentreTaches() {
  const {
    taches,
    enCours,
    nonVues,
    panneauOuvert,
    basculerPanneau,
    fermerPanneau,
    ouvrir,
    retirer,
    viderTerminees,
  } = useTaches()

  const conteneur = useRef(null)

  useEffect(() => {
    if (!panneauOuvert) return
    function surClic(e) {
      if (conteneur.current && !conteneur.current.contains(e.target)) fermerPanneau()
    }
    function surTouche(e) {
      if (e.key === 'Escape') fermerPanneau()
    }
    document.addEventListener('mousedown', surClic)
    document.addEventListener('keydown', surTouche)
    return () => {
      document.removeEventListener('mousedown', surClic)
      document.removeEventListener('keydown', surTouche)
    }
  }, [panneauOuvert, fermerPanneau])

  const pastille = enCours > 0 || nonVues > 0
  const terminees = taches.filter((t) => t.statut !== 'en_cours').length

  return (
    <div ref={conteneur} className="relative">
      <button
        type="button"
        onClick={basculerPanneau}
        title="Actions en cours"
        aria-label="Actions en cours"
        className={`relative rounded-xl p-2 transition hover:bg-brand-50 hover:text-brand-700 ${
          panneauOuvert ? 'bg-brand-50 text-brand-700' : 'text-ink-500'
        }`}
      >
        <span
          aria-hidden="true"
          className={`material-symbols-rounded block text-[22px] ${enCours > 0 ? 'animate-spin text-brand-600' : ''}`}
        >
          {enCours > 0 ? 'progress_activity' : 'download_for_offline'}
        </span>
        {pastille && (
          <span className="absolute -right-0.5 -top-0.5 flex h-[17px] min-w-[17px] items-center justify-center rounded-full bg-red-500 px-1 text-[10px] font-bold leading-none text-white ring-2 ring-white">
            {enCours > 0 ? enCours : nonVues}
          </span>
        )}
      </button>

      {panneauOuvert && (
        <div className="animate-fade-in absolute right-0 z-40 mt-2 w-80 max-w-[92vw] overflow-hidden rounded-2xl border border-ink-100 bg-white shadow-float">
          <div className="flex items-center justify-between border-b border-ink-100 px-4 py-3">
            <span className="text-sm font-bold text-ink-900">Actions</span>
            {terminees > 0 && (
              <button type="button" onClick={viderTerminees} className="text-xs font-medium text-ink-400 transition hover:text-brand-700">
                Effacer les terminées
              </button>
            )}
          </div>
          <div className="max-h-96 divide-y divide-ink-100 overflow-y-auto">
            {taches.length === 0 ? (
              <p className="px-4 py-8 text-center text-sm text-ink-400">Aucune action en cours.</p>
            ) : (
              taches.map((t) => <Ligne key={t.id} tache={t} onOuvrir={ouvrir} onRetirer={retirer} />)
            )}
          </div>
        </div>
      )}
    </div>
  )
}
