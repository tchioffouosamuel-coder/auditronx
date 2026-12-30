import TableScroll from '../components/TableScroll'
import SelectField from '../components/SelectField'
import { useCallback, useEffect, useMemo, useState } from 'react'
import LoadingState from '../components/LoadingState'
import api from '../lib/api'
import { downloadFile } from '../lib/download'
import { notify } from '../lib/swal'

/** Taux de réussite (réussis / évalués), ou null si personne n'est évalué. */
const tauxReussite = (reussis, evalues) => (evalues > 0 ? Math.round((100 * reussis) / evalues) : null)

/** Pourcentage compact coloré (rouge → ambre → vert), ou tiret si non défini. */
function Pct({ v }) {
  if (v === null || v === undefined) return <span className="text-ink-300">—</span>
  const c = v >= 75 ? 'text-green-700' : v >= 50 ? 'text-amber-700' : 'text-red-600'
  return <span className={`font-semibold tabular-nums ${c}`}>{v}%</span>
}

/** Nombre compact (entier ou décimal court), ou tiret si zéro/absent. */
function Num({ v }) {
  if (v === null || v === undefined || v === 0) return <span className="text-ink-300">0</span>
  return <span className="tabular-nums">{String(v).replace('.', ',')}</span>
}

// Les quatre regroupements proposés. Le champ porté par chaque ligne sert de
// clé de groupe ; la dimension « classe » affiche la matière seule, les autres
// préfixent la classe (une matière revient dans plusieurs classes).
const DIMENSIONS = [
  ['section', 'Par section'],
  ['cycle', 'Par cycle'],
  ['specialite', 'Par spécialité'],
  ['departement', 'Par département'],
  ['classe', 'Par classe'],
  ['nom', 'Par matière'],
]

/** Taux à deux décimales (« 43,38 »), ou tiret sans dénominateur. */
const tauxPrecis = (part, total) => (total > 0 ? ((100 * part) / total).toFixed(2).replace('.', ',') : '—')

/** Nombre à une décimale au plus, virgule française. */
const nombre = (v) => String(Math.round(v * 10) / 10).replace('.', ',')

// Dimensions présentées en synthèse (une ligne par groupe, sans détail des
// matières). La spécialité précise en plus sa section (« Système éducatif »).
const SYNTHESES = {
  section: { titre: 'Section', recherche: 'Rechercher une section…' },
  cycle: { titre: 'Cycle', recherche: 'Rechercher un cycle…' },
  specialite: { titre: 'Spécialité', recherche: 'Rechercher une spécialité…', avecSection: true },
  departement: { titre: 'Département', recherche: 'Rechercher un département…' },
}

/**
 * Cumule les lignes classe × matière en une seule ligne par groupe. Les taux
 * sont recalculés sur les totaux, jamais moyennés.
 *
 * Les élèves viennent de `elevesParClasse` et non des lignes : les additionner
 * matière par matière compterait un élève autant de fois qu'il a de notes.
 */
function cumuler(lignes, elevesParClasse, dimension, terme) {
  const { avecSection } = SYNTHESES[dimension]
  const map = new Map()
  const ajouter = (l, blocs) => {
    const nom = l[dimension] || '—'
    const section = avecSection ? l.section : ''
    if (terme && !`${nom} ${section}`.toLowerCase().includes(terme)) return
    const cle = `${section}|${nom}`
    if (!map.has(cle)) {
      map.set(cle, {
        cle,
        nom,
        section,
        eleves: { f: 0, g: 0, t: 0 },
        reussite: { f: 0, g: 0, t: 0 },
        presentiel: { prevues: 0, faites: 0 },
        digitalise: { prevues: 0, faites: 0 },
        heures: { prevues: 0, faites: 0 },
        tp: { prevues: 0, faites: 0 },
        assiduite: { pointages: 0, absences: 0 },
      })
    }
    const total = map.get(cle)
    for (const bloc of blocs) {
      for (const champ of Object.keys(total[bloc])) total[bloc][champ] += l[bloc][champ]
    }
  }
  for (const l of lignes) ajouter(l, ['presentiel', 'digitalise', 'heures', 'tp', 'assiduite'])
  for (const c of elevesParClasse) ajouter(c, ['eleves', 'reussite'])
  return [...map.values()].sort((a, b) =>
    `${a.nom} ${a.section}`.localeCompare(`${b.nom} ${b.section}`, 'fr'),
  )
}

