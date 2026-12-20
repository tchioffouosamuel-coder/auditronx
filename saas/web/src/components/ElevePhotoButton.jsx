import { useRef, useState } from 'react'
import api from '../lib/api'
import { confirmAction, notify } from '../lib/swal'

/**
 * Photo de la fiche élève (§bulletins APC), reprise de l'application
 * `www/photos` et ramenée à l'essentiel : la vignette de la ligne sert de
 * bouton. Un clic ouvre la galerie du poste (ou l'appareil photo sur mobile,
 * via `capture`), le fichier part en multipart vers `/eleves/{id}/photo`, et
 * la vignette se met à jour sans recharger toute la table.
 *
 * L'URL servie par l'API porte déjà un suffixe de version (`?v=timestamp`,
 * voir l'accesseur `photo_url` d'[Eleve]) : pas de cache-busting à refaire ici.
 */
export default function ElevePhotoButton({ eleve }) {
  const [photoUrl, setPhotoUrl] = useState(eleve.photo_url ?? null)
  const [busy, setBusy] = useState(false)
  const inputRef = useRef(null)

  async function televerser(event) {
    const fichier = event.target.files?.[0]
    // L'input est remis à zéro tout de suite : rechoisir le même fichier après
    // un retrait doit redéclencher l'événement `change`.
    event.target.value = ''
    if (!fichier) return

    const donnees = new FormData()
    donnees.append('photo', fichier)

    setBusy(true)
    try {
      const { data } = await api.post(`/eleves/${eleve.id}/photo`, donnees)
      setPhotoUrl(data.photo_url)
      notify('Photo enregistrée.', { icon: 'success' })
    } catch (error) {
      notify(error.response?.data?.message ?? "L'envoi de la photo a échoué.", {
        title: 'Échec',
        icon: 'error',
      })
    } finally {
      setBusy(false)
    }
  }

  async function retirer() {
    if (
      !(await confirmAction(
        `Retirer la photo de ${eleve.nom_complet || eleve.nom} ?`,
        { confirmText: 'Retirer' },
      ))
    ) {
      return
    }

    setBusy(true)
    try {
      await api.delete(`/eleves/${eleve.id}/photo`)
      setPhotoUrl(null)
      notify('Photo retirée.', { icon: 'success' })
    } catch (error) {
      notify(error.response?.data?.message ?? 'Le retrait a échoué.', {
        title: 'Échec',
        icon: 'error',
      })
    } finally {
      setBusy(false)
    }
  }

  return (
    <span className="inline-flex items-center gap-1">
      <input
        ref={inputRef}
        type="file"
        accept="image/jpeg,image/png"
        capture="user"
        className="hidden"
        onChange={televerser}
      />
      <button
        type="button"
        onClick={() => inputRef.current?.click()}
        disabled={busy}
        aria-label={photoUrl ? 'Remplacer la photo' : 'Ajouter une photo'}
        title={photoUrl ? 'Remplacer la photo' : 'Ajouter une photo'}
        className="relative h-10 w-10 shrink-0 overflow-hidden rounded-full border border-brand-200 bg-brand-50 text-brand-700 transition hover:border-brand-300 disabled:opacity-50"
      >
        {photoUrl ? (
          <img src={photoUrl} alt="" className="h-full w-full object-cover" />
        ) : (
          <span
            aria-hidden="true"
            className="material-symbols-rounded flex h-full w-full items-center justify-center text-[20px]"
          >
            {busy ? 'hourglass_empty' : 'photo_camera'}
          </span>
        )}
      </button>
      {photoUrl && (
        <button
          type="button"
          onClick={retirer}
          disabled={busy}
          aria-label="Retirer la photo"
          title="Retirer la photo"
          className="rounded-lg p-1 text-ink-400 transition hover:bg-red-50 hover:text-red-600 disabled:opacity-50"
        >
          <span aria-hidden="true" className="material-symbols-rounded text-[16px]">
            delete
          </span>
        </button>
      )}
    </span>
  )
}
