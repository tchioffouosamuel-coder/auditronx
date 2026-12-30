import { useEffect, useState } from 'react'
import api from '../lib/api'
import { notify } from '../lib/swal'
import Modal from './Modal'

const pluriel = (n, mot) => `${n} ${mot}${n > 1 ? 's' : ''}`

/** Réunit deux matières saisies en double : choix de celle à garder, aperçu, puis fusion. */
export default function FusionDisciplinesModal({ ids, onClose, onFusionnee }) {
  const [matieres, setMatieres] = useState(null)
  const [garderId, setGarderId] = useState(null)
  const [apercu, setApercu] = useState(null)
  const [erreur, setErreur] = useState(null)
  const [enCours, setEnCours] = useState(false)

  const absorbeeId = ids.find((id) => id !== garderId)
  const garder = matieres?.find((m) => m.id === garderId)
  const absorbee = matieres?.find((m) => m.id === absorbeeId)

  // Par défaut, on garde la matière présente dans le plus de classes.
  useEffect(() => {
    api
      .get('/disciplines')
      .then(({ data }) => {
        const deux = data.filter((d) => ids.includes(d.id))
        setMatieres(deux)
        setGarderId([...deux].sort((a, b) => b.classes.length - a.classes.length)[0]?.id ?? null)
      })
      .catch(() => setErreur('Impossible de charger les matières.'))
  }, [ids])

  useEffect(() => {
    if (!garderId) return undefined
    let annule = false
    setApercu(null)
    setErreur(null)
    api
      .get('/disciplines/fusion', { params: { conservee_id: garderId, absorbee_id: absorbeeId } })
      .then(({ data }) => !annule && setApercu(data))
      .catch((e) => !annule && setErreur(e.response?.data?.message ?? 'Aperçu impossible.'))
    return () => {
      annule = true
    }
  }, [garderId, absorbeeId])

  async function fusionner() {
    setEnCours(true)
    setErreur(null)
    try {
      await api.post('/disciplines/fusion', { conservee_id: garderId, absorbee_id: absorbeeId })
      notify(`« ${absorbee.nom} » a été réunie à « ${garder.nom} ».`, { icon: 'success' })
      onFusionnee()
    } catch (e) {
      setErreur(e.response?.data?.message ?? 'La fusion a échoué, rien n’a été modifié.')
      setEnCours(false)
    }
  }

  return (
    <Modal title="Fusionner deux matières" onClose={onClose}>
      {!matieres ? (
        <p className="text-sm text-ink-500">{erreur ?? 'Chargement…'}</p>
      ) : (
        <div className="space-y-4 text-sm">
          <fieldset className="space-y-2">
            <legend className="mb-2 font-semibold text-ink-800">Quelle matière garder ?</legend>
            {matieres.map((m) => (
              <label
                key={m.id}
                className={`flex cursor-pointer items-start gap-3 rounded-xl border px-4 py-3 ${
                  m.id === garderId ? 'border-brand-600 bg-brand-50' : 'border-ink-100'
                }`}
              >
                <input
                  type="radio"
                  name="matiere-gardee"
                  checked={m.id === garderId}
                  onChange={() => setGarderId(m.id)}
                  className="mt-0.5 accent-brand-700"
                />
                <span>
                  <span className="block font-semibold text-ink-900">{m.nom}</span>
                  <span className="text-xs text-ink-500">
                    {m.code} · {pluriel(m.classes.length, 'classe')}
                  </span>
                </span>
              </label>
            ))}
          </fieldset>

          {apercu && absorbee && (
            <div className="space-y-2 rounded-xl bg-ink-50 px-4 py-3 text-ink-700">
              <p>
                « {absorbee.nom} » sera supprimée. Passent à « {garder.nom} » : {pluriel(apercu.classes, 'classe')},{' '}
                {apercu.cours} cours à l’emploi du temps, {pluriel(apercu.notes, 'note')} et{' '}
                {pluriel(apercu.programmes, 'programme')}.
              </p>
              {apercu.classes_communes.length > 0 && (
                <div>
                  <p className="font-semibold">
                    Ces classes suivent les deux matières ; il n’en restera qu’une, donc leurs moyennes peuvent changer :
                  </p>
                  <ul className="mt-1 max-h-32 list-disc overflow-y-auto pl-5">
                    {apercu.classes_communes.map((c) => (
                      <li key={c.classe}>
                        {c.classe} : coefficient {c.coefficient} gardé, coefficient {c.coefficient_retire} retiré
                      </li>
                    ))}
                  </ul>
                </div>
              )}
            </div>
          )}

          {apercu?.conflits.length > 0 && (
            <div role="alert" className="rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-red-700">
              Fusion impossible : des élèves ont deux notes différentes à la même séquence. À corriger d’abord :{' '}
              {apercu.conflits.map((c) => `${c.classe} (${pluriel(c.notes, 'note')})`).join(', ')}.
            </div>
          )}
          {erreur && <p role="alert" className="text-red-600">{erreur}</p>}
          <p className="text-xs text-ink-500">La fusion est définitive.</p>

          <div className="flex gap-2 border-t border-ink-100 pt-4">
            <button type="button" onClick={onClose} className="btn-secondary flex-1">Annuler</button>
            <button
              type="button"
              onClick={fusionner}
              disabled={enCours || !apercu || apercu.conflits.length > 0}
              className="btn-primary flex-1"
            >
              {enCours ? 'Fusion…' : 'Fusionner'}
            </button>
          </div>
        </div>
      )}
    </Modal>
  )
}
