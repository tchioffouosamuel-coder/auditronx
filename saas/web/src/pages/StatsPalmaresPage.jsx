import TableScroll from '../components/TableScroll'
import SelectField from '../components/SelectField'
import { useCallback, useEffect, useState } from 'react'
import LoadingState from '../components/LoadingState'
import api from '../lib/api'
import fetchAllPages from '../lib/fetchAllPages'
import { downloadFile } from '../lib/download'
import { notify } from '../lib/swal'

const virgule = (v) => (v === null || v === undefined ? '—' : String(v).replace('.', ','))

export default function StatsPalmaresPage() {
  const [annees, setAnnees] = useState([])
  const [classes, setClasses] = useState([])
  const [disciplines, setDisciplines] = useState([])
  const [trimestre, setTrimestre] = useState(1)
  const [annee, setAnnee] = useState('')
  const [classe, setClasse] = useState('')
  const [discipline, setDiscipline] = useState('')
  const [presentation, setPresentation] = useState('global')
  const [systeme, setSysteme] = useState('')
  const [top, setTop] = useState(10)
  const [data, setData] = useState(null)
  const [busyExport, setBusyExport] = useState(false)

  useEffect(() => {
    api.get('/eleves/annees').then(({ data }) => setAnnees(data)).catch(() => {})
    fetchAllPages('/classes').then(setClasses).catch(() => {})
    fetchAllPages('/disciplines').then(setDisciplines).catch(() => {})
  }, [])

  const params = useCallback(
    () => ({
      trimestre,
      presentation,
      top,
      ...(annee ? { annee } : {}),
      ...(classe ? { classe } : {}),
      ...(discipline ? { discipline } : {}),
      ...(systeme ? { systeme } : {}),
    }),
    [trimestre, presentation, top, annee, classe, discipline, systeme],
  )

  const charger = useCallback(async () => {
    setData(null)
    const { data } = await api.get('/stats/palmares', { params: params() })
    setData(data)
  }, [params])

  useEffect(() => {
    charger()
  }, [charger])

  async function exporter(format) {
    setBusyExport(true)
    try {
      const qs = new URLSearchParams({ ...params(), format }).toString()
      await downloadFile(`/stats/palmares/export?${qs}`, `palmares-T${trimestre}.${format}`)
    } catch {
      notify("L'export a échoué.", { icon: 'error' })
    } finally {
      setBusyExport(false)
    }
  }

  return (
    <div>
      <h1 className="page-title mb-1">Palmarès des élèves</h1>
      <p className="page-subtitle mb-4">
        Classement des élèves par moyenne générale ou par matière, pour une classe ou tout l’établissement, en un
        classement général ou par classe.
      </p>

      <div className="mb-4 flex flex-wrap items-end gap-3">
        <label className="text-sm">
          <span className="mb-1 block text-ink-700">Trimestre</span>
          <SelectField value={trimestre} onChange={(e) => setTrimestre(Number(e.target.value))} className="field w-28 py-2">
            {[1, 2, 3].map((t) => (
              <option key={t} value={t}>Trimestre {t}</option>
            ))}
          </SelectField>
        </label>
        <label className="text-sm">
          <span className="mb-1 block text-ink-700">Année</span>
          <SelectField value={annee} onChange={(e) => setAnnee(e.target.value)} className="field w-36 py-2">
            <option value="">En cours</option>
            {annees.map((a) => (
              <option key={a} value={a}>{a}</option>
            ))}
          </SelectField>
        </label>
        <label className="text-sm">
          <span className="mb-1 block text-ink-700">Critère</span>
          <SelectField value={discipline} onChange={(e) => setDiscipline(e.target.value)} className="field w-52 py-2">
            <option value="">Moyenne générale</option>
            {disciplines.map((d) => (
              <option key={d.id} value={d.id}>{d.nom}</option>
            ))}
          </SelectField>
        </label>
        <label className="text-sm">
          <span className="mb-1 block text-ink-700">Classe</span>
          <SelectField value={classe} onChange={(e) => setClasse(e.target.value)} className="field w-44 py-2">
            <option value="">Toutes les classes</option>
            {classes.map((c) => (
              <option key={c.id} value={c.id}>{c.nom || c.code}</option>
            ))}
          </SelectField>
        </label>
        <label className="text-sm">
          <span className="mb-1 block text-ink-700">Système de notation</span>
          <SelectField value={systeme} onChange={(e) => setSysteme(e.target.value)} className="field w-40 py-2">
            <option value="">Tous les systèmes</option>
            <option value="apc">APC (/100)</option>
            <option value="classique">Classique (/20)</option>
          </SelectField>
        </label>
        <label className="text-sm">
          <span className="mb-1 block text-ink-700">Présentation</span>
          <SelectField value={presentation} onChange={(e) => setPresentation(e.target.value)} className="field w-40 py-2">
            <option value="global">Classement général</option>
            <option value="classe">Par classe</option>
          </SelectField>
        </label>
        <label className="text-sm">
          <span className="mb-1 block text-ink-700">Places</span>
          <SelectField value={top} onChange={(e) => setTop(Number(e.target.value))} className="field w-28 py-2">
            {[5, 10, 20, 50, 500].map((n) => (
              <option key={n} value={n}>{n === 500 ? 'Toutes' : `Top ${n}`}</option>
            ))}
          </SelectField>
        </label>
        <div className="ml-auto flex items-end gap-2">
          <button type="button" disabled={busyExport} onClick={() => exporter('xlsx')} className="rounded-xl bg-green-600 px-3.5 py-2 text-sm font-semibold text-white shadow-sm transition hover:bg-green-700 disabled:opacity-60">Excel</button>
          <button type="button" disabled={busyExport} onClick={() => exporter('docx')} className="rounded-xl bg-blue-600 px-3.5 py-2 text-sm font-semibold text-white shadow-sm transition hover:bg-blue-700 disabled:opacity-60">Word</button>
          <button type="button" disabled={busyExport} onClick={() => exporter('pdf')} className="rounded-xl bg-red-600 px-3.5 py-2 text-sm font-semibold text-white shadow-sm transition hover:bg-red-700 disabled:opacity-60">PDF</button>
        </div>
      </div>

      {!data ? (
        <LoadingState />
      ) : (
        <div className="space-y-5">
          <p className="text-sm text-ink-500">
            Critère : <strong className="text-ink-800">{data.critere}</strong>
          </p>
          {data.groupes.map((groupe) => (
            <section key={groupe.titre} className="card overflow-hidden">
              <div className="border-b border-ink-100 px-4 py-3 text-sm font-bold text-ink-900">{groupe.titre}</div>
              {groupe.eleves.length === 0 ? (
                <p className="p-4 text-sm text-ink-500">Aucun élève évalué.</p>
              ) : (
                <TableScroll>
                  <table className="w-full text-sm">
                    <thead className="border-b border-ink-100 bg-white text-xs font-bold uppercase tracking-wide text-ink-500">
                      <tr>
                        <th className="w-12 px-3 py-2 text-left">Rang</th>
                        <th className="px-3 py-2 text-left">Élève</th>
                        <th className="px-3 py-2 text-left">Classe</th>
                        <th className="w-12 px-3 py-2 text-center">Sexe</th>
                        <th className="px-3 py-2 text-right">Moyenne /20</th>
                        <th className="px-3 py-2 text-right">Moyenne /100</th>
                      </tr>
                    </thead>
                    <tbody className="divide-y divide-ink-100">
                      {groupe.eleves.map((e) => (
                        <tr key={`${groupe.titre}-${e.rang}`} className="hover:bg-brand-50/40">
                          <td className="px-3 py-2 font-semibold text-ink-900 tabular-nums">{e.rang}</td>
                          <td className="px-3 py-2">{e.eleve}</td>
                          <td className="px-3 py-2 text-ink-600">{e.classe}</td>
                          <td className="px-3 py-2 text-center text-ink-500">{e.sexe}</td>
                          <td className="px-3 py-2 text-right text-base font-bold tabular-nums text-brand-700">
                            {virgule(e.moyenne)}
                          </td>
                          <td className="px-3 py-2 text-right tabular-nums text-ink-500">
                            {virgule(e.moyenne_sur_100)}
                          </td>
                        </tr>
                      ))}
                    </tbody>
                  </table>
                </TableScroll>
              )}
            </section>
          ))}
        </div>
      )}
    </div>
  )
}
