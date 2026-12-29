import { useTaches } from '../../context/TachesContext'

/** Couleur et icône de la barre selon l'état de la tâche. */
const ETATS = {
  en_cours: { barre: 'bg-brand-600', icone: 'progress_activity', anim: 'animate-spin', teinte: 'text-brand-600' },
  termine: { barre: 'bg-brand-600', icone: 'check_circle', anim: '', teinte: 'text-brand-600' },
  erreur: { barre: 'bg-red-500', icone: 'error', anim: '', teinte: 'text-red-600' },
}

/**
 * Modale de progression de la tâche active. « Réduire » la renvoie en
 * arrière-plan (la tâche continue, suivie depuis le bouton de la topbar) ;
 * une fois terminée ou en échec, « Fermer » la retire de l'affichage.
 */
export default function ProgressModale() {
  const { tacheActive, reduire, fermerActif } = useTaches()
  if (!tacheActive) return null

  const etat = ETATS[tacheActive.statut] ?? ETATS.en_cours
  const pct = Math.round((tacheActive.progression ?? 0) * 100)
  const enCours = tacheActive.statut === 'en_cours'

  return (
    <div className="animate-fade-in fixed inset-0 z-50 flex items-end justify-center bg-brand-950/40 p-0 backdrop-blur-sm sm:items-center sm:p-4">
      <div className="flex w-full max-w-md flex-col rounded-t-2xl bg-white shadow-float sm:rounded-2xl">
        <div className="flex items-start justify-between gap-3 border-b border-ink-100 px-6 py-4">
          <div className="flex min-w-0 items-start gap-2.5">
            <span aria-hidden="true" className={`material-symbols-rounded text-[22px] ${etat.teinte} ${etat.anim}`}>
              {etat.icone}
            </span>
            <div className="min-w-0">
              <h2 className="truncate text-base font-bold text-ink-900">{tacheActive.titre}</h2>
              {tacheActive.sousTitre && <p className="truncate text-xs text-ink-500">{tacheActive.sousTitre}</p>}
            </div>
          </div>
          <button
            onClick={reduire}
            aria-label="Réduire"
            title="Réduire (continuer en arrière-plan)"
            className="-mr-2 shrink-0 rounded-xl p-1.5 text-ink-400 transition hover:bg-ink-50 hover:text-ink-700"
          >
            <span aria-hidden="true" className="material-symbols-rounded text-[20px]">remove</span>
          </button>
        </div>

        <div className="space-y-3 px-6 py-5">
          <div className="h-2.5 w-full overflow-hidden rounded-full bg-ink-100">
            <div
              className={`h-full rounded-full transition-[width] duration-300 ${etat.barre}`}
              style={{ width: `${tacheActive.statut === 'erreur' ? 100 : pct}%` }}
            />
          </div>
          <div className="flex items-center justify-between text-sm">
            <span className="truncate text-ink-600">{tacheActive.etape}</span>
            {enCours && <span className="shrink-0 font-semibold tabular-nums text-ink-900">{pct}%</span>}
          </div>
          {tacheActive.statut === 'erreur' && (
            <div className="rounded-lg bg-red-50 px-3 py-2 text-sm text-red-700">{tacheActive.erreur}</div>
          )}
        </div>

        <div className="flex justify-end gap-2 border-t border-ink-100 px-6 py-3">
          {enCours ? (
            <button type="button" onClick={reduire} className="btn-secondary">
              Continuer en arrière-plan
            </button>
          ) : (
            <button type="button" onClick={fermerActif} className="btn-primary">
              Fermer
            </button>
          )}
        </div>
      </div>
    </div>
  )
}