/** Prévu / fait / % d'une couverture : tirets quand rien n'est planifié ni fait. */
function Couverture({ c }) {
  return (
    <>
      <td>{c.prevues > 0 ? nombre(c.prevues) : '—'}</td>
      <td>{c.prevues > 0 || c.faites > 0 ? nombre(c.faites) : '—'}</td>
      <td>{tauxPrecis(c.faites, c.prevues)}</td>
    </>
  )
}

// Colonnes de statistiques, chacune rattachée à un groupe (0..7). Les groupes
// impairs sont légèrement teintés — « zébrure » verticale des colonnes.
const STAT_COLS = [
  { g: 0, cell: (l) => <Num v={l.eleves.f} /> },
  { g: 0, cell: (l) => <Num v={l.eleves.g} /> },
  { g: 0, cell: (l) => <span className="font-semibold">{l.eleves.t}</span> },
  { g: 1, cell: (l) => <Num v={l.presentiel.prevues} /> },
  { g: 1, cell: (l) => <Num v={l.presentiel.faites} /> },
  { g: 1, cell: (l) => <Pct v={l.presentiel.taux} /> },
  { g: 2, cell: (l) => <Num v={l.digitalise.prevues} /> },
  { g: 2, cell: (l) => <Num v={l.digitalise.faites} /> },
  { g: 2, cell: (l) => <Pct v={l.digitalise.taux} /> },
  { g: 3, cell: (l) => <Num v={l.heures.prevues} /> },
  { g: 3, cell: (l) => <Num v={l.heures.faites} /> },
  { g: 3, cell: (l) => <Pct v={l.heures.taux} /> },
  { g: 4, cell: (l) => <Num v={l.tp.prevues} /> },
  { g: 4, cell: (l) => <Num v={l.tp.faites} /> },
  { g: 4, cell: (l) => <Pct v={l.tp.taux} /> },
  { g: 5, cell: (l) => <Pct v={l.assiduite.taux} /> },
  { g: 6, cell: (l) => <Num v={l.reussite.f} /> },
  { g: 6, cell: (l) => <Num v={l.reussite.g} /> },
  { g: 6, cell: (l) => <span className="font-semibold">{l.reussite.t}</span> },
  { g: 7, cell: (l) => <Pct v={tauxReussite(l.reussite.f, l.eleves.f)} /> },
  { g: 7, cell: (l) => <Pct v={tauxReussite(l.reussite.g, l.eleves.g)} /> },
  { g: 7, cell: (l) => <Pct v={tauxReussite(l.reussite.t, l.eleves.t)} /> },
]
const colShade = (g) => (g % 2 === 1 ? 'bg-ink-900/[0.045]' : '')

/**
 * En-tête commun aux tableaux de stats pédagogiques : bandeau vert (groupes de
 * colonnes) + sous-bandeau or (sous-colonnes). Deux colonnes de tête : le
 * groupe (classe ou matière, fusionné dans le corps) et l'élément.
 */
function EnteteStats({ groupeLabel, itemLabel }) {
  const g = (i) => colShade(i).replace('bg-ink-900/[0.045]', 'bg-black/10')
  return (
    <thead className="text-xs font-bold text-white [&_th]:border-l [&_th]:border-white/30 [&_th]:px-2 [&_th]:py-2">
      <tr className="bg-brand-700 [&>th]:text-center">
        <th rowSpan={2} className="sticky left-0 z-20 w-40 !border-l-0 bg-brand-700 px-3 !text-left">{groupeLabel}</th>
        <th rowSpan={2} className="sticky left-40 z-20 bg-brand-700 px-3 !text-left">{itemLabel}</th>
        <th colSpan={3} title="Élèves évalués (ayant une note)">Élèves évalués</th>
        <th colSpan={3} className={g(1)} title="Leçons prévues / faites (hors digitalisées)">Prog. présentiel</th>
        <th colSpan={3} title="Leçons digitalisées prévues / faites">Prog. digitalisé</th>
        <th colSpan={3} className={g(3)} title="Heures prévues / faites">Heures</th>
        <th colSpan={3} title="Travaux pratiques prévus / faits">TP</th>
        <th rowSpan={2} className={g(5)} title="Taux d'assiduité (strict)">% Assid.</th>
        <th colSpan={3} title="Élèves dont la moyenne ≥ seuil">Notes ≥ seuil</th>
        <th colSpan={3} className={g(7)} title="Réussis / évalués, par sexe">Réussite %</th>
      </tr>
      <tr className="bg-gold-700 [&>th]:text-center">
        <th>F</th><th>G</th><th>T</th>
        <th className={g(1)}>LP</th><th className={g(1)}>LF</th><th className={g(1)}>%</th>
        <th>LP</th><th>LF</th><th>%</th>
        <th className={g(3)}>HP</th><th className={g(3)}>HF</th><th className={g(3)}>%</th>
        <th>TPP</th><th>TPF</th><th>%</th>
        <th>F</th><th>G</th><th>T</th>
        <th className={g(7)}>F</th><th className={g(7)}>G</th><th className={g(7)}>T</th>
      </tr>
    </thead>
  )
}

