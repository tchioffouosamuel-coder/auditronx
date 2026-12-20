import { useEffect, useState } from 'react'
import Modal from '../components/Modal'
import ResourceTable from '../components/ResourceTable'
import { useAuth } from '../context/AuthContext'
import { useTenant } from '../context/TenantContext'
import api from '../lib/api'
import { notify } from '../lib/swal'

/**
 * Copier les modules d'une spécialité vers d'autres établissements. Réservé au
 * tenant LTM et à l'accréditation 1 — l'API l'exige, l'écran se contente de ne
 * pas proposer l'action aux autres. Fusion : la cible garde ce qu'elle a en
 * plus, les modules de même code/niveau sont mis à jour.
 */
function CopierModulesModal({ specialite, onClose }) {
  const [cibles, setCibles] = useState([])
  const [choisis, setChoisis] = useState([])
  const [resultats, setResultats] = useState(null)
  const [busy, setBusy] = useState(false)

  useEffect(() => {
    api
      .get('/specialites/etablissements-cibles')
      .then(({ data }) => setCibles(data))
      .catch((error) => notify(error.response?.data?.message ?? 'Chargement impossible.', { icon: 'error' }))
  }, [])

  function bascule(code) {
    setChoisis((actuels) => (actuels.includes(code) ? actuels.filter((c) => c !== code) : [...actuels, code]))
  }

  async function copier() {
    setBusy(true)
    try {
      const { data } = await api.post(`/specialites/${specialite.id}/copier-modules`, { etablissements: choisis })
      setResultats(data.resultats)
    } catch (error) {
      notify(error.response?.data?.message ?? 'Copie impossible.', { icon: 'error' })
    } finally {
      setBusy(false)
    }
  }

  return (
    <Modal title={`Copier « ${specialite.code} » vers d'autres établissements`} onClose={onClose}>
      {resultats ? (
        <div className="space-y-2">
          <p className="text-sm text-ink-600">Résultat de la copie :</p>
          <ul className="space-y-1 text-sm">
            {resultats.map((r) => (
              <li key={r.code} className="rounded-lg border border-ink-100 px-3 py-2">
                <span className="font-medium text-ink-900">{r.nom ?? r.code}</span>{' '}
                {r.erreur ? (
                  <span className="text-red-700">— {r.erreur}</span>
                ) : (
                  <span className="text-brand-800">
                    — {r.crees} créé(s), {r.mis_a_jour} mis à jour
                  </span>
                )}
              </li>
            ))}
          </ul>
          <button type="button" onClick={onClose} className="btn-primary mt-2 w-full">
            Fermer
          </button>
        </div>
      ) : (
        <div className="space-y-3">
          <p className="text-sm text-ink-600">
            Les modules de cette spécialité seront créés ou mis à jour dans les établissements cochés. Rien n'est
            supprimé chez eux.
          </p>
          {cibles.length === 0 ? (
            <p className="text-sm text-ink-500">Aucun autre établissement actif.</p>
          ) : (
            <div className="max-h-64 space-y-1 overflow-y-auto">
              {cibles.map((e) => (
                <label key={e.code} className="flex cursor-pointer items-center gap-2 rounded-lg border border-ink-100 px-3 py-2 text-sm">
                  <input
                    type="checkbox"
                    checked={choisis.includes(e.code)}
                    onChange={() => bascule(e.code)}
                    className="h-4 w-4 rounded border-brand-200 accent-brand-700"
                  />
                  <span className="font-medium text-ink-800">{e.nom}</span>
                  <span className="text-ink-400">({e.code})</span>
                </label>
              ))}
            </div>
          )}
          <div className="flex gap-2 pt-2">
            <button type="button" onClick={onClose} className="btn-secondary flex-1">
              Annuler
            </button>
            <button
              type="button"
              onClick={copier}
              disabled={busy || choisis.length === 0}
              className="btn-primary flex-1 disabled:cursor-not-allowed disabled:opacity-50"
            >
              {busy ? 'Copie…' : `Copier (${choisis.length})`}
            </button>
          </div>
        </div>
      )}
    </Modal>
  )
}

/**
 * Départements et spécialités d'un établissement technique.
 *
 * Les deux vivaient jusqu'ici en texte libre — `disciplines.departement` et
 * `classes.specialite` — saisis à la main et donc orthographiés de plusieurs
 * façons. Ce sont désormais des entités : c'est sur elles que s'accroche le
 * référentiel APC, et c'est par elles que les bulletins se regroupent.
 *
 * Les spécialités apparaissent le plus souvent par l'import du référentiel,
 * qui les crée avec leur code pour libellé. L'écran sert alors à leur donner
 * leur nom complet et leur département : un onglet « F2 » ne dit pas s'il
 * s'agit d'électronique ou d'électrotechnique, et l'application ne l'invente
 * pas.
 */
export default function StructurePage() {
  const [tab, setTab] = useState('specialites')
  const [copie, setCopie] = useState(null)
  const { code } = useTenant()
  const { user } = useAuth()
  // La copie n'est offerte qu'à LTM et à l'accréditation 1 (l'API l'exige).
  const peutCopier = code === 'LTM' && Number(user?.accreditation?.id) === 1

  const onglets = [
    ['specialites', 'Spécialités'],
    ['departements', 'Départements'],
  ]

  return (
    <div>
      <h1 className="page-title mb-4">Structure</h1>

      <div className="mb-4 flex flex-wrap gap-2">
        {onglets.map(([cle, label]) => (
          <button key={cle} onClick={() => setTab(cle)} className={tab === cle ? 'btn-primary' : 'btn-secondary'}>
            {label}
          </button>
        ))}
      </div>

      {tab === 'specialites' && (
        <ResourceTable
          title="Spécialités"
          resource="/specialites"
          bulkConfig={{
            deleteEndpoint: '/specialites/bulk-delete',
            updateEndpoint: '/specialites/bulk-update',
            // Le code et le nom identifient la spécialité : le département et
            // le cycle, eux, se posent en commun sur une sélection.
            champs: ['departement_id', 'cycle'],
          }}
          fields={[
            { key: 'code', label: 'Code', required: true },
            { key: 'nom', label: 'Nom', required: true },
            {
              key: 'departement_id',
              label: 'Département',
              type: 'select',
              optionsUrl: '/departements',
              optionLabel: 'nom',
            },
            { key: 'cycle', label: 'Cycle' },
          ]}
          columns={[
            { key: 'code', label: 'Code' },
            { key: 'nom', label: 'Nom' },
            { key: 'departement', label: 'Département', render: (row) => row.departement?.nom ?? '—' },
            { key: 'cycle', label: 'Cycle' },
            { key: 'modules_count', label: 'Modules' },
          ]}
          extraRowActions={
            peutCopier
              ? (row) => (
                  <button
                    type="button"
                    onClick={() => setCopie(row)}
                    className="btn-ghost"
                    title="Copier les modules vers d'autres établissements"
                  >
                    Copier
                  </button>
                )
              : undefined
          }
        />
      )}

      {copie && <CopierModulesModal specialite={copie} onClose={() => setCopie(null)} />}

      {tab === 'departements' && (
        <ResourceTable
          title="Départements"
          resource="/departements"
          // Le nom suffit : le code se déduit côté API (« Génie Électrique » -> GE).
          fields={[{ key: 'nom', label: 'Nom', required: true }]}
          columns={[
            { key: 'code', label: 'Code' },
            { key: 'nom', label: 'Nom' },
            { key: 'specialites_count', label: 'Spécialités' },
          ]}
        />
      )}
    </div>
  )
}
