import { useEffect, useState } from 'react'
import LoadingState from '../components/LoadingState'
import api from '../lib/api'
import { notify } from '../lib/swal'

/** Messages de validation Laravel aplatis en une phrase. */
function messageErreur(error, defaut) {
  const erreurs = error.response?.data?.errors
  return erreurs ? Object.values(erreurs).flat().join(' ') : (error.response?.data?.message ?? defaut)
}

/**
 * Barème des sanctions par absences (bloc CONDUITE du bulletin) : des
 * intervalles d'heures d'absences non justifiées → une sanction. Au calcul,
 * l'élève reçoit la sanction de l'intervalle dans lequel tombent ses heures.
 *
 * Placé près des « Absences des élèves » : c'est le prolongement naturel de la
 * saisie des absences. La modification reste réservée à la Direction.
 */
export default function SanctionsPage() {
  const [echelle, setEchelle] = useState([])
  const [loading, setLoading] = useState(true)
  const [saving, setSaving] = useState(false)

  useEffect(() => {
    api.get('/parametres/sanctions-absences').then(({ data }) => {
      setEchelle(data.echelle ?? [])
      setLoading(false)
    })
  }, [])

  function modifier(index, champ, valeur) {
    setEchelle((e) => e.map((p, i) => (i === index ? { ...p, [champ]: valeur } : p)))
  }

  async function enregistrer(e) {
    e.preventDefault()
    setSaving(true)
    try {
      const paliers = echelle
        .map((p) => ({
          min: Number(p.min),
          max: p.max === '' || p.max === null || p.max === undefined ? null : Number(p.max),
          libelle: (p.libelle ?? '').trim(),
        }))
        .filter((p) => p.min >= 0 && p.libelle !== '' && (p.max === null || p.max >= p.min))
      const { data } = await api.put('/parametres/sanctions-absences', { echelle: paliers })
      setEchelle(data.echelle ?? [])
      notify('Barème des sanctions enregistré.', { icon: 'success' })
    } catch (error) {
      notify(messageErreur(error, 'L’enregistrement a échoué.'), { icon: 'error' })
    } finally {
      setSaving(false)
    }
  }

  return (
    <div>
      <h1 className="page-title mb-1">Sanctions par absences</h1>
      <p className="page-subtitle mb-4">
        Les intervalles d’heures d’absences non justifiées qui attribuent une sanction au bloc CONDUITE du bulletin.
      </p>

      {loading ? (
        <LoadingState />
      ) : (
        <form onSubmit={enregistrer} className="card max-w-2xl p-5">
          <p className="mb-4 text-sm text-ink-500">
            Au calcul des bulletins, l’élève reçoit la sanction de l’intervalle dans lequel tombent ses heures d’absences
            non justifiées. Laissez le maximum vide pour « et plus ». Une sanction saisie à la main sur la page des
            absences reste prioritaire.
          </p>

          {echelle.length === 0 && (
            <p className="mb-3 text-sm text-ink-400">Aucun intervalle : pas de sanction automatique.</p>
          )}

          <div className="space-y-2">
            {echelle.map((p, i) => (
              <div key={i} className="flex items-center gap-2">
                <span className="text-sm text-ink-500">De</span>
                <input
                  type="number"
                  min="0"
                  max="999"
                  value={p.min ?? ''}
                  onChange={(e) => modifier(i, 'min', e.target.value)}
                  className="field w-20 py-1"
                />
                <span className="text-sm text-ink-500">à</span>
                <input
                  type="number"
                  min="1"
                  max="999"
                  value={p.max ?? ''}
                  onChange={(e) => modifier(i, 'max', e.target.value)}
                  placeholder="et +"
                  className="field w-20 py-1"
                />
                <span className="text-sm text-ink-500">h →</span>
                <input
                  type="text"
                  value={p.libelle}
                  onChange={(e) => modifier(i, 'libelle', e.target.value)}
                  placeholder="Sanction (ex. Avertissement)"
                  className="field flex-1 py-1"
                />
                <button
                  type="button"
                  onClick={() => setEchelle((e) => e.filter((_, j) => j !== i))}
                  className="btn-ghost"
                  title="Retirer cet intervalle"
                >
                  ✕
                </button>
              </div>
            ))}
          </div>

          <div className="mt-4 flex gap-2">
            <button
              type="button"
              onClick={() => setEchelle((e) => [...e, { min: '', max: '', libelle: '' }])}
              className="btn-secondary"
            >
              Ajouter un intervalle
            </button>
            <button type="submit" disabled={saving} className="btn-primary">
              {saving ? 'Enregistrement…' : 'Enregistrer'}
            </button>
          </div>
        </form>
      )}
    </div>
  )
}