/** Synthèse : une ligne par section, cycle ou spécialité, sans détail des matières. */
function TableSynthese({ lignes, dimension, reference }) {
  const { titre, avecSection } = SYNTHESES[dimension]
  return (
    <>
      <h2 className="mb-1 font-bold text-ink-900">
        Taux de couverture par rapport {reference === 'annuel' ? 'à l’année' : 'au trimestre'}
      </h2>
      <p className="mb-3 text-xs text-ink-500">
        Chaque élève compte une seule fois, sur sa moyenne générale du trimestre.
      </p>
      <div className="card overflow-hidden">
        <TableScroll>
          <table className="w-full min-w-[88rem] text-sm tabular-nums">
            <thead className="text-xs font-bold text-white [&_th]:border-l [&_th]:border-white/40 [&_th]:px-2 [&_th]:py-2">
              <tr className="bg-brand-700 [&>th]:text-center">
                <th rowSpan={2} className="sticky left-0 z-10 w-48 !border-l-0 bg-brand-700 !text-left">{titre}</th>
                {avecSection && <th rowSpan={2} className="w-44 !text-left">Système éducatif</th>}
                <th colSpan={3}>Élèves évalués</th>
                <th colSpan={3}>Couv. prog. présentiel</th>
                <th colSpan={3}>Couv. prog. digitalisés</th>
                <th colSpan={3}>Couv. heures</th>
                <th colSpan={3}>Couv. TP</th>
                <th rowSpan={2}>% Assid. élèves</th>
                <th colSpan={3} title="Élèves dont la moyenne générale atteint le seuil de réussite">Moyennes ≥ seuil</th>
                <th colSpan={3}>Taux de réussite</th>
              </tr>
              <tr className="bg-gold-700 [&>th]:text-center">
                <th>F</th><th>G</th><th>T</th>
                <th>LP</th><th>LF</th><th>%</th>
                <th>LP</th><th>LF</th><th>%</th>
                <th>HP</th><th>HF</th><th>%</th>
                <th>TPP</th><th>TPF</th><th>%</th>
                <th>F</th><th>G</th><th>T</th>
                <th>F</th><th>G</th><th>T</th>
              </tr>
            </thead>
            <tbody className="divide-y divide-ink-100">
              {lignes.map((l, i) => (
                <tr
                  key={l.cle}
                  className={`${i % 2 ? 'bg-ink-50/50' : 'bg-white'} hover:bg-brand-50/50 [&>td]:border-l [&>td]:border-ink-100 [&>td]:px-2 [&>td]:py-2.5 [&>td]:text-center`}
                >
                  <th scope="row" className="sticky left-0 z-10 bg-gold-100 px-2 py-2.5 text-left font-bold text-ink-900">
                    {l.nom}
                  </th>
                  {avecSection && <td className="!text-left">{l.section}</td>}
                  <td>{l.eleves.f}</td>
                  <td>{l.eleves.g}</td>
                  <td>{l.eleves.t}</td>
                  <Couverture c={l.presentiel} />
                  <Couverture c={l.digitalise} />
                  <Couverture c={l.heures} />
                  <Couverture c={l.tp} />
                  <td>{tauxPrecis(l.assiduite.pointages - l.assiduite.absences, l.assiduite.pointages)}</td>
                  <td>{l.reussite.f}</td>
                  <td>{l.reussite.g}</td>
                  <td>{l.reussite.t}</td>
                  <td>{tauxPrecis(l.reussite.f, l.eleves.f)}</td>
                  <td>{tauxPrecis(l.reussite.g, l.eleves.g)}</td>
                  <td>{tauxPrecis(l.reussite.t, l.eleves.t)}</td>
                </tr>
              ))}
            </tbody>
          </table>
        </TableScroll>
      </div>
    </>
  )
}

