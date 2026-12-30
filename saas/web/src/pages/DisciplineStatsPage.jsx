import TableScroll from '../components/TableScroll'
import SelectField from '../components/SelectField'
import { useCallback, useEffect, useState } from 'react'
import { useNavigate, useParams } from 'react-router-dom'
import LoadingState from '../components/LoadingState'
import api from '../lib/api'

/** Barre de taux colorée (rouge → ambre → vert). */
function Taux({ valeur, suffixe = '%' }) {
  if (valeur === null || valeur === undefined) return <span className="text-ink-300">—</span>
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

function Tuile({ libelle, valeur, ton = 'neutre' }) {
  const tons = {
    neutre: 'text-ink-900',
    brand: 'text-brand-700',
    vert: 'text-green-700',
    rouge: 'text-red-600',
  }
  return (
    <div className="card p-4">
      <div className="text-xs font-semibold uppercase tracking-wide text-ink-400">{libelle}</div>
      <div className={`mt-1 text-2xl font-bold tabular-nums ${tons[ton]}`}>{valeur}</div>
    </div>
  )
}

function Classement({ titre, eleves, ton }) {
  return (
    <div className="card overflow-hidden">
      <div className="border-b border-ink-100 px-4 py-3 text-sm font-bold text-ink-900">{titre}</div>
      {eleves.length === 0 ? (
        <p className="p-4 text-sm text-ink-500">Aucune note.</p>
      ) : (
        <TableScroll>
          <table className="w-full text-sm">
            <tbody className="divide-y divide-ink-100">
              {eleves.map((e, i) => (
                <tr key={`${e.inscription_id}-${i}`} className="hover:bg-ink-50">
                  <td className="w-8 px-4 py-2 text-ink-400 tabular-nums">{i + 1}</td>
                  <td className="px-2 py-2">
                    <div className="font-medium text-ink-900">{e.eleve}</div>
                    <div className="text-xs text-ink-500">{e.classe}</div>
                  </td>
                  <td className={`px-4 py-2 text-right text-base font-bold tabular-nums ${ton}`}>
                    {String(e.moyenne).replace('.', ',')}
                  </td>
                </tr>
              ))}
            </tbody>
          </table>
        </TableScroll>
      )}
    </div>
  )
}

function ClassementAssiduite({ titre, eleves, ton }) {
  return (
    <div className="card overflow-hidden">
      <div className="border-b border-ink-100 px-4 py-3 text-sm font-bold text-ink-900">{titre}</div>
      {eleves.length === 0 ? (
        <p className="p-4 text-sm text-ink-500">Aucun pointage.</p>
      ) : (
        <TableScroll>
          <table className="w-full text-sm">
            <tbody className="divide-y divide-ink-100">
              {eleves.map((e, i) => (
                <tr key={`${e.inscription_id}-${i}`} className="hover:bg-ink-50">
                  <td className="w-8 px-4 py-2 text-ink-400 tabular-nums">{i + 1}</td>
                  <td className="px-2 py-2">
                    <div className="font-medium text-ink-900">{e.eleve}</div>
                    <div className="text-xs text-ink-500">
                      {e.classe} · {e.absences} abs. / {e.pointages} pointage(s)
                    </div>
                  </td>
                  <td className={`px-4 py-2 text-right text-base font-bold tabular-nums ${ton}`}>{e.taux}%</td>
                </tr>
              ))}
            </tbody>
          </table>
        </TableScroll>
      )}
    </div>
  )
}

export default function DisciplineStatsPage() {
  const { id } = useParams()
  const navigate = useNavigate()
  const [annees, setAnnees] = useState([])
  const [trimestre, setTrimestre] = useState(1)
  const [annee, setAnnee] = useState('')
  const [data, setData] = useState(null)

  useEffect(() => {
    api.get('/eleves/annees').then(({ data }) => setAnnees(data)).catch(() => {})
  }, [])

  const charger = useCallback(async () => {
    setData(null)
    const { data } = await api.get(`/disciplines/${id}/stats`, {
      params: { trimestre, ...(annee ? { annee } : {}) },
    })
    setData(data)
  }, [id, trimestre, annee])

  useEffect(() => {
    charger()
  }, [charger])

  return (
    <div>
      <button type="button" onClick={() => navigate('/disciplines')} className="btn-ghost mb-2 inline-flex items-center gap-1 text-sm">
        ← Disciplines
      </button>

      <h1 className="page-title mb-1">{data ? data.discipline.nom : 'Discipline'}</h1>
      <p className="page-subtitle mb-4">
        {data?.discipline.code}
        {data && data.discipline.specialites.length > 0 && (
          <span> · {data.discipline.specialites.map((s) => s.code).join(', ')}</span>
        )}
        {data && data.discipline.departements?.length > 0 && (
          <span> · Dépt. {data.discipline.departements.map((d) => d.code).join(', ')}</span>
        )}
      </p>

      <div className="mb-4 flex flex-wrap items-end gap-3">
        <label className="text-sm">
          <span className="mb-1 block text-ink-700">Trimestre</span>
          <SelectField value={trimestre} onChange={(e) => setTrimestre(Number(e.target.value))} className="field w-32 py-2">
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

      {!data ? (
        <LoadingState />
      ) : (
        <div className="space-y-6">
          {/* Statistiques disciplinaires : les notes de la matière. */}
          <section>
            <h2 className="mb-2 text-sm font-bold uppercase tracking-wide text-ink-500">Notes de la matière</h2>
            <div className="grid grid-cols-2 gap-3 sm:grid-cols-5">
              <Tuile libelle="Élèves notés" valeur={data.notes.nb_eleves} />
              <Tuile libelle="Moyenne" valeur={data.notes.moyenne != null ? String(data.notes.moyenne).replace('.', ',') : '—'} ton="brand" />
              <Tuile libelle="Meilleure" valeur={data.notes.max != null ? String(data.notes.max).replace('.', ',') : '—'} ton="vert" />
              <Tuile libelle="Plus basse" valeur={data.notes.min != null ? String(data.notes.min).replace('.', ',') : '—'} ton="rouge" />
              <Tuile libelle="Réussite" valeur={data.notes.taux_reussite != null ? `${data.notes.taux_reussite}%` : '—'} />
            </div>
          </section>

          {/* Meilleurs / plus faibles élèves. */}
          <section className="grid gap-4 lg:grid-cols-2">
            <Classement titre="Meilleurs élèves" eleves={data.notes.meilleurs} ton="text-green-700" />
            <Classement titre="Élèves les plus faibles" eleves={data.notes.faibles} ton="text-red-600" />
          </section>

          {/* Assiduité des élèves dans la matière (stricte). */}
          <section>
            <h2 className="mb-2 text-sm font-bold uppercase tracking-wide text-ink-500">Assiduité des élèves</h2>
            <div className="grid gap-4 lg:grid-cols-2">
              <ClassementAssiduite titre="Les plus assidus" eleves={data.assiduite_eleves.assidus} ton="text-green-700" />
              <ClassementAssiduite titre="Les moins assidus" eleves={data.assiduite_eleves.moins_assidus} ton="text-red-600" />
            </div>
          </section>

          {/* Statistiques pédagogiques par classe. */}
          <section>
            <h2 className="mb-2 text-sm font-bold uppercase tracking-wide text-ink-500">
              Suivi pédagogique par classe
            </h2>
            {data.pedagogique.length === 0 ? (
              <div className="card p-6 text-sm text-ink-500">
                Cette matière n’est rattachée à aucune classe.
              </div>
            ) : (
              <div className="card overflow-hidden">
                <TableScroll>
                  <table className="w-full min-w-[40rem] text-sm">
                    <thead className="border-b border-ink-100 bg-white text-left text-xs font-bold uppercase tracking-wide text-ink-500">
                      <tr>
                        <th className="px-4 py-3">Classe</th>
                        <th className="px-4 py-3" title="Leçons déclarées faites / planifiées">
                          Recouvrement
                        </th>
                        <th className="px-4 py-3" title="Notes ≥ seuil de réussite / notes saisies">
                          Réussite
                        </th>
                        <th className="px-4 py-3" title="Présences / séances pointées (assiduité stricte)">Assiduité</th>
                      </tr>
                    </thead>
                    <tbody className="divide-y divide-ink-100">
                      {data.pedagogique.map((c) => (
                        <tr key={c.classe_id} className="hover:bg-brand-50/40">
                          <td className="px-4 py-2.5 font-semibold text-ink-900">{c.classe}</td>
                          <td className="px-4 py-2.5">
                            <Taux valeur={c.recouvrement.taux} />
                            <span className="text-xs text-ink-400">
                              {c.recouvrement.realisees} / {c.recouvrement.planifiees} leçon(s)
                            </span>
                          </td>
                          <td className="px-4 py-2.5">
                            <Taux valeur={c.reussite.taux} />
                            <span className="text-xs text-ink-400">
                              {c.reussite.reussis} / {c.reussite.notes} note(s)
                            </span>
                          </td>
                          <td className="px-4 py-2.5">
                            <Taux valeur={c.assiduite.taux} />
                            <span className="text-xs text-ink-400">
                              {c.assiduite.absences} abs. / {c.assiduite.pointages} pointage(s)
                            </span>
                          </td>
                        </tr>
                      ))}
                    </tbody>
                  </table>
                </TableScroll>
              </div>
            )}
          </section>
        </div>
      )}
    </div>
  )
}