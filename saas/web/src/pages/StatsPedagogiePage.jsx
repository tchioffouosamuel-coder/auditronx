import { useCallback, useEffect, useState } from 'react'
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

export default function StatsPedagogiePage() {
  const [annees, setAnnees] = useState([])
  const [trimestre, setTrimestre] = useState(1)
  const [annee, setAnnee] = useState('')
  const [data, setData] = useState(null)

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

  return (
    <div>
      <h1 className="page-title mb-1">Statistiques pédagogiques</h1>
      <p className="page-subtitle mb-4">
        Recouvrement du programme, réussite et assiduité des élèves, par matière de votre périmètre.
      </p>

      <div className="mb-4 flex flex-wrap items-end gap-3">
        <label className="text-sm">
          <span className="mb-1 block text-ink-700">Trimestre</span>
          <select
            value={trimestre}
            onChange={(e) => setTrimestre(Number(e.target.value))}
            className="field w-32 py-2"
          >
            {[1, 2, 3].map((t) => (
              <option key={t} value={t}>
                Trimestre {t}
              </option>
            ))}
          </select>
        </label>
        <label className="text-sm">
          <span className="mb-1 block text-ink-700">Année</span>
          <select value={annee} onChange={(e) => setAnnee(e.target.value)} className="field w-40 py-2">
            <option value="">En cours</option>
            {annees.map((a) => (
              <option key={a} value={a}>
                {a}
              </option>
            ))}
          </select>
        </label>
      </div>

      {!data ? (
        <LoadingState />
      ) : data.disciplines.length === 0 ? (
        <div className="card p-6 text-sm text-ink-500">Aucune donnée pour ce trimestre.</div>
      ) : (
        <div className="card overflow-hidden">
          <table className="w-full text-sm">
            <thead className="bg-brand-50/80 text-xs font-bold tracking-wide text-ink-500 uppercase">
              <tr>
                <th className="px-4 py-2.5 text-left">Matière</th>
                <th className="px-4 py-2.5 text-left" title="Leçons déclarées faites / planifiées">
                  Recouvrement
                </th>
                <th className="px-4 py-2.5 text-left" title="Notes ≥ seuil de réussite / notes saisies">
                  Réussite
                </th>
                <th className="px-4 py-2.5 text-right" title="Absences d’élèves pointées en séance">
                  Absences
                </th>
              </tr>
            </thead>
            <tbody className="divide-y divide-ink-100">
              {data.disciplines.map((d) => (
                <tr key={d.discipline_id} className="hover:bg-brand-50/40">
                  <td className="px-4 py-2.5">
                    <span className="font-semibold text-ink-900">{d.code}</span>
                    <span className="ml-2 text-ink-500">{d.nom}</span>
                  </td>
                  <td className="px-4 py-2.5">
                    <Taux valeur={d.recouvrement.taux} />
                    <span className="text-xs text-ink-400">
                      {d.recouvrement.realisees} / {d.recouvrement.planifiees} leçon(s)
                    </span>
                  </td>
                  <td className="px-4 py-2.5">
                    <Taux valeur={d.reussite.taux} />
                    <span className="text-xs text-ink-400">
                      {d.reussite.reussis} / {d.reussite.notes} note(s)
                    </span>
                  </td>
                  <td className="px-4 py-2.5 text-right font-semibold tabular-nums text-ink-800">
                    {d.assiduite.absences}
                  </td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      )}
    </div>
  )
}
