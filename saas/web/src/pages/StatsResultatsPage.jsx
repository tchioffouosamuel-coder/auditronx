import TableScroll from '../components/TableScroll'
import SelectField from '../components/SelectField'
import { Fragment, useCallback, useEffect, useState } from 'react'
import LoadingState from '../components/LoadingState'
import api from '../lib/api'
import { downloadFile } from '../lib/download'
import { notify } from '../lib/swal'

const virgule = (v) => (v === null || v === undefined ? '—' : String(v).replace('.', ','))

/** Pourcentage coloré (rouge → ambre → vert). */
function Pct({ v }) {
  if (v === null || v === undefined) return <span className="text-ink-300">—</span>
  const c = v >= 75 ? 'text-green-700' : v >= 50 ? 'text-amber-700' : 'text-red-600'
  return <span className={`font-semibold tabular-nums ${c}`}>{virgule(v)}%</span>
}

const Fgt = ({ bloc, pct }) => (
  <>
    <td>{pct ? <Pct v={bloc.f} /> : <span className="tabular-nums">{virgule(bloc.f)}</span>}</td>
    <td>{pct ? <Pct v={bloc.g} /> : <span className="tabular-nums">{virgule(bloc.g)}</span>}</td>
    <td className="font-semibold">{pct ? <Pct v={bloc.t} /> : virgule(bloc.t)}</td>
  </>
)

// Les blocs de métriques, et s'ils s'affichent en % (coloré).
const METRIQUES = [
  ['effectif', 'Effectif', false],
  ['evalues', 'Évalués', false],
  ['participation', 'Participation %', true],
  ['moy_sup', 'Moy ≥ seuil', false],
  ['reussite', 'Réussite %', true],
  ['min', 'Min /20', false],
  ['max', 'Max /20', false],
  ['moyenne', 'Moy. gén. /20', false],
]

function TableauBloc({ titre, lignes, labelGroupe = 'Groupe' }) {
  if (!lignes || lignes.length === 0) return null
  return (
    <section className="mb-6">
      <h2 className="mb-2 text-sm font-bold uppercase tracking-wide text-ink-500">{titre}</h2>
      <div className="card overflow-hidden">
        <TableScroll>
          <table className="w-full min-w-[60rem] text-sm">
            <thead className="border-b border-ink-100 bg-white text-xs font-bold tracking-wide text-ink-500 uppercase">
              <tr className="[&>th]:border-l [&>th]:border-ink-100 [&>th:first-child]:border-l-0">
                <th rowSpan={2} className="px-3 py-2 text-left align-bottom">{labelGroupe}</th>
                {METRIQUES.map(([cle, label]) => (
                  <th key={cle} colSpan={3} className="px-2 py-1.5 text-center">{label}</th>
                ))}
              </tr>
              <tr className="text-[10px] [&>th]:border-l [&>th]:border-ink-100 [&>th]:px-2 [&>th]:py-1 [&>th]:text-center [&>th]:font-semibold [&>th]:text-ink-400">
                {METRIQUES.map(([cle]) => (
                  <Fragment key={cle}>
                    <th>F</th><th>G</th><th className="!text-ink-600">T</th>
                  </Fragment>
                ))}
              </tr>
            </thead>
            <tbody className="divide-y divide-ink-100">
              {lignes.map((l) => (
                <tr
                  key={l.groupe}
                  className="hover:bg-brand-50/40 [&>td]:border-l [&>td]:border-ink-100/70 [&>td:first-child]:border-l-0 [&>td+td]:px-2 [&>td+td]:py-2 [&>td+td]:text-center"
                >
                  <td className="px-3 py-2 font-semibold text-ink-900">{l.groupe}</td>
                  {METRIQUES.map(([cle, , pct]) => (
                    <Fgt key={cle} bloc={l[cle]} pct={pct} />
                  ))}
                </tr>
              ))}
            </tbody>
          </table>
        </TableScroll>
      </div>
    </section>
  )
}

function Classement({ lignes }) {
  if (!lignes || lignes.length === 0) return null
  return (
    <section className="mb-6">
      <h2 className="mb-2 text-sm font-bold uppercase tracking-wide text-ink-500">Classement des classes</h2>
      <TableScroll className="card">
        <table className="w-full text-sm">
          <thead className="border-b border-ink-100 bg-white text-xs font-bold uppercase tracking-wide text-ink-500">
            <tr>
              <th className="px-3 py-2 text-left">Rang</th>
              <th className="px-3 py-2 text-left">Classe</th>
              <th className="px-3 py-2 text-right">Réussite % (T)</th>
              <th className="px-3 py-2 text-right">Moy. gén. /20 (T)</th>
            </tr>
          </thead>
          <tbody className="divide-y divide-ink-100">
            {lignes.map((c) => (
              <tr key={c.rang} className="hover:bg-brand-50/40">
                <td className="px-3 py-2 text-ink-400 tabular-nums">{c.rang}</td>
                <td className="px-3 py-2 font-semibold text-ink-900">{c.classe}</td>
                <td className="px-3 py-2 text-right"><Pct v={c.reussite.t} /></td>
                <td className="px-3 py-2 text-right font-semibold tabular-nums">{virgule(c.moyenne.t)}</td>
              </tr>
            ))}
          </tbody>
        </table>
      </TableScroll>
    </section>
  )
}

