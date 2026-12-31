import { useRef, useState } from 'react'
import Modal from './Modal'
import { useTaches } from '../context/TachesContext'
import { importerPhotos } from '../lib/photosImport'
import { notify } from '../lib/swal'

/**
 * Bouton d'import groupé de photos (§photos & carte scolaire). Rapproche les
 * fichiers choisis des `sujets` par leur nom (cf. lib/photosImport), téléverse
 * via `uploadUrlFor(sujet)`, puis affiche un compte rendu. Partagé par les
 * élèves et les candidats libres — seul l'endpoint change.
 *
 * `sujets` : fiches cibles déjà chargées {id, nom, prenoms, nom_complet,
 * matricule_national|numero_candidat, photo_url}. `onTermine()` est appelé après
 * l'import pour recharger la liste appelante. `classe` {code, nom} : celle des
 * sujets, présente dans les noms de fichiers de l'application de prise de vue.
 */
export default function ImportPhotosLot({ sujets, uploadUrlFor, onTermine, disabled, classe }) {
  const { lancerTache } = useTaches()
  const inputRef = useRef(null)
  const [remplacer, setRemplacer] = useState(false)
  const [rapport, setRapport] = useState(null)

  async function surFichiers(event) {
    const fichiers = Array.from(event.target.files ?? [])
    event.target.value = ''
    if (fichiers.length === 0) return

    if (!sujets || sujets.length === 0) {
      notify('Aucune fiche à associer dans cette sélection.', { title: 'Import impossible', icon: 'warning' })
      return
    }

    try {
      const resultat = await lancerTache({
        titre: 'Import de photos',
        sousTitre: `${fichiers.length} fichier(s)`,
        executer: (maj) => importerPhotos(fichiers, sujets, { uploadUrlFor, remplacer, classe }, maj),
      })
      setRapport(resultat)
      onTermine?.()
    } catch {
      // L'échec global est déjà signalé par le centre de tâches.
    }
  }

  return (
    <>
      <input
        ref={inputRef}
        type="file"
        accept="image/jpeg,image/png"
        multiple
        className="hidden"
        onChange={surFichiers}
      />
      <div className="flex flex-wrap items-center gap-3">
        <button type="button" className="btn-secondary" disabled={disabled} onClick={() => inputRef.current?.click()}>
          <span aria-hidden="true" className="material-symbols-rounded text-[18px]">burst_mode</span>
          Importer des photos en lot
        </button>
        <label className="inline-flex items-center gap-2 text-sm text-ink-600">
          <input type="checkbox" checked={remplacer} onChange={(e) => setRemplacer(e.target.checked)} />
          Remplacer les photos existantes
        </label>
      </div>
      <p className="mt-1 text-xs text-ink-400">
        Nommez chaque fichier d’après le matricule, le n° de candidat ou « Nom Prénoms ». Accents,
        casse et séparateurs sont ignorés.{classe && ' Le format « im_NOM_PRENOMS_CLASSE_2026_2027_20261230 » est aussi reconnu.'}
      </p>

      {rapport && (
        <Modal title="Import de photos — compte rendu" size="2xl" onClose={() => setRapport(null)}>
          <div className="space-y-4 text-sm">
            <div className="grid grid-cols-2 gap-2 sm:grid-cols-4">
              <Compteur label="Attribuées" valeur={rapport.attribues.length} ton="brand" />
              <Compteur label="Ignorées" valeur={rapport.ignores.length} ton="ink" />
              <Compteur label="Sans correspondance" valeur={rapport.inconnus.length} ton="gold" />
              <Compteur label="Échecs" valeur={rapport.echecs.length} ton="red" />
            </div>
            <ListeDetails titre="Ignorées" items={rapport.ignores} />
            <ListeDetails titre="Sans correspondance" items={rapport.inconnus} />
            <ListeDetails titre="Échecs" items={rapport.echecs} />
            <div className="flex justify-end">
              <button type="button" className="btn-primary" onClick={() => setRapport(null)}>Fermer</button>
            </div>
          </div>
        </Modal>
      )}
    </>
  )
}

const TONS = {
  brand: 'border-brand-200 bg-brand-50 text-brand-800',
  ink: 'border-ink-200 bg-ink-50 text-ink-700',
  gold: 'border-gold-200 bg-gold-100 text-gold-700',
  red: 'border-red-200 bg-red-50 text-red-700',
}

function Compteur({ label, valeur, ton }) {
  return (
    <div className={`rounded-xl border px-3 py-2 ${TONS[ton] ?? TONS.ink}`}>
      <div className="text-xl font-bold tabular-nums">{valeur}</div>
      <div className="text-xs">{label}</div>
    </div>
  )
}

function ListeDetails({ titre, items }) {
  if (!items || items.length === 0) return null
  return (
    <details className="rounded-xl border border-ink-100 p-3">
      <summary className="cursor-pointer text-sm font-semibold text-ink-700">
        {titre} ({items.length})
      </summary>
      <ul className="mt-2 space-y-1 text-xs text-ink-500">
        {items.map((it, i) => (
          <li key={i}>
            <span className="font-mono">{it.fichier}</span>
            {it.sujet ? ` → ${it.sujet}` : ''} — {it.raison}
          </li>
        ))}
      </ul>
    </details>
  )
}
