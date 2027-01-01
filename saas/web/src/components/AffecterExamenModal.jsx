import { useEffect, useMemo, useState } from 'react'
import Modal from './Modal'
import SelectField from './SelectField'
import api from '../lib/api'
import fetchAllPages from '../lib/fetchAllPages'
import { notify } from '../lib/swal'

/**
 * Affecte le même examen (ou aucun) à plusieurs classes d'un coup
 * (POST /classes/assigner-examen). Partagé par l'écran Classes et la page
 * Photos. `preselectedIds` pré-coche une sélection venue d'ailleurs.
 */
export default function AffecterExamenModal({ onClose, onDone, preselectedIds = [] }) {
  const [classes, setClasses] = useState([])
  const [examens, setExamens] = useState([])
  const [examenId, setExamenId] = useState('')
  const [choisis, setChoisis] = useState(() => new Set(preselectedIds.map(String)))
  const [recherche, setRecherche] = useState('')
  const [busy, setBusy] = useState(false)

  useEffect(() => {
    fetchAllPages('/classes').then(setClasses).catch(() => setClasses([]))
    api.get('/examens').then(({ data }) => setExamens(data)).catch(() => setExamens([]))
  }, [])

  const filtrees = useMemo(() => {
    const q = recherche.trim().toLowerCase()
    if (!q) return classes
    return classes.filter((c) => `${c.code} ${c.nom} ${c.niveau ?? ''}`.toLowerCase().includes(q))
  }, [classes, recherche])

  function basculer(id) {
    setChoisis((s) => {
      const n = new Set(s)
      const k = String(id)
      if (n.has(k)) n.delete(k)
      else n.add(k)
      return n
    })
  }

  async function appliquer(e) {
    e.preventDefault()
    if (choisis.size === 0) {
      notify('Sélectionnez au moins une classe.', { title: 'Sélection vide', icon: 'warning' })
      return
    }
    setBusy(true)
    try {
      const { data } = await api.post('/classes/assigner-examen', {
        ids: [...choisis].map(Number),
        examen_id: examenId ? Number(examenId) : null,
      })
      notify(`${data.modifies} classe(s) mise(s) à jour.`, { icon: 'success' })
      onDone?.()
    } catch (error) {
      notify(error.response?.data?.message ?? "L'affectation a échoué.", { title: 'Échec', icon: 'error' })
    } finally {
      setBusy(false)
    }
  }

  return (
    <Modal title="Affecter un examen à des classes" size="2xl" onClose={onClose}>
      <form onSubmit={appliquer} className="space-y-4">
        <div>
          <label className="field-label">Examen</label>
          <SelectField
            className="mt-1 w-full"
            value={examenId}
            onChange={(e) => setExamenId(e.target.value)}
            placeholder="Aucun (retire l’examen)…"
          >
            <option value="">Aucun (retire l’examen des classes choisies)</option>
            {examens.map((ex) => (
              <option key={ex.id} value={String(ex.id)}>
                {ex.code ? `${ex.code} — ${ex.nom}` : ex.nom}{ex.organe ? ` (${ex.organe})` : ''}
              </option>
            ))}
          </SelectField>
        </div>

        <div>
          <div className="mb-2 flex items-center justify-between gap-2">
            <label className="field-label">Classes ({choisis.size} sélectionnée(s))</label>
            <div className="flex gap-2 text-xs">
              <button type="button" className="btn-ghost px-2 py-1" onClick={() => setChoisis(new Set(filtrees.map((c) => String(c.id))))}>Tout cocher</button>
              <button type="button" className="btn-ghost px-2 py-1" onClick={() => setChoisis(new Set())}>Tout décocher</button>
            </div>
          </div>
          <input
            type="search"
            value={recherche}
            onChange={(e) => setRecherche(e.target.value)}
            placeholder="Filtrer les classes…"
            className="field mb-2 w-full py-2"
          />
          <div className="max-h-64 overflow-y-auto rounded-xl border border-ink-100">
            {filtrees.map((c) => (
              <label key={c.id} className="flex cursor-pointer items-center gap-2 border-b border-ink-50 px-3 py-2 text-sm last:border-0 hover:bg-brand-50/50">
                <input type="checkbox" checked={choisis.has(String(c.id))} onChange={() => basculer(c.id)} />
                <span className="font-semibold text-ink-900">{c.code}</span>
                <span className="text-ink-500">{c.nom}{c.niveau ? ` · ${c.niveau}` : ''}</span>
                {c.examen && <span className="ml-auto text-xs text-brand-700">{c.examen.code || c.examen.nom}</span>}
              </label>
            ))}
            {filtrees.length === 0 && <p className="px-3 py-4 text-center text-sm text-ink-400">Aucune classe.</p>}
          </div>
        </div>

        <div className="flex justify-end gap-2">
          <button type="button" className="btn-secondary" onClick={onClose}>Annuler</button>
          <button type="submit" className="btn-primary" disabled={busy}>{busy ? 'Application…' : 'Appliquer'}</button>
        </div>
      </form>
    </Modal>
  )
}
