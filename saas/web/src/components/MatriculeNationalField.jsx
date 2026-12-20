import { useRef, useState } from 'react'
import { createPortal } from 'react-dom'
import api from '../lib/api'

/**
 * Champ « matricule national » avec recherche au registre national.
 *
 * Le matricule national est attribué par le ministère : il ne se devine pas,
 * il se recopie depuis la liste officielle. Le saisir à la main pour chaque
 * élève est long, et une erreur d'un chiffre ne se voit pas à la relecture.
 * Le bouton interroge donc le registre avec le nom déjà saisi dans le
 * formulaire et propose les candidats ; c'est l'utilisateur qui choisit — un
 * homonyme dans l'établissement voisin est la règle, pas l'exception, et
 * aucune heuristique ne vaut sa relecture de la classe et de la date de
 * naissance.
 *
 * La saisie directe reste possible : le registre peut être injoignable, et un
 * élève tout juste inscrit peut n'y figurer pas encore.
 */
export default function MatriculeNationalField({
  value,
  setValue,
  erreur,
  nomChamps = ['nom', 'prenoms'],
  values = {},
  displayOnly = false,
}) {
  const [resultats, setResultats] = useState([])
  const [recherche, setRecherche] = useState(false)
  const [enregistrement, setEnregistrement] = useState(false)
  const [message, setMessage] = useState(null)
  // Position de la modale draggable des résultats, et décalage de prise.
  const [pos, setPos] = useState({ x: 0, y: 0 })
  const dragOffset = useRef(null)

  function onDragStart(e) {
    dragOffset.current = { dx: e.clientX - pos.x, dy: e.clientY - pos.y }
    window.addEventListener('pointermove', onDragMove)
    window.addEventListener('pointerup', onDragEnd)
  }
  function onDragMove(e) {
    if (!dragOffset.current) return
    setPos({ x: e.clientX - dragOffset.current.dx, y: e.clientY - dragOffset.current.dy })
  }
  function onDragEnd() {
    dragOffset.current = null
    window.removeEventListener('pointermove', onDragMove)
    window.removeEventListener('pointerup', onDragEnd)
  }

  const nom = nomChamps
    .map((cle) => String(values[cle] ?? '').trim())
    .filter(Boolean)
    .join(' ')

  async function chercher() {
    if (nom.length < 2) {
      setResultats([])
      setMessage('Renseignez d’abord le nom de l’élève.')
      return
    }

    setRecherche(true)
    setMessage(null)
    try {
      const { data } = await api.get('/matricule-national/recherche', { params: { nom } })
      const trouves = data.resultats ?? []
      setResultats(trouves)
      if (trouves.length === 0) {
        setMessage(`Aucun élève nommé « ${nom} » au registre national.`)
      } else {
        // Ouvre la modale à peu près centrée ; elle est ensuite déplaçable.
        setPos({ x: Math.max(16, Math.round((window.innerWidth - 360) / 2)), y: 110 })
      }
    } catch (error) {
      setResultats([])
      setMessage(
        error.response?.data?.message ?? 'Le registre national est injoignable. Saisissez le matricule à la main.',
      )
    } finally {
      setRecherche(false)
    }
  }

  async function appliquer(resultat) {
    setEnregistrement(true)
    setMessage(null)
    try {
      await setValue(resultat.matricule_national)
      setResultats([])
    } catch (error) {
      setMessage(error.response?.data?.message ?? "Impossible d'enregistrer le matricule national.")
    } finally {
      setEnregistrement(false)
    }
  }

  if (displayOnly && value) {
    return <span>{value}</span>
  }

  return (
    <div>
      <div className="flex items-start gap-2">
        {!displayOnly && (
          <input
            type="text"
            value={value ?? ''}
            onChange={(e) => setValue(e.target.value)}
            aria-invalid={erreur ? true : undefined}
            className={`field w-full ${erreur ? 'border-red-300' : ''}`}
          />
        )}
        <button
          type="button"
          onClick={chercher}
          disabled={recherche || enregistrement}
          title="Rechercher au registre national"
          className="btn-secondary shrink-0 py-2.5"
        >
          {recherche || enregistrement ? (
            <span
              aria-hidden="true"
              className="h-4 w-4 animate-spin rounded-full border-2 border-brand-200 border-t-brand-700"
            />
          ) : (
            <span aria-hidden="true" className="material-symbols-rounded text-[18px]">
              search
            </span>
          )}
          {recherche ? 'Recherche…' : enregistrement ? 'Enregistrement…' : 'Rechercher'}
        </button>
      </div>

      {message && <p className="mt-1 text-xs font-medium text-ink-500">{message}</p>}

      {/* Résultats dans une petite modale DÉPLAÇABLE : plutôt qu'injectés dans
          la ligne (qui en bousculait la mise en page). Pas d'overlay plein
          écran — z-index modéré, comme le reste du contenu — mais une ombre
          marquée dessine ses contours pour qu'on la distingue. */}
      {resultats.length > 0 && createPortal(
        <div
          className="fixed z-[60] w-[360px] max-w-[92vw] overflow-hidden rounded-xl border border-brand-200 bg-white shadow-2xl ring-1 ring-black/10"
          style={{ left: pos.x, top: pos.y }}
        >
          <div
            onPointerDown={onDragStart}
            className="flex cursor-move touch-none items-center justify-between gap-2 border-b border-brand-100 bg-brand-50 px-3 py-2 select-none"
          >
            <span className="flex items-center gap-1.5 text-[11px] font-semibold tracking-wide text-ink-600 uppercase">
              <span aria-hidden="true" className="material-symbols-rounded text-[16px] text-ink-400">drag_indicator</span>
              {resultats.length} résultat{resultats.length > 1 ? 's' : ''} — choisissez l’élève
            </span>
            <button
              type="button"
              onClick={() => setResultats([])}
              disabled={enregistrement}
              title="Fermer"
              aria-label="Fermer les résultats du registre"
              className="inline-flex h-6 w-6 shrink-0 items-center justify-center rounded-lg text-ink-500 transition hover:bg-brand-100 hover:text-ink-900 disabled:opacity-50"
            >
              <span aria-hidden="true" className="material-symbols-rounded text-[18px]">close</span>
            </button>
          </div>
          <div className="flex max-h-72 flex-col gap-1 overflow-y-auto p-2">
            {resultats.map((resultat, index) => (
              <button
                type="button"
                key={`${resultat.matricule_national}-${index}`}
                onClick={() => appliquer(resultat)}
                className="flex w-full items-start justify-between gap-3 rounded-lg border border-brand-100 bg-white px-3 py-2 text-left transition hover:border-brand-300 hover:bg-brand-50"
              >
                <span className="min-w-0">
                  <span className="block truncate text-sm font-medium text-ink-900">
                    {resultat.nom_complet || resultat.etablissement || 'Élève'}
                  </span>
                  <span className="mt-0.5 block truncate text-xs text-ink-500">
                    {[resultat.classe, resultat.date_naissance, resultat.sexe].filter(Boolean).join(' · ') || '—'}
                  </span>
                </span>
                <span className="shrink-0 rounded-lg bg-brand-100 px-2 py-1 font-mono text-[11px] font-semibold text-brand-700">
                  {resultat.matricule_national}
                </span>
              </button>
            ))}
          </div>
        </div>,
        document.body,
      )}
    </div>
  )
}
