import { useState } from 'react'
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
      setResultats(data.resultats ?? [])
      if ((data.resultats ?? []).length === 0) {
        setMessage(`Aucun élève nommé « ${nom} » au registre national.`)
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

      {resultats.length > 0 && (
        <div className="mt-2 rounded-xl border border-brand-200 bg-brand-50/50 p-2">
          <div className="mb-2 flex items-center justify-between gap-2 px-1">
            <p className="text-[11px] font-semibold tracking-wide text-ink-500 uppercase">
              {resultats.length} résultat{resultats.length > 1 ? 's' : ''} au registre — choisissez l’élève
            </p>
            <button
              type="button"
              onClick={() => setResultats([])}
              disabled={enregistrement}
              title="Fermer les résultats"
              aria-label="Fermer les résultats du registre"
              className="inline-flex h-7 w-7 shrink-0 items-center justify-center rounded-lg text-ink-500 transition hover:bg-brand-100 hover:text-ink-900 disabled:opacity-50"
            >
              <span aria-hidden="true" className="material-symbols-rounded text-[18px]">
                close
              </span>
            </button>
          </div>
          <div className="flex max-h-56 flex-col gap-1 overflow-y-auto">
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
                  {/* Classe, date de naissance et sexe : de quoi départager
                      deux homonymes sans ouvrir le registre à côté. */}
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
        </div>
      )}
    </div>
  )
}
