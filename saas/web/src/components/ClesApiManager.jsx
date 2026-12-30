import { useCallback, useEffect, useState } from 'react'
import api from '../lib/api'
import { confirmAction, notify } from '../lib/swal'
import LoadingState from './LoadingState'
import Modal from './Modal'

// Doit refléter App\Models\ApiKey::SCOPES (lecture seule, première version).
const SCOPES = [
  { value: 'etablissement:read', label: 'Établissement (lecture)' },
  { value: 'classes:read', label: 'Classes (lecture)' },
  { value: 'eleves:read', label: 'Élèves (lecture)' },
]

const dateCourte = (iso) => (iso ? new Date(iso).toLocaleDateString('fr-FR') : '—')

/** Affiche un secret de clé une seule fois, avec copie — il n'est jamais relisible. */
function SecretModal({ nom, secret, onClose }) {
  const [copie, setCopie] = useState(false)

  async function copier() {
    try {
      await navigator.clipboard.writeText(secret)
      setCopie(true)
    } catch {
      notify('Copie impossible — sélectionnez et copiez à la main.', { icon: 'info' })
    }
  }

  return (
    <Modal title={`Clé « ${nom} »`} onClose={onClose}>
      <div className="rounded-lg border border-amber-200 bg-amber-50 px-3 py-2 text-sm text-amber-900">
        Copiez ce secret maintenant : il ne sera <strong>plus jamais affiché</strong>. En cas de perte, régénérez-le.
      </div>
      <div className="mt-3 flex items-center gap-2">
        <code className="min-w-0 flex-1 overflow-x-auto rounded-lg bg-ink-900 px-3 py-2 text-xs text-ink-50">{secret}</code>
        <button type="button" onClick={copier} className="btn-secondary shrink-0">
          {copie ? 'Copié ✓' : 'Copier'}
        </button>
      </div>
      <p className="mt-3 text-xs text-ink-500">
        Envoyée dans l’en-tête <code>X-Api-Key</code> (avec <code>X-Tenant</code>) sur les routes <code>/api/v1</code>.
      </p>
      <button type="button" onClick={onClose} className="btn-primary mt-4 w-full">J’ai copié la clé</button>
    </Modal>
  )
}

/** Création d'une clé : nom, scopes, expiration optionnelle. */
function CreationModal({ onClose, onCreee }) {
  const [nom, setNom] = useState('')
  const [scopes, setScopes] = useState(() => new Set())
  const [expire, setExpire] = useState('')
  const [busy, setBusy] = useState(false)

  function bascule(scope) {
    setScopes((actuels) => {
      const s = new Set(actuels)
      s.has(scope) ? s.delete(scope) : s.add(scope)
      return s
    })
  }

  async function creer() {
    setBusy(true)
    try {
      const { data } = await api.post('/api-keys', {
        nom,
        scopes: [...scopes],
        ...(expire ? { expire_le: expire } : {}),
      })
      onCreee(data)
    } catch (err) {
      notify(err.response?.data?.message ?? 'Création impossible.', { icon: 'error' })
    } finally {
      setBusy(false)
    }
  }

  return (
    <Modal title="Nouvelle clé API" onClose={onClose}>
      <label className="mb-3 block text-sm">
        <span className="mb-1 block text-ink-700">Nom (à quoi sert cette clé)</span>
        <input value={nom} onChange={(e) => setNom(e.target.value)} placeholder="Ex. Intégration ENT, Export BI" className="field w-full" />
      </label>

      <fieldset className="mb-3">
        <legend className="mb-1 text-sm text-ink-700">Accès (lecture seule)</legend>
        <div className="space-y-1">
          {SCOPES.map((s) => (
            <label key={s.value} className="flex cursor-pointer items-center gap-2 rounded-lg border border-ink-100 px-3 py-2 text-sm">
              <input type="checkbox" checked={scopes.has(s.value)} onChange={() => bascule(s.value)} className="h-4 w-4 rounded border-brand-200 accent-brand-700" />
              <span className="font-medium text-ink-800">{s.label}</span>
              <code className="ml-auto text-xs text-ink-400">{s.value}</code>
            </label>
          ))}
        </div>
      </fieldset>

      <label className="mb-4 block text-sm">
        <span className="mb-1 block text-ink-700">Expiration (optionnelle)</span>
        <input type="date" value={expire} onChange={(e) => setExpire(e.target.value)} className="field w-full" />
      </label>

      <div className="flex gap-2">
        <button type="button" onClick={onClose} className="btn-secondary flex-1">Annuler</button>
        <button type="button" onClick={creer} disabled={busy || !nom.trim() || scopes.size === 0} className="btn-primary flex-1">
          {busy ? 'Création…' : 'Créer la clé'}
        </button>
      </div>
    </Modal>
  )
}

