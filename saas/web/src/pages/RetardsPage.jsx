import { useEffect, useMemo, useState } from 'react'
import DataTable from '../components/DataTable'
import api from '../lib/api'
import { downloadFile } from '../lib/download'
import { endOfMonthIso, startOfMonthIso } from '../lib/datetime'

export default function RetardsPage() {
  const [debut, setDebut] = useState(startOfMonthIso)
  const [fin, setFin] = useState(endOfMonthIso)
  const [tolerance, setTolerance] = useState(10)
  const [lignes, setLignes] = useState([])
  const [loading, setLoading] = useState(true)
  const [section, setSection] = useState('Administration')

  function load() {
    setLoading(true)
    Promise.all([
      api.get('/retards', { params: { debut, fin } }),
      api.get('/retards/parametres'),
    ]).then(([r, p]) => {
      setLignes(Array.isArray(r.data) ? r.data : [])
      setTolerance(p.data.tolerance_minutes)
      setLoading(false)
    })
  }

  useEffect(load, [debut, fin])

  async function saveTolerance() {
    await api.put('/retards/parametres', { tolerance_minutes: Number(tolerance) })
    load()
  }

  function downloadBilanCumule() {
    downloadFile(`/retards/bilan-cumule?debut=${debut}&fin=${fin}`, `bilan-retards-${debut}-${fin}.pdf`)
  }

  function downloadBilanSection() {
    downloadFile(
      `/retards/bilan-cumule?debut=${debut}&fin=${fin}&section=${encodeURIComponent(section)}`,
      `bilan-retards-${section.toLowerCase()}-${debut}-${fin}.pdf`,
    )
  }

  /*
   * Les sections viennent des fiches chargées plutôt que d'une liste figée :
   * un établissement qui renomme une section la voit ici sans livraison.
   * « Administration » est toujours proposée — le personnel administratif est
   * écarté des autres fiches par l'API, et sa section est la seule qui le
   * liste en entier.
   */
  const sections = useMemo(() => {
    const trouvees = lignes.map((l) => (l.section ?? '').trim()).filter(Boolean)
    return [...new Set(['Administration', ...trouvees])].sort((a, b) => a.localeCompare(b, 'fr'))
  }, [lignes])

  return (
    <div>
      <h1 className="page-title mb-4">Retards & bilans</h1>

      <div className="card mb-6 flex flex-wrap items-end gap-4 p-4">
        <label className="text-sm">
          <span className="mb-1 block text-ink-700">Début</span>
          <input type="date" value={debut} onChange={(e) => setDebut(e.target.value)} className="field py-2" />
        </label>
        <label className="text-sm">
          <span className="mb-1 block text-ink-700">Fin</span>
          <input type="date" value={fin} onChange={(e) => setFin(e.target.value)} className="field py-2" />
        </label>
        <label className="text-sm">
          <span className="mb-1 block text-ink-700">Tolérance (minutes)</span>
          <div className="flex gap-2">
            <input
              type="number"
              value={tolerance}
              onChange={(e) => setTolerance(e.target.value)}
              className="field w-24 py-2"
            />
            <button onClick={saveTolerance} className="btn-secondary">
              Enregistrer
            </button>
          </div>
        </label>
        <button onClick={downloadBilanCumule} className="btn-primary ml-auto">
          Télécharger le bilan cumulé (PDF)
        </button>
      </div>

      <div className="card mb-6 p-4">
        <h2 className="text-sm font-medium text-ink-900">Bilan par section</h2>
        <p className="mt-1 mb-3 text-sm text-ink-500">
          Jours et minutes de retard cumulés sur la période, pour une seule section.
        </p>
        <div className="flex flex-wrap items-end gap-4">
          <label className="text-sm">
            <span className="mb-1 block text-ink-700">Section du bilan</span>
            <select value={section} onChange={(e) => setSection(e.target.value)} className="field py-2">
              {sections.map((s) => (
                <option key={s} value={s}>
                  {s}
                </option>
              ))}
            </select>
          </label>
          <button onClick={downloadBilanSection} className="btn-secondary">
            Bilan PDF de la section
          </button>
        </div>
      </div>

      <DataTable
        loading={loading}
        rows={lignes}
        idKey="enseignant_id"
        columns={[
          { key: 'nom', label: 'Nom' },
          { key: 'matricule', label: 'Matricule' },
          { key: 'section', label: 'Section' },
          { key: 'nb_jours_retard', label: 'Jours de retard' },
          { key: 'total_retard_minutes', label: 'Minutes cumulées' },
          { key: 'taux_ponctualite', label: 'Taux ponctualité', render: (l) => `${l.taux_ponctualite}%` },
        ]}
        renderActions={(l) => (
          <button
            onClick={() => downloadFile(`/retards/bilan/${l.enseignant_id}?debut=${debut}&fin=${fin}`, `bilan-${l.matricule}.pdf`)}
            className="text-ink-500 hover:text-ink-900"
          >
            Fiche PDF
          </button>
        )}
      />
    </div>
  )
}
