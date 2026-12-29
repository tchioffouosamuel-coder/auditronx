import { useEffect, useRef, useState } from 'react'
import Modal from './Modal'

/**
 * Prise de photo en direct depuis la caméra de l'appareil (webcam ou caméra du
 * téléphone), via `getUserMedia` — pour ne pas dépendre d'un fichier déjà
 * présent. On affiche le flux vidéo, on fige une image à la demande, puis on la
 * valide (ou on reprend). `onCapture(file)` reçoit un fichier JPEG prêt à
 * envoyer en multipart ; `onClose` ferme sans rien renvoyer.
 *
 * Le flux est systématiquement coupé à la fermeture (voyant caméra éteint).
 */
function messageErreurCamera(erreur) {
  const nom = erreur?.name
  if (nom === 'NotAllowedError' || nom === 'SecurityError') {
    return "Accès à la caméra refusé. Autorisez la caméra dans le navigateur, puis réessayez."
  }
  if (nom === 'NotFoundError' || nom === 'OverconstrainedError') {
    return "Aucune caméra détectée sur cet appareil."
  }
  if (nom === 'NotReadableError') {
    return "La caméra est déjà utilisée par une autre application."
  }
  return "Impossible d'accéder à la caméra sur cet appareil."
}

export default function CameraCaptureModal({ onCapture, onClose, titre = 'Prendre une photo', busy = false }) {
  const videoRef = useRef(null)
  const [facingMode, setFacingMode] = useState('user')
  const [erreur, setErreur] = useState(null)
  // Image figée en attente de validation : { url, blob } ou null (flux en direct).
  const [apercu, setApercu] = useState(null)

  // Démarre (et redémarre au changement de caméra) le flux vidéo ; le coupe à la
  // fermeture ou au changement de caméra.
  useEffect(() => {
    if (apercu) return undefined
    let annule = false
    let flux = null

    ;(async () => {
      setErreur(null)
      if (!navigator.mediaDevices?.getUserMedia) {
        setErreur("Ce navigateur ne permet pas l'accès à la caméra.")
        return
      }
      try {
        flux = await navigator.mediaDevices.getUserMedia({ video: { facingMode }, audio: false })
        if (annule) {
          flux.getTracks().forEach((t) => t.stop())
          return
        }
        if (videoRef.current) {
          videoRef.current.srcObject = flux
          await videoRef.current.play().catch(() => {})
        }
      } catch (e) {
        setErreur(messageErreurCamera(e))
      }
    })()

    return () => {
      annule = true
      if (flux) flux.getTracks().forEach((t) => t.stop())
    }
  }, [facingMode, apercu])

  // Libère l'object URL de l'aperçu à sa disparition / au démontage.
  useEffect(() => () => {
    if (apercu) URL.revokeObjectURL(apercu.url)
  }, [apercu])

  function capturer() {
    const v = videoRef.current
    if (!v || !v.videoWidth) return
    const canvas = document.createElement('canvas')
    canvas.width = v.videoWidth
    canvas.height = v.videoHeight
    canvas.getContext('2d').drawImage(v, 0, 0, canvas.width, canvas.height)
    canvas.toBlob(
      (blob) => {
        if (blob) setApercu({ url: URL.createObjectURL(blob), blob })
      },
      'image/jpeg',
      0.9,
    )
  }

  function reprendre() {
    setApercu(null)
  }

  function valider() {
    if (!apercu) return
    onCapture(new File([apercu.blob], `photo-${Date.now()}.jpg`, { type: 'image/jpeg' }))
  }

  const miroir = facingMode === 'user' && !apercu

  return (
    <Modal title={titre} onClose={busy ? () => {} : onClose} size="lg">
      <div className="space-y-4">
        {erreur ? (
          <div className="rounded-xl bg-red-50 px-4 py-6 text-center text-sm text-red-700">{erreur}</div>
        ) : (
          <div className="relative overflow-hidden rounded-xl bg-ink-900">
            <div className="aspect-[4/3] w-full">
              {apercu ? (
                <img src={apercu.url} alt="Aperçu" className="h-full w-full object-cover" />
              ) : (
                <video
                  ref={videoRef}
                  playsInline
                  muted
                  className={`h-full w-full object-cover ${miroir ? 'scale-x-[-1]' : ''}`}
                />
              )}
            </div>
            {!apercu && (
              <button
                type="button"
                onClick={() => setFacingMode((m) => (m === 'user' ? 'environment' : 'user'))}
                title="Changer de caméra"
                aria-label="Changer de caméra"
                className="absolute top-2 right-2 rounded-full bg-black/40 p-2 text-white transition hover:bg-black/60"
              >
                <span aria-hidden="true" className="material-symbols-rounded text-[20px]">cameraswitch</span>
              </button>
            )}
          </div>
        )}

        <div className="flex justify-end gap-2">
          {erreur ? (
            <button type="button" onClick={onClose} className="btn-secondary">Fermer</button>
          ) : apercu ? (
            <>
              <button type="button" onClick={reprendre} disabled={busy} className="btn-secondary">
                Reprendre
              </button>
              <button
                type="button"
                onClick={valider}
                disabled={busy}
                className="btn-primary disabled:cursor-not-allowed disabled:opacity-50"
              >
                {busy ? 'Envoi…' : 'Valider'}
              </button>
            </>
          ) : (
            <>
              <button type="button" onClick={onClose} disabled={busy} className="btn-secondary">
                Annuler
              </button>
              <button
                type="button"
                onClick={capturer}
                className="btn-primary inline-flex items-center gap-1.5"
              >
                <span aria-hidden="true" className="material-symbols-rounded text-[18px]">photo_camera</span>
                Capturer
              </button>
            </>
          )}
        </div>
      </div>
    </Modal>
  )
}
