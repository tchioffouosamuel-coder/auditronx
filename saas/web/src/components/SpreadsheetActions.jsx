import { useRef, useState } from 'react'
import api from '../lib/api'

/**
 * Barre "Modèle / Exporter / Importer" en XLSX pour une entité principale
 * (§4.2 : personnel, classes, disciplines, emplois — voir SpreadsheetController
 * côté API). Les téléchargements passent par axios (pas un simple <a href>)
 * car l'API est authentifiée par Bearer token, jamais par cookie de session.
 */
// Regroupe les erreurs par feuille puis par ligne pour faciliter la correction du fichier.
function sortErreurs(erreurs) {
  return [...erreurs].sort((a, b) => (a.feuille ?? 0) - (b.feuille ?? 0) || a.ligne - b.ligne)
}

/**
 * `renderImportModal`, optionnel, insère une étape entre le choix du fichier et
 * l'envoi : on collecte des champs supplémentaires (ex. la classe cible de
 * l'import des élèves) avant d'uploader. Sans lui, l'import part directement,
 * comme pour les autres entités. Il reçoit `{ onConfirm, onCancel, busy }` ;
 * `onConfirm(champs)` fusionne `champs` dans le FormData et lance l'envoi.
 */
export default function SpreadsheetActions({ entity, label, hint, onImported, renderImportModal, trailing, renderExport }) {
  const fileInputRef = useRef(null)
  const [busy, setBusy] = useState(false)
  const [result, setResult] = useState(null)
  // Le fichier choisi en attente de confirmation de la modale, le cas échéant.
  const [fichierEnAttente, setFichierEnAttente] = useState(null)

  async function downloadFile(path, filename) {
    setBusy(true)
    try {
      const { data } = await api.get(path, { responseType: 'blob' })
      const url = window.URL.createObjectURL(data)
      const link = document.createElement('a')
      link.href = url
      link.download = filename
      document.body.appendChild(link)
      link.click()
      link.remove()
      window.URL.revokeObjectURL(url)
    } finally {
      setBusy(false)
    }
  }

  function handleFileChange(e) {
    const file = e.target.files?.[0]
    // Le champ est remis à zéro tout de suite : rechoisir le même fichier
    // après une annulation doit redéclencher l'événement.
    e.target.value = ''
    if (!file) return

    // Avec une modale, on diffère l'envoi le temps d'y saisir les champs ;
    // sinon on part directement, comportement inchangé des autres entités.
    if (renderImportModal) {
      setResult(null)
      setFichierEnAttente(file)
    } else {
      envoyer(file)
    }
  }

  async function envoyer(file, champs = {}) {
    setBusy(true)
    setResult(null)
    try {
      const form = new FormData()
      form.append('file', file)
      for (const [cle, valeur] of Object.entries(champs)) {
        if (valeur !== undefined && valeur !== null && valeur !== '') {
          form.append(cle, valeur)
        }
      }
      const { data } = await api.post(`/spreadsheet/${entity}/import`, form, {
        headers: { 'Content-Type': 'multipart/form-data' },
      })
      setResult(data)
      onImported?.()
    } catch (err) {
      setResult({ erreur: err.response?.data?.message ?? "Échec de l'import." })
    } finally {
      setBusy(false)
      setFichierEnAttente(null)
    }
  }

  return (
    <div className="mb-4 flex flex-wrap items-center gap-2">
      <button
        type="button"
        disabled={busy}
        onClick={() => downloadFile(`/spreadsheet/${entity}/template`, `${entity}-modele.xlsx`)}
        className="btn-secondary inline-flex items-center gap-1.5"
      >
        <span aria-hidden="true" className="material-symbols-rounded text-[18px]">download</span>
        Télécharger le modèle
      </button>
      {/* Export : soit le menu multi-format fourni par la page (renderExport),
          soit le bouton Excel générique par défaut. */}
      {renderExport ?? (
        <button
          type="button"
          disabled={busy}
          onClick={() => downloadFile(`/spreadsheet/${entity}/export`, `${entity}-export.xlsx`)}
          className="btn-secondary inline-flex items-center gap-1.5"
        >
          <span aria-hidden="true" className="material-symbols-rounded text-[18px] text-green-700">grid_on</span>
          Exporter en Excel
        </button>
      )}
      <button
        type="button"
        disabled={busy}
        onClick={() => fileInputRef.current?.click()}
        className="btn-primary inline-flex items-center gap-1.5"
      >
        <span aria-hidden="true" className="material-symbols-rounded text-[18px]">upload</span>
        Importer un fichier {label ?? entity} (Excel)
      </button>
      {/* Contenu optionnel poussé à droite de la barre (ex. recherche). */}
      {trailing && <div className="ml-auto w-full sm:w-auto">{trailing}</div>}
      <input
        ref={fileInputRef}
        type="file"
        accept=".xlsx,.xls,.csv"
        onChange={handleFileChange}
        className="hidden"
      />

      {fichierEnAttente &&
        renderImportModal?.({
          fichier: fichierEnAttente,
          busy,
          onConfirm: (champs) => envoyer(fichierEnAttente, champs),
          onCancel: () => setFichierEnAttente(null),
        })}

      {hint && <p className="w-full text-xs text-ink-500">{hint}</p>}

      {result && (
        <div className="w-full text-sm">
          {result.erreur ? (
            <div className="rounded-md bg-red-50 px-3 py-2 text-red-700">{result.erreur}</div>
          ) : (
            <div className="rounded-md bg-brand-50 px-3 py-2 text-brand-800">
              {result.importes} ligne(s) importée(s).
              {result.erreurs?.length > 0 && (
                <>
                  <p className="mt-2 font-medium text-red-700">
                    {result.erreurs.length} ligne(s) en échec :
                  </p>
                  <ul className="mt-1 space-y-2">
                    {sortErreurs(result.erreurs).map((e, i) => (
                      <li key={i} className="rounded-md border border-red-100 bg-white px-3 py-2">
                        <div className="text-xs font-semibold uppercase tracking-wide text-ink-500">
                          {e.feuille != null && `Feuille ${e.feuille_nom ?? e.feuille} · `}Ligne {e.ligne}
                        </div>
                        <div className="text-red-700">{e.erreur}</div>
                        {e.valeurs && Object.keys(e.valeurs).length > 0 && (
                          <div className="mt-1 flex flex-wrap gap-1">
                            {Object.entries(e.valeurs).map(([col, val]) => (
                              <span key={col} className="rounded bg-ink-50 px-1.5 py-0.5 text-xs text-ink-700">
                                <span className="text-ink-500">{col} :</span> {String(val)}
                              </span>
                            ))}
                          </div>
                        )}
                      </li>
                    ))}
                  </ul>
                </>
              )}
            </div>
          )}
        </div>
      )}
    </div>
  )
}