/** Gestion des clés API d'intégration (Configuration → Clés API). */
export default function ClesApiManager() {
  const [cles, setCles] = useState(null)
  const [creation, setCreation] = useState(false)
  const [secret, setSecret] = useState(null) // { nom, secret }

  const charger = useCallback(async () => {
    try {
      const { data } = await api.get('/api-keys')
      setCles(data)
    } catch {
      notify('Chargement des clés impossible.', { icon: 'error' })
      setCles([])
    }
  }, [])

  useEffect(() => {
    charger()
  }, [charger])

  async function revoquer(cle) {
    if (!(await confirmAction(`Révoquer la clé « ${cle.nom} » ? Les intégrations qui l’utilisent cesseront de fonctionner.`, { confirmText: 'Révoquer' }))) {
      return
    }
    try {
      await api.delete(`/api-keys/${cle.id}`)
      await charger()
    } catch {
      notify('Révocation impossible.', { icon: 'error' })
    }
  }

  async function regenerer(cle) {
    if (!(await confirmAction(`Régénérer le secret de « ${cle.nom} » ? L’ancien cessera immédiatement de fonctionner.`, { confirmText: 'Régénérer' }))) {
      return
    }
    try {
      const { data } = await api.post(`/api-keys/${cle.id}/rotate`)
      setSecret({ nom: cle.nom, secret: data.secret })
      await charger()
    } catch {
      notify('Rotation impossible.', { icon: 'error' })
    }
  }

  if (!cles) return <LoadingState />

  return (
    <div>
      <div className="mb-4 flex flex-wrap items-start justify-between gap-3">
        <p className="max-w-2xl text-sm text-ink-600">
          Les clés API ouvrent un accès <strong>lecture seule</strong> serveur-à-serveur (en-tête <code>X-Api-Key</code> sur
          <code> /api/v1</code>), au nom du compte qui les crée. Le secret n’est affiché qu’à la création — gardez-le au coffre.
        </p>
        <button type="button" onClick={() => setCreation(true)} className="btn-primary shrink-0">
          <span aria-hidden="true" className="material-symbols-rounded text-[20px]">add</span>
          Nouvelle clé
        </button>
      </div>

      {cles.length === 0 ? (
        <p className="card p-6 text-sm text-ink-500">Aucune clé API. Créez-en une pour une intégration tierce.</p>
      ) : (
        <div className="card overflow-hidden p-0">
          <table className="w-full min-w-[40rem] text-sm">
            <thead className="bg-ink-50 text-left text-xs uppercase tracking-wide text-ink-500">
              <tr>
                <th className="px-3 py-2">Nom</th>
                <th className="px-3 py-2">Préfixe</th>
                <th className="px-3 py-2">Accès</th>
                <th className="px-3 py-2">Dernière utilisation</th>
                <th className="px-3 py-2">État</th>
                <th className="px-3 py-2" />
              </tr>
            </thead>
            <tbody className="divide-y divide-ink-100">
              {cles.map((cle) => (
                <tr key={cle.id} className={cle.revoquee_le ? 'opacity-60' : ''}>
                  <td className="px-3 py-2 font-medium text-ink-900">{cle.nom}</td>
                  <td className="px-3 py-2"><code className="text-xs text-ink-500">{cle.prefixe}…</code></td>
                  <td className="px-3 py-2 text-xs text-ink-600">{(cle.scopes ?? []).join(', ')}</td>
                  <td className="px-3 py-2 text-ink-500">{cle.derniere_utilisation_at ? dateCourte(cle.derniere_utilisation_at) : 'jamais'}</td>
                  <td className="px-3 py-2">
                    {cle.revoquee_le ? (
                      <span className="badge bg-red-100 text-red-700">Révoquée</span>
                    ) : cle.expire_le && new Date(cle.expire_le) < new Date() ? (
                      <span className="badge bg-amber-100 text-amber-800">Expirée</span>
                    ) : (
                      <span className="badge bg-green-100 text-green-700">Active</span>
                    )}
                  </td>
                  <td className="px-3 py-2 text-right whitespace-nowrap">
                    {!cle.revoquee_le && (
                      <>
                        <button type="button" onClick={() => regenerer(cle)} className="mr-3 text-ink-500 hover:text-ink-900">Régénérer</button>
                        <button type="button" onClick={() => revoquer(cle)} className="text-red-500 hover:text-red-700">Révoquer</button>
                      </>
                    )}
                  </td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      )}

      {creation && (
        <CreationModal
          onClose={() => setCreation(false)}
          onCreee={(data) => {
            setCreation(false)
            setSecret({ nom: data.cle.nom, secret: data.secret })
            charger()
          }}
        />
      )}

      {secret && <SecretModal nom={secret.nom} secret={secret.secret} onClose={() => setSecret(null)} />}
    </div>
  )
}