function Palmares({ titre, eleves, ton }) {
  return (
    <div className="card overflow-hidden">
      <div className="border-b border-ink-100 px-4 py-3 text-sm font-bold text-ink-900">{titre}</div>
      {!eleves || eleves.length === 0 ? (
        <p className="p-4 text-sm text-ink-500">Aucun élève évalué.</p>
      ) : (
        <TableScroll>
          <table className="w-full text-sm">
            <tbody className="divide-y divide-ink-100">
              {eleves.map((e, i) => (
                <tr key={`${e.eleve}-${i}`} className="hover:bg-ink-50">
                  <td className="w-8 px-4 py-2 text-ink-400 tabular-nums">{i + 1}</td>
                  <td className="px-2 py-2">
                    <div className="font-medium text-ink-900">{e.eleve}</div>
                    <div className="text-xs text-ink-500">{e.classe} · {e.sexe}</div>
                  </td>
                  <td className={`px-4 py-2 text-right ${ton}`}>
                    <div className="text-base font-bold tabular-nums">{virgule(e.moyenne)}</div>
                    {e.moyenne_sur_100 != null && (
                      <div className="text-[11px] font-normal tabular-nums text-ink-400">{virgule(e.moyenne_sur_100)}/100</div>
                    )}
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

export default function StatsResultatsPage() {
  const [annees, setAnnees] = useState([])
  const [trimestre, setTrimestre] = useState(1)
  const [annee, setAnnee] = useState('')
  const [systeme, setSysteme] = useState('')
  const [data, setData] = useState(null)
  const [busyExport, setBusyExport] = useState(false)

  useEffect(() => {
    api.get('/eleves/annees').then(({ data }) => setAnnees(data)).catch(() => {})
  }, [])

  const params = useCallback(
    () => ({ trimestre, ...(annee ? { annee } : {}), ...(systeme ? { systeme } : {}) }),
    [trimestre, annee, systeme],
  )

  const charger = useCallback(async () => {
    setData(null)
    const { data } = await api.get('/stats/resultats', { params: params() })
    setData(data)
  }, [params])

  useEffect(() => {
    charger()
  }, [charger])

  async function exporter(format) {
    setBusyExport(true)
    try {
      const qs = new URLSearchParams({ ...params(), format }).toString()
      await downloadFile(`/stats/resultats/export?${qs}`, `resultats-T${trimestre}.${format}`)
    } catch {
      notify("L'export a échoué.", { icon: 'error' })
    } finally {
      setBusyExport(false)
    }
  }

  return (
    <div>
      <h1 className="page-title mb-1">Statistiques des résultats</h1>
      <p className="page-subtitle mb-4">
        Effectif, participation, réussite et moyennes (min/max/générale) par sexe — au global, par cycle, par niveau et
        par classe — avec le classement des classes et le palmarès des élèves.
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
        <label className="text-sm">
          <span className="mb-1 block text-ink-700">Système de notation</span>
          <SelectField value={systeme} onChange={(e) => setSysteme(e.target.value)} className="field w-44 py-2">
            <option value="">Tous les systèmes</option>
            <option value="apc">APC (/100)</option>
            <option value="classique">Classique (/20)</option>
          </SelectField>
        </label>
        <div className="ml-auto flex items-end gap-2">
          <button type="button" disabled={busyExport} onClick={() => exporter('xlsx')} className="btn-secondary">
            Excel
          </button>
          <button type="button" disabled={busyExport} onClick={() => exporter('pdf')} className="btn-secondary">
            PDF
          </button>
        </div>
      </div>

      {!data ? (
        <LoadingState />
      ) : (
        <>
          <TableauBloc titre="Résultats globaux" lignes={[{ groupe: 'Total', ...data.global }]} labelGroupe="Ensemble" />
          <TableauBloc titre="Par cycle" lignes={data.par_cycle} labelGroupe="Cycle" />
          <TableauBloc titre="Par niveau" lignes={data.par_niveau} labelGroupe="Niveau" />
          <TableauBloc titre="Par classe" lignes={data.par_classe} labelGroupe="Classe" />
          <Classement lignes={data.classement} />
          {/* Palmarès scindé par système : APC (/100) et classique (/20) ne se
              comparent pas dans un même classement. */}
          {(data.palmares ?? []).map((p) => (
            <section key={p.systeme} className="mb-6">
              <h2 className="mb-2 text-sm font-bold uppercase tracking-wide text-ink-500">
                Palmarès — {p.label}
              </h2>
              <div className="grid gap-4 lg:grid-cols-2">
                <Palmares titre="Les 10 meilleurs élèves" eleves={p.meilleurs} ton="text-green-700" />
                <Palmares titre="Les 10 plus faibles élèves" eleves={p.faibles} ton="text-red-600" />
              </div>
            </section>
          ))}
          {(data.palmares ?? []).length === 0 && (
            <p className="text-sm text-ink-500">Aucun élève évalué.</p>
          )}
        </>
      )}
    </div>
  )
}