export default function StatsPedagogiePage() {
  const [annees, setAnnees] = useState([])
  const [trimestre, setTrimestre] = useState(1)
  const [annee, setAnnee] = useState('')
  const [reference, setReference] = useState('trimestre')
  const [systeme, setSysteme] = useState('')
  const [data, setData] = useState(null)
  const [dimension, setDimension] = useState('classe')
  const [recherche, setRecherche] = useState('')
  const [busyExport, setBusyExport] = useState(false)

  useEffect(() => {
    api.get('/eleves/annees').then(({ data }) => setAnnees(data)).catch(() => {})
  }, [])

  const params = useCallback(
    () => ({ trimestre, reference, ...(annee ? { annee } : {}), ...(systeme ? { systeme } : {}) }),
    [trimestre, reference, annee, systeme],
  )

  const charger = useCallback(async () => {
    setData(null)
    const { data } = await api.get('/stats/pedagogie', { params: params() })
    setData(data)
  }, [params])

  async function exporter(format) {
    setBusyExport(true)
    try {
      const qs = new URLSearchParams({ ...params(), format }).toString()
      await downloadFile(`/stats/pedagogie/export?${qs}`, `stats-pedagogie-T${trimestre}.${format}`)
    } catch {
      notify("L'export a échoué.", { icon: 'error' })
    } finally {
      setBusyExport(false)
    }
  }

  useEffect(() => {
    charger()
  }, [charger])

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

  const synthese = SYNTHESES[dimension]
  const cumuls = useMemo(
    () => (data && SYNTHESES[dimension] ? cumuler(data.lignes, data.eleves_par_classe ?? [], dimension, recherche.trim().toLowerCase()) : []),
    [data, dimension, recherche],
  )
  const vide = synthese ? cumuls.length === 0 : groupes.length === 0

  return (
    <div>
      <h1 className="page-title mb-1">Statistiques pédagogiques</h1>
      <p className="page-subtitle mb-4">
        Élèves évalués, couverture du programme (présentiel, digitalisé, heures, TP — issue des fiches de progression),
        assiduité et réussite. Regroupez par section, cycle, spécialité ou classe ; toutes les classes et leurs matières
        figurent, même sans donnée.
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
        <label className="text-sm">
          <span className="mb-1 block text-ink-700">Couverture par rapport à</span>
          <SelectField value={reference} onChange={(e) => setReference(e.target.value)} className="field w-44 py-2">
            <option value="trimestre">Au trimestre</option>
            <option value="annuel">À l’année</option>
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
              placeholder={synthese?.recherche ?? 'Rechercher une classe, une matière…'}
              className="field w-full py-2 pl-9"
            />
          </div>

          {vide ? (
            <div className="card p-6 text-sm text-ink-500">Aucune donnée pour ce trimestre.</div>
          ) : synthese ? (
            <TableSynthese lignes={cumuls} dimension={dimension} reference={reference} />
          ) : (
            <div className="card overflow-hidden">
              <TableScroll>
                <table className="w-full min-w-[80rem] text-sm tabular-nums">
                  <EnteteStats
                    groupeLabel={dimension === 'nom' ? 'Matière' : 'Classe'}
                    itemLabel={dimension === 'nom' ? 'Classe' : 'Matière'}
                  />
                  <tbody>
                    {groupes.map((groupe) =>
                      groupe.items.map((l, i) => (
                        <tr
                          key={`${l.classe_id}-${l.discipline_id}`}
                          className={`${i % 2 ? 'bg-ink-50' : 'bg-white'} hover:bg-brand-50/50`}
                        >
                          {/* La classe (ou la matière) n'apparaît qu'une fois :
                              cellule fusionnée sur toutes ses lignes, figée à gauche. */}
                          {i === 0 && (
                            <th
                              scope="row"
                              rowSpan={groupe.items.length}
                              className="sticky left-0 z-10 w-40 border-y border-r border-ink-200 bg-gold-100 px-3 text-left align-middle font-bold text-ink-900"
                            >
                              {groupe.nom}
                            </th>
                          )}
                          <td
                            className={`sticky left-40 z-10 border-r border-ink-200 px-3 py-2 text-left text-ink-800 ${i % 2 ? 'bg-ink-50' : 'bg-white'}`}
                          >
                            {dimension === 'nom' ? l.classe : l.nom}
                          </td>
                          {STAT_COLS.map((c, k) => {
                            const bord = k === 0 || STAT_COLS[k - 1].g !== c.g
                            return (
                              <td
                                key={k}
                                className={`px-2 py-2 text-center ${colShade(c.g)} ${bord ? 'border-l border-ink-100/60' : ''}`}
                              >
                                {c.cell(l)}
                              </td>
                            )
                          })}
                        </tr>
                      )),
                    )}
                  </tbody>
                </table>
              </TableScroll>
            </div>
          )}
        </>
      )}
    </div>
  )
}