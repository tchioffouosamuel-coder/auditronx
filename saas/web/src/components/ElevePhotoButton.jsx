import { useEffect, useRef, useState } from 'react'
import api from '../lib/api'
import { confirmAction, notify } from '../lib/swal'
import CameraCaptureModal from './CameraCaptureModal'

/**
 * Photo de la fiche élève (§bulletins APC). La vignette de la ligne sert de
 * bouton : un clic ouvre un petit menu — **prendre une photo** avec la caméra
 * de l'appareil (webcam / téléphone, via CameraCaptureModal) ou **choisir un
 * fichier** existant. Le fichier part en multipart vers `/eleves/{id}/photo` et
 * la vignette se met à jour sans recharger toute la table.
 *
 * L'URL servie par l'API porte déjà un suffixe de version (`?v=timestamp`,
 * voir l'accesseur `photo_url` d'[Eleve]) : pas de cache-busting à refaire ici.
 *
 * `grande` : portrait à la largeur de la case (trombinoscope) au lieu de la
 * pastille des tableaux. `onChange(url|null)` prévient l'appelant.
 */
export default function ElevePhotoButton({ eleve, uploadUrl, deleteUrl, grande = false, onChange }) {
  // Par défaut la photo cible la fiche élève ; les candidats libres passent
  // leurs propres URL (même contrat d'API : POST multipart `photo`, DELETE).
  const urlEnvoi = uploadUrl ?? `/eleves/${eleve.id}/photo`
  const urlRetrait = deleteUrl ?? `/eleves/${eleve.id}/photo`
  const [photoUrl, setPhotoUrl] = useState(eleve.photo_url ?? null)
  const [busy, setBusy] = useState(false)
  const [menuOuvert, setMenuOuvert] = useState(false)
  const [cameraOuverte, setCameraOuverte] = useState(false)
  const inputRef = useRef(null)
  const conteneurRef = useRef(null)

  useEffect(() => {
    if (!menuOuvert) return undefined
    function surClic(e) {
      if (conteneurRef.current && !conteneurRef.current.contains(e.target)) setMenuOuvert(false)
    }
    function surTouche(e) {
      if (e.key === 'Escape') setMenuOuvert(false)
    }
    document.addEventListener('mousedown', surClic)
    document.addEventListener('keydown', surTouche)
    return () => {
      document.removeEventListener('mousedown', surClic)
      document.removeEventListener('keydown', surTouche)
    }
  }, [menuOuvert])

  async function envoyerPhoto(fichier) {
    if (!fichier) return
    const donnees = new FormData()
    donnees.append('photo', fichier)

    setBusy(true)
    try {
      const { data } = await api.post(urlEnvoi, donnees)
      setPhotoUrl(data.photo_url)
      onChange?.(data.photo_url)
      setCameraOuverte(false)
      notify('Photo enregistrée.', { icon: 'success' })
    } catch (error) {
      notify(error.response?.data?.message ?? "L'envoi de la photo a échoué.", { title: 'Échec', icon: 'error' })
    } finally {
      setBusy(false)
    }
  }

  function surFichier(event) {
    const fichier = event.target.files?.[0]
    // L'input est remis à zéro tout de suite : rechoisir le même fichier après
    // un retrait doit redéclencher l'événement `change`.
    event.target.value = ''
    envoyerPhoto(fichier)
  }

  async function retirer() {
    if (!(await confirmAction(`Retirer la photo de ${eleve.nom_complet || eleve.nom} ?`, { confirmText: 'Retirer' }))) {
      return
    }
    setBusy(true)
    try {
      await api.delete(urlRetrait)
      setPhotoUrl(null)
      onChange?.(null)
      notify('Photo retirée.', { icon: 'success' })
    } catch (error) {
      notify(error.response?.data?.message ?? 'Le retrait a échoué.', { title: 'Échec', icon: 'error' })
    } finally {
      setBusy(false)
    }
  }

  return (
    <span ref={conteneurRef} className={grande ? 'relative block w-full max-w-40' : 'relative inline-flex items-center gap-1'}>
      {/* Choix de fichier : sans `capture`, pour laisser le choix galerie/fichier ;
          la caméra en direct passe par CameraCaptureModal. */}
      <input ref={inputRef} type="file" accept="image/jpeg,image/png" className="hidden" onChange={surFichier} />

      <button
        type="button"
        onClick={() => setMenuOuvert((o) => !o)}
        disabled={busy}
        aria-haspopup="menu"
        aria-expanded={menuOuvert}
        aria-label={photoUrl ? 'Changer la photo' : 'Ajouter une photo'}
        title={photoUrl ? 'Changer la photo' : 'Ajouter une photo'}
        className={`relative shrink-0 overflow-hidden border border-brand-200 bg-brand-50 text-brand-700 transition hover:border-brand-300 disabled:opacity-50 ${
          grande ? 'block aspect-[4/5] w-full rounded-2xl' : 'h-10 w-10 rounded-full'
        }`}
      >
        {photoUrl ? (
          <img src={photoUrl} alt="" loading="lazy" className="h-full w-full object-cover" />
        ) : (
          <span aria-hidden="true" className={`material-symbols-rounded flex h-full w-full items-center justify-center ${grande ? 'text-[40px]' : 'text-[20px]'}`}>
            {busy ? 'hourglass_empty' : 'photo_camera'}
          </span>
        )}
      </button>

      {menuOuvert && (
        <div role="menu" className={`animate-fade-in absolute z-30 overflow-hidden rounded-xl border border-ink-100 bg-white py-1 shadow-float ${
            grande ? '-inset-x-2 top-full mt-1' : 'top-11 left-0 w-48'
          }`}>
          <button
            type="button"
            role="menuitem"
            onClick={() => {
              setMenuOuvert(false)
              setCameraOuverte(true)
            }}
            className="flex w-full items-center gap-2.5 px-3 py-2 text-left text-sm text-ink-700 transition hover:bg-brand-50"
          >
            <span aria-hidden="true" className="material-symbols-rounded text-[18px] text-ink-400">photo_camera</span>
            Prendre une photo
          </button>
          <button
            type="button"
            role="menuitem"
            onClick={() => {
              setMenuOuvert(false)
              inputRef.current?.click()
            }}
            className="flex w-full items-center gap-2.5 px-3 py-2 text-left text-sm text-ink-700 transition hover:bg-brand-50"
          >
            <span aria-hidden="true" className="material-symbols-rounded text-[18px] text-ink-400">image</span>
            Choisir un fichier
          </button>
          {photoUrl && (
            <button
              type="button"
              role="menuitem"
              onClick={() => {
                setMenuOuvert(false)
                retirer()
              }}
              className="flex w-full items-center gap-2.5 px-3 py-2 text-left text-sm text-red-600 transition hover:bg-red-50"
            >
              <span aria-hidden="true" className="material-symbols-rounded text-[18px]">delete</span>
              Retirer la photo
            </button>
          )}
        </div>
      )}

      {cameraOuverte && (
        <CameraCaptureModal
          titre={`Photo de ${eleve.nom_complet || eleve.nom || "l'élève"}`}
          busy={busy}
          onCapture={envoyerPhoto}
          onClose={() => setCameraOuverte(false)}
        />
      )}
    </span>
  )
}
