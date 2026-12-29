import { useEffect, useMemo, useState } from 'react'
import Modal from '../Modal'
import api from '../../lib/api'
import { notify } from '../../lib/swal'
import { CATALOGUES, dispositionParDefaut } from '../../lib/exports/catalogues'

/** Métadonnées d'affichage par format (libellé + icône + couleur du bouton). */
const FORMATS = {
  excel: { label: 'Excel', bouton: 'btn-primary' },
  pdf: { label: 'PDF', bouton: 'btn-primary' },
  word: { label: 'Word', bouton: 'btn-primary' },
}

/**
 * Choix des colonnes avant génération : on part du modèle prédéfini (colonnes
 * cochées), l'utilisateur ajoute/retire des colonnes et les réordonne, puis
 * lance la génération. Il peut enregistrer sa sélection comme disposition
 * réutilisable (partagée via l'API) et recharger une disposition existante.
 *
 * Pour Excel, quand l'export porte sur plusieurs classes, il choisit aussi
 * entre « une classe par feuille » et « tout sur une même feuille ».
 */
export default function DispositionModale({ contexte, format, scope, onGenerer, onClose }) {
  const catalogue = CATALOGUES[contexte] ?? []
  const parDefaut = useMemo(() => dispositionParDefaut(contexte), [contexte])

  // Ordre = toutes les colonnes dans l'ordre d'affichage ; coches = incluses.
  const [ordre, setOrdre] = useState(() => catalogue.map((c) => c.key))
  const [coches, setCoches] = useState(() => new Set(parDefaut))

  const [dispositions, setDispositions] = useState([])
  const [nomDisposition, setNomDisposition] = useState('')
  const [enregistrement, setEnregistrement] = useState(false)

  // Portée « par classe » : plusieurs classes à exporter. Excel propose alors un
  // seul classeur (une feuille par classe) ou un paquet ZIP (un fichier par
  // classe) ; Word et PDF produisent toujours un ZIP (un fichier par classe).
  const estParClasse = scope?.key === 'par-classe'
  const [modeExcel, setModeExcel] = useState('feuilles')

  // Orientation de la page pour les listes PDF / Word, choisie à la config.
  // Défaut : paysage si le modèle est large (beaucoup de colonnes).
  const [orientation, setOrientation] = useState(() => (parDefaut.length > 6 ? 'paysage' : 'portrait'))

  useEffect(() => {
    api
      .get('/export-dispositions', { params: { contexte } })
      .then(({ data }) => setDispositions(Array.isArray(data) ? data : []))
      .catch(() => setDispositions([]))
  }, [contexte])

  const libelle = (key) => catalogue.find((c) => c.key === key)?.label ?? key
  const selection = ordre.filter((k) => coches.has(k))

  function basculer(key) {
    setCoches((prev) => {
      const suivant = new Set(prev)
      if (suivant.has(key)) suivant.delete(key)
      else suivant.add(key)
      return suivant
    })
  }

  function deplacer(key, sens) {
    setOrdre((prev) => {
      const i = prev.indexOf(key)
      const j = i + sens
      if (i < 0 || j < 0 || j >= prev.length) return prev
      const copie = [...prev]
      ;[copie[i], copie[j]] = [copie[j], copie[i]]
      return copie
    })
  }

  function appliquerModele() {
    setOrdre(catalogue.map((c) => c.key))
    setCoches(new Set(parDefaut))
  }

  function chargerDisposition(dispo) {
    const connues = dispo.colonnes.filter((k) => catalogue.some((c) => c.key === k))
    const reste = catalogue.map((c) => c.key).filter((k) => !connues.includes(k))
    setOrdre([...connues, ...reste])
    setCoches(new Set(connues))
  }

  async function enregistrer() {
    const nom = nomDisposition.trim()
    if (!nom || selection.length === 0) return
    setEnregistrement(true)
    try {
      await api.post('/export-dispositions', { contexte, nom, colonnes: selection })
      const { data } = await api.get('/export-dispositions', { params: { contexte } })
      setDispositions(Array.isArray(data) ? data : [])
      setNomDisposition('')
      notify('Disposition enregistrée.', { icon: 'success' })
    } catch (error) {
      notify(error.response?.data?.message ?? 'Enregistrement impossible.', { icon: 'error' })
    } finally {
      setEnregistrement(false)
    }
  }

  async function supprimerDisposition(id) {
    try {
      await api.delete(`/export-dispositions/${id}`)
      setDispositions((liste) => liste.filter((d) => d.id !== id))
    } catch {
      notify('Suppression impossible.', { icon: 'error' })
    }
  }

  function lancer() {
    if (selection.length === 0) return
    let packaging = 'single'
    let feuilleParGroupe = false
    if (estParClasse) {
      if (format === 'excel') {
        if (modeExcel === 'zip') packaging = 'zip'
        else feuilleParGroupe = true
      } else {
        // Word et PDF : toujours un fichier par classe, dans un ZIP.
        packaging = 'zip'
      }
    }
    onGenerer({ colonnes: selection, feuilleParGroupe, packaging, orientation })
  }

  const meta = FORMATS[format] ?? FORMATS.excel

  return (
    <Modal title={`Exporter en ${meta.label} — colonnes`} onClose={onClose} size="2xl">
      <div className="space-y-5">
        <p className="text-sm text-ink-600">
          {scope?.label}. Cochez les colonnes à inclure et ordonnez-les. Le modèle prédéfini est proposé par défaut.
        </p>

        {/* Dispositions enregistrées + modèle prédéfini */}
        <div className="rounded-xl border border-ink-100 bg-ink-50/50 p-3">
          <div className="mb-2 flex items-center justify-between">
            <span className="text-xs font-bold uppercase tracking-wide text-ink-500">Dispositions</span>
          </div>
          <div className="flex flex-wrap gap-2">
            <button
              type="button"
              onClick={appliquerModele}
              className="rounded-full border border-brand-200 bg-white px-3 py-1 text-xs font-semibold text-brand-800 transition hover:bg-brand-50"
            >
              Modèle standard
            </button>
            {dispositions.map((dispo) => (
              <span
                key={dispo.id}
                className="inline-flex items-center gap-1 rounded-full border border-ink-200 bg-white py-1 pr-1 pl-3 text-xs font-medium text-ink-700"
              >
                <button type="button" onClick={() => chargerDisposition(dispo)} className="hover:text-brand-700">
                  {dispo.nom}
                </button>
                <button
                  type="button"
                  onClick={() => supprimerDisposition(dispo.id)}
                  aria-label={`Supprimer ${dispo.nom}`}
                  className="rounded-full p-0.5 text-ink-300 transition hover:bg-red-50 hover:text-red-600"
                >
                  <span aria-hidden="true" className="material-symbols-rounded text-[14px]">close</span>
                </button>
              </span>
            ))}
          </div>
          <div className="mt-3 flex gap-2">
            <input
              type="text"
              value={nomDisposition}
              onChange={(e) => setNomDisposition(e.target.value)}
              placeholder="Nom de la disposition à enregistrer…"
              className="field flex-1 py-1.5 text-sm"
            />
            <button
              type="button"
              onClick={enregistrer}
              disabled={enregistrement || !nomDisposition.trim() || selection.length === 0}
              className="btn-secondary shrink-0 disabled:cursor-not-allowed disabled:opacity-50"
            >
              {enregistrement ? 'Enregistrement…' : 'Enregistrer'}
            </button>
          </div>
        </div>

        {/* Colonnes : cases à cocher + réordonnancement */}
        <div>
          <div className="mb-2 flex items-center justify-between">
            <span className="text-xs font-bold uppercase tracking-wide text-ink-500">
              Colonnes ({selection.length})
            </span>
          </div>
          <ul className="divide-y divide-ink-100 overflow-hidden rounded-xl border border-ink-100">
            {ordre.map((key, i) => {
              const inclus = coches.has(key)
              return (
                <li key={key} className={`flex items-center gap-3 px-3 py-2 ${inclus ? '' : 'bg-ink-50/60'}`}>
                  <label className="flex min-w-0 flex-1 items-center gap-2.5">
                    <input type="checkbox" checked={inclus} onChange={() => basculer(key)} className="h-4 w-4 accent-brand-600" />
                    <span className={`truncate text-sm ${inclus ? 'font-medium text-ink-900' : 'text-ink-400'}`}>
                      {libelle(key)}
                    </span>
                  </label>
                  <div className="flex shrink-0 gap-0.5">
                    <button
                      type="button"
                      onClick={() => deplacer(key, -1)}
                      disabled={i === 0}
                      aria-label="Monter"
                      className="rounded-lg p-1 text-ink-400 transition hover:bg-ink-100 hover:text-ink-700 disabled:opacity-30"
                    >
                      <span aria-hidden="true" className="material-symbols-rounded text-[18px]">arrow_upward</span>
                    </button>
                    <button
                      type="button"
                      onClick={() => deplacer(key, 1)}
                      disabled={i === ordre.length - 1}
                      aria-label="Descendre"
                      className="rounded-lg p-1 text-ink-400 transition hover:bg-ink-100 hover:text-ink-700 disabled:opacity-30"
                    >
                      <span aria-hidden="true" className="material-symbols-rounded text-[18px]">arrow_downward</span>
                    </button>
                  </div>
                </li>
              )
            })}
          </ul>
        </div>

        {/* Portée « par classe » : conditionnement des fichiers selon le format. */}
        {estParClasse && format === 'excel' && (
          <div className="rounded-xl border border-ink-100 p-3">
            <span className="mb-2 block text-xs font-bold uppercase tracking-wide text-ink-500">Fichiers</span>
            <div className="flex flex-col gap-2">
              <label className="flex items-start gap-2 text-sm text-ink-700">
                <input type="radio" name="modeExcel" checked={modeExcel === 'feuilles'} onChange={() => setModeExcel('feuilles')} className="mt-0.5 accent-brand-600" />
                <span>
                  <span className="font-medium">Un seul classeur</span>
                  <span className="block text-xs text-ink-500">Une feuille par classe.</span>
                </span>
              </label>
              <label className="flex items-start gap-2 text-sm text-ink-700">
                <input type="radio" name="modeExcel" checked={modeExcel === 'zip'} onChange={() => setModeExcel('zip')} className="mt-0.5 accent-brand-600" />
                <span>
                  <span className="font-medium">Un fichier par classe (ZIP)</span>
                  <span className="block text-xs text-ink-500">Un classeur Excel par classe, réunis dans un paquet ZIP.</span>
                </span>
              </label>
            </div>
          </div>
        )}
        {estParClasse && format !== 'excel' && (
          <div className="flex items-start gap-2 rounded-xl border border-ink-100 bg-ink-50/50 p-3 text-sm text-ink-600">
            <span aria-hidden="true" className="material-symbols-rounded text-[18px] text-ink-400">folder_zip</span>
            <span>Un fichier {format === 'pdf' ? 'PDF' : 'Word'} par classe, réunis dans un paquet ZIP.</span>
          </div>
        )}

        {/* Orientation de la page (listes PDF / Word). */}
        {format !== 'excel' && (
          <div className="rounded-xl border border-ink-100 p-3">
            <span className="mb-2 block text-xs font-bold uppercase tracking-wide text-ink-500">Orientation (A4)</span>
            <div className="flex flex-col gap-2 sm:flex-row sm:gap-5">
              <label className="flex items-center gap-2 text-sm text-ink-700">
                <input type="radio" name="orientation" checked={orientation === 'portrait'} onChange={() => setOrientation('portrait')} className="accent-brand-600" />
                <span aria-hidden="true" className="material-symbols-rounded text-[18px] text-ink-400">crop_portrait</span>
                A4 Portrait
              </label>
              <label className="flex items-center gap-2 text-sm text-ink-700">
                <input type="radio" name="orientation" checked={orientation === 'paysage'} onChange={() => setOrientation('paysage')} className="accent-brand-600" />
                <span aria-hidden="true" className="material-symbols-rounded text-[18px] text-ink-400">crop_landscape</span>
                A4 Paysage
              </label>
            </div>
          </div>
        )}

        <div className="flex justify-end gap-2 border-t border-ink-100 pt-4">
          <button type="button" onClick={onClose} className="btn-secondary">Annuler</button>
          <button
            type="button"
            onClick={lancer}
            disabled={selection.length === 0}
            className={`${meta.bouton} disabled:cursor-not-allowed disabled:opacity-50`}
          >
            Générer
          </button>
        </div>
      </div>
    </Modal>
  )
}
