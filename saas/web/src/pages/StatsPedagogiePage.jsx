import SelectField from '../components/SelectField'
import { Fragment, useCallback, useEffect, useMemo, useState } from 'react'
import LoadingState from '../components/LoadingState'
import api from '../lib/api'

/** Barre de taux colorée selon le niveau (rouge → ambre → vert). */
function Taux({ valeur, suffixe = '%' }) {
  if (valeur === null || valeur === undefined) {
    return <span className="text-ink-300">—</span>
  }
  const couleur = valeur >= 75 ? 'bg-green-500' : valeur >= 50 ? 'bg-amber-500' : 'bg-red-500'
  const texte = valeur >= 75 ? 'text-green-700' : valeur >= 50 ? 'text-amber-700' : 'text-red-700'
  return (
    <div className="flex items-center gap-2">
      <div className="h-2 w-16 overflow-hidden rounded-full bg-ink-100">
        <div className={`h-full ${couleur}`} style={{ width: `${Math.min(100, valeur)}%` }} />
      </div>
      <span className={`text-sm font-semibold tabular-nums ${texte}`}>
        {valeur}
        {suffixe}
      </span>
    </div>
  )
}

// Les quatre regroupements proposés. Le champ porté par chaque ligne sert de
// clé de groupe ; la dimension « classe » affiche la matière seule, les autres
// préfixent la classe (une matière revient dans plusieurs classes).
const DIMENSIONS = [
  ['section', 'Par section'],
  ['cycle', 'Par cycle'],
  ['specialite', 'Par spécialité'],
  ['classe', 'Par classe'],
]

export default function StatsPedagogiePage() {
  const [annees, setAnnees] = useState([])
  const [trimestre, setTrimestre] = useState(1)
  const [annee, setAnnee] = useState('')
  const [data, setData] = useState(null)
  const [dimension, setDimension] = useState('classe')
  const [recherche, setRecherche] = useState('')
  const [ouverts, setOuverts] = useState(() => new Set())

  useEffect(() => {
    api.get('/eleves/annees').then(({ data }) => setAnnees(data)).catch(() => {})
  }, [])

  const charger = useCallback(async () => {
    setData(null)
    const { data } = await api.get('/stats/pedagogie', {
      params: { trimestre, ...(annee ? { annee } : {}) },
    })
    setData(data)
  }, [trimestre, annee])

  useEffect(() => {
    charger()
  }, [charger])

  function basculer(cle) {
    setOuverts((set) => {
      const copie = new Set(set)
      copie.has(cle) ? copie.delete(cle) : copie.add(cle)
      return copie
    })
  }

  const groupes = useMemo(() => {
    if (!data) return []
    const terme = recherche.trim().toLowerCase()
    const map = new Map()
    for (const ligne of data.lignes) {
      const correspond =
        !terme ||
        `${ligne.classe} ${ligne.code} ${ligne.nom} ${ligne[dimension]}`.toLowerCase().includes(terme)
      if (!correspond) continue
      const cle = ligne[dimension] || '—'
      if (!map.has(cle)) map.set(cle, [])
      map.get(cle).push(ligne)
    }
    return [...map.entries()]
      .map(([nom, items]) => ({
        nom,
        items: items
          .slice()
          .sort((a, b) => `${a.classe} ${a.nom}`.localeCompare(`${b.classe} ${b.nom}`, 'fr')),
      }))
      .sort((a, b) => a.nom.localeCompare(b.nom, 'fr'))
  }, [data, dimension, recherche])

  return (
    <div>
      <h1 className="page-title mb-1">Statistiques pédagogiques</h1>
      <p className="page-subtitle mb-4">
        Recouvrement du programme, réussite et assiduité des élèves. Regroupez par section, cycle, spécialité ou classe —
        toutes les classes et leurs matières figurent, même sans donnée.
      </p>

      <div className="mb-4 flex flex-wrap items-end gap-3">
        <label className="text-sm">
          <span className="mb-1 block text-ink-700">Trimestre</span>
          <SelectField
            value={trimestre}
            onChange={(e) => setTrimestre(Number(e.target.value))}
            className="field w-32 py-2"
          >
            {[1, 2, 3].map((t) => (
              <option key={t} value={t}>
                Trimestre {t}
              </option>
            ))}
          </SelectField>
        </label>
        <label className="text-sm">
          <span className="mb-1 block text-ink-700">Année</span>
          <SelectField value={annee} onChange={(e) => setAnnee(e.target.value)} className="field w-40 py-2">
            <option value="">En cours</option>
            {annees.map((a) => (
              <option key={a} value={a}>
                {a}
              </option>
            ))}
          </SelectField>
        </label>
      </div>

      <div className="mb-4 inline-flex flex-wrap rounded-xl border border-ink-100 bg-white p-1 text-sm">
        {DIMENSIONS.map(([cle, label]) => (
          <button
            key={cle}
            type="button"
            onClick={() => setDimension(cle)}
            className={`rounded-lg px-4 py-1.5 font-medium transition ${dimension === cle ? 'bg-brand-700 text-white' : 'text-ink-600 hover:bg-ink-50'}`}
          >
            {label}
          </button>
        ))}
      </div>

      {!data ? (
        <LoadingState />
      ) : (
        <>
          <div className="relative mb-3 w-full max-w-sm">
            <span
              aria-hidden="true"
              className="material-symbols-rounded absolute top-1/2 left-3 -translate-y-1/2 text-[18px] text-ink-300"
            >
              search
            </span>
            <input
              type="search"
              value={recherche}
              onChange={(e) => setRecherche(e.target.value)}
              placeholder="Rechercher une classe, une matière…"
              className="field w-full py-2 pl-9"
            />
          </div>

          {groupes.length === 0 ? (
            <div className="card p-6 text-sm text-ink-500">Aucune donnée pour ce trimestre.</div>
          ) : (
            <div className="card overflow-hidden">
              <div className="overflow-x-auto">
                <table className="w-full min-w-[40rem] text-sm">
                  <thead className="border-b border-ink-100 bg-white text-left text-xs font-bold tracking-wide text-ink-500 uppercase">
                    <tr>
                      <th className="px-4 py-3">Matière</th>
                      <th className="px-4 py-3" title="Leçons déclarées faites / planifiées">
                        Recouvrement
                      </th>
                      <th className="px-4 py-3" title="Notes ≥ seuil de réussite / notes saisies">
                        Réussite
                      </th>
                      <th className="px-4 py-3" title="Présences / séances pointées (assiduité stricte)">
                        Assiduité
                      </th>
                    </tr>
                  </thead>
                  <tbody className="divide-y divide-ink-100">
                    {groupes.map((groupe) => {
                      const ouvert = ouverts.has(groupe.nom)
                      return (
                        <Fragment key={groupe.nom}>
                          <tr
                            onClick={() => basculer(groupe.nom)}
                            className="cursor-pointer bg-ink-50/60 transition-colors hover:bg-ink-100/70"
                          >
                            <td colSpan={4} className="px-4 py-2.5 font-semibold text-ink-900">
                              <span className="inline-flex items-center gap-1.5">
                                <span
                                  aria-hidden="true"
                                  className={`material-symbols-rounded text-[18px] text-ink-400 transition-transform ${ouvert ? 'rotate-90' : ''}`}
                                >
                                  chevron_right
                                </span>
                                {groupe.nom}
                                <span className="font-normal text-ink-400">
                                  · {groupe.items.length} matière{groupe.items.length > 1 ? 's' : ''}
                                </span>
                              </span>
                            </td>
                          </tr>
                          {ouvert &&
                            groupe.items.map((l) => (
                              <tr key={`${l.classe_id}-${l.discipline_id}`} className="hover:bg-brand-50/40">
                                <td className="px-4 py-2.5 pl-10">
                                  {dimension !== 'classe' && (
                                    <span className="mr-2 rounded bg-brand-50 px-1.5 py-0.5 text-xs font-semibold text-brand-700">
                                      {l.classe}
                                    </span>
                                  )}
                                  <span className="font-semibold text-ink-900">{l.code}</span>
                                  <span className="ml-2 text-ink-500">{l.nom}</span>
                                </td>
                                <td className="px-4 py-2.5">
                                  <Taux valeur={l.recouvrement.taux} />
                                  <span className="text-xs text-ink-400">
                                    {l.recouvrement.realisees} / {l.recouvrement.planifiees} leçon(s)
                                  </span>
                                </td>
                                <td className="px-4 py-2.5">
                                  <Taux valeur={l.reussite.taux} />
                                  <span className="text-xs text-ink-400">
                                    {l.reussite.reussis} / {l.reussite.notes} note(s)
                                  </span>
                                </td>
                                <td className="px-4 py-2.5">
                                  <Taux valeur={l.assiduite.taux} />
                                  <span className="text-xs text-ink-400">
                                    {l.assiduite.absences} abs. / {l.assiduite.pointages} pointage(s)
                                  </span>
                                </td>
                              </tr>
                            ))}
                        </Fragment>
                      )
                    })}
                  </tbody>
                </table>
              </div>
            </div>
          )}
        </>
      )}
    </div>
  )
}