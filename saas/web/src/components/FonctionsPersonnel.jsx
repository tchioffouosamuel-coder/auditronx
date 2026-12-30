import { useEffect, useState } from 'react'
import api from '../lib/api'
import { notify } from '../lib/swal'
import LoadingState from './LoadingState'
import Modal from './Modal'
import ResourceTable from './ResourceTable'
import SelectField from './SelectField'

// Mêmes valeurs que Fonction::FAMILLES côté API.
const FAMILLES = ['Direction', 'Enseignement', 'Vie scolaire', 'Orientation', 'Services financiers', 'Appui', 'Autre']

const FILTRES = [
  {
    cle: 'famille',
    label: 'Famille',
    tous: 'Toutes les familles',
    aucun: 'Aucune famille',
    valeurs: (f) => (f.famille ? [{ valeur: f.famille, libelle: f.famille }] : []),
  },
]

const FIELDS = [
  { key: 'nom', label: 'Titre français', required: true },
  { key: 'nom_en', label: 'Titre anglais', placeholder: 'À renseigner si applicable' },
  {
    key: 'famille',
    label: 'Famille de fonction',
    type: 'select',
    required: true,
    options: FAMILLES.map((f) => ({ value: f, label: f })),
  },
  { key: 'niveau', label: 'Niveau / ordre hiérarchique (ordre d’affichage)', type: 'number', required: true },
  { key: 'administrative', label: 'Catégorie administrative (classement uniquement)', type: 'checkbox' },
]

/** Détail d'une fonction : la liste du personnel qui la porte (clic sur une ligne). */
function DetailFonctionModal({ fonctionId, onClose }) {
  const [data, setData] = useState(null)
  const [erreur, setErreur] = useState(false)

  useEffect(() => {
    api
      .get(`/fonctions/${fonctionId}/personnel`)
      .then(({ data }) => setData(data))
      .catch(() => setErreur(true))
  }, [fonctionId])

  const titre = data ? `${data.fonction.code} · ${data.fonction.nom}` : 'Personnel de la fonction'

  return (
    <Modal title={titre} onClose={onClose}>
      {erreur ? (
        <p className="text-sm text-red-600">Chargement impossible.</p>
      ) : !data ? (
        <LoadingState />
      ) : data.personnel.length === 0 ? (
        <p className="text-sm text-ink-500">Aucun membre du personnel n’occupe cette fonction.</p>
      ) : (
        <>
          <p className="mb-3 text-sm text-ink-500">
            {data.personnel.length} membre{data.personnel.length > 1 ? 's' : ''} du personnel
          </p>
          <ul className="max-h-96 divide-y divide-ink-100 overflow-y-auto">
            {data.personnel.map((p) => (
              <li key={p.id} className="flex items-center justify-between gap-3 py-2 text-sm">
                <span className="min-w-0">
                  <span className="font-medium text-ink-900">{p.nom}</span>
                  {p.matricule && <span className="ml-2 text-xs text-ink-400">{p.matricule}</span>}
                </span>
                <span className="shrink-0 text-xs text-ink-500">
                  {[p.specialite?.code, p.section].filter(Boolean).join(' · ') || '—'}
                </span>
              </li>
            ))}
          </ul>
        </>
      )}
    </Modal>
  )
}

/** Fusionne plusieurs fonctions dans l'une d'elles (choisie comme cible). */
function FusionFonctionsModal({ candidates, onClose, onFusionnee }) {
  const [cibleId, setCibleId] = useState(() => String(candidates[0]?.id ?? ''))
  const [busy, setBusy] = useState(false)
  const cible = candidates.find((f) => String(f.id) === String(cibleId))
  const sources = candidates.filter((f) => String(f.id) !== String(cibleId))

  async function fusionner() {
    setBusy(true)
    try {
      const { data } = await api.post('/fonctions/fusionner', {
        cible_id: Number(cibleId),
        source_ids: sources.map((f) => f.id),
      })
      notify(`${data.fusionnees} fonction(s) fusionnée(s) dans « ${data.cible} », ${data.personnel_deplace} personnel déplacé.`, {
        icon: 'success',
      })
      onFusionnee()
    } catch (err) {
      notify(err.response?.data?.message ?? 'La fusion a échoué.', { title: 'Échec', icon: 'error' })
    } finally {
      setBusy(false)
    }
  }

  return (
    <Modal title={`Fusionner ${candidates.length} fonctions`} onClose={onClose}>
      <p className="mb-3 text-sm text-ink-600">
        Tout le personnel sera reporté sur la fonction <strong>cible</strong> ; les autres seront supprimées.
      </p>
      <label className="mb-3 block text-sm">
        <span className="mb-1 block text-ink-700">Fonction cible (celle qui est conservée)</span>
        <SelectField value={cibleId} onChange={(e) => setCibleId(e.target.value)} className="w-full">
          {candidates.map((f) => (
            <option key={f.id} value={f.id}>
              {f.nom}
              {f.est_chef ? ' (chef d’établissement)' : ''}
            </option>
          ))}
        </SelectField>
      </label>
      <p className="mb-4 rounded-lg border border-ink-100 bg-ink-50 px-3 py-2 text-sm text-ink-700">
        Supprimées : <strong>{sources.map((f) => f.nom).join(', ') || '—'}</strong>
      </p>
      <div className="flex gap-2">
        <button type="button" onClick={onClose} className="btn-secondary flex-1">
          Annuler
        </button>
        <button type="button" onClick={fusionner} disabled={busy || !cible || sources.length === 0} className="btn-primary flex-1">
          {busy ? 'Fusion…' : `Fusionner dans « ${cible?.nom ?? '—'} »`}
        </button>
      </div>
    </Modal>
  )
}

/** Référentiel des fonctions du personnel : titres de l'établissement et titre de son chef. */
export default function FonctionsPersonnel() {
  const [fonctions, setFonctions] = useState([])
  const [version, setVersion] = useState(0)
  const [choixOuvert, setChoixOuvert] = useState(false)
  const [detail, setDetail] = useState(null) // id de la fonction ouverte
  const [fusion, setFusion] = useState(null) // { candidates, clearSelection, reload }
  const chef = fonctions.find((f) => f.est_chef)

  async function designer(id) {
    try {
      await api.patch(`/fonctions/${id}/chef`)
      setChoixOuvert(false)
      setVersion((v) => v + 1)
    } catch (err) {
      notify(err.response?.data?.message ?? 'Le titre n’a pas pu être modifié.', { title: 'Échec', icon: 'error' })
    }
  }

  return (
    <div>
      <div className="mb-6 grid gap-4 md:grid-cols-2">
        <div className="card p-5">
          <p className="text-sm text-ink-500">Titre du chef d’établissement</p>
          <p className="mt-1 text-2xl font-bold text-ink-900">{chef?.nom ?? '—'}</p>
          <p className="text-sm text-ink-500">{chef?.nom_en || 'Titre anglais non renseigné'}</p>
          <p className="mt-3 rounded-xl border border-brand-200 bg-brand-50 px-3 py-2 text-sm text-brand-900">
            {chef?.occupants?.length ? (
              <>
                Chef actuel : <strong>{chef.occupants.join(', ')}</strong>
              </>
            ) : (
              'Aucun membre du personnel n’occupe cette fonction.'
            )}
          </p>
          {choixOuvert ? (
            <div className="mt-3 flex flex-wrap items-center gap-2">
              <SelectField
                aria-label="Titre du chef d’établissement"
                value={chef?.id ?? ''}
                onChange={(e) => designer(e.target.value)}
                className="w-72 max-w-full"
              >
                {fonctions.map((f) => (
                  <option key={f.id} value={f.id}>{f.nom}</option>
                ))}
              </SelectField>
              <button type="button" onClick={() => setChoixOuvert(false)} className="btn-ghost">Annuler</button>
            </div>
          ) : (
            <button type="button" onClick={() => setChoixOuvert(true)} className="btn-secondary mt-3">
              <span aria-hidden="true" className="material-symbols-rounded text-[20px]">edit</span>
              Modifier le titre
            </button>
          )}
          <p className="mt-2 text-xs text-ink-400">
            Son assiduité est comptée comme acquise, même en mission.
          </p>
        </div>
        <div className="card p-5">
          <p className="text-sm text-ink-500">Fonctions de l’établissement</p>
          <p className="mt-1 text-4xl font-bold text-brand-700">{fonctions.length}</p>
          <p className="text-sm text-ink-500">Titres enregistrés dans le référentiel.</p>
          <p className="mt-3 text-sm text-ink-700">
            Une fonction est un titre du personnel. Elle ne donne aucun rôle ni aucune permission : les accès se
            règlent dans Accréditations.
          </p>
        </div>
      </div>

      <ResourceTable
        key={version}
        title="Référentiel des fonctions"
        createLabel="Ajouter une fonction"
        resource="/fonctions"
        onLoaded={setFonctions}
        filtres={FILTRES}
        createDefaults={{ niveau: 5 }}
        canDelete={(f) => !f.est_chef && f.enseignants_count === 0}
        onRowClick={(f) => setDetail(f.id)}
        bulkConfig={{
          deleteEndpoint: '/fonctions/bulk-delete',
          updateEndpoint: '/fonctions/bulk-update',
          champs: ['famille', 'niveau', 'administrative'],
          customActions: [
            {
              label: 'Fusionner…',
              onClick: (ids, outils) =>
                ids.length >= 2
                  ? setFusion({ candidates: fonctions.filter((f) => ids.includes(f.id)), ...outils })
                  : notify('Cochez au moins deux fonctions à fusionner.', { icon: 'info' }),
            },
          ],
        }}
        fields={FIELDS}
        columns={[
          { key: 'code', label: 'Code', sortValue: (f) => Number(String(f.code).replace(/\D/g, '')) },
          {
            key: 'nom',
            label: 'Titre FR',
            render: (f) => (
              <span className="font-medium text-ink-900">
                {f.nom}
                {f.est_chef && <span className="badge ml-2 bg-amber-100 text-amber-800">Chef d’établissement</span>}
              </span>
            ),
          },
          { key: 'nom_en', label: 'Titre EN' },
          { key: 'famille', label: 'Famille' },
          {
            key: 'administrative',
            label: 'Classification',
            render: (f) => (f.administrative ? 'Administration' : 'Autre personnel'),
          },
          { key: 'niveau', label: 'Niveau' },
          { key: 'enseignants_count', label: 'Personnel' },
        ]}
      />

      {detail && <DetailFonctionModal fonctionId={detail} onClose={() => setDetail(null)} />}

      {fusion && (
        <FusionFonctionsModal
          candidates={fusion.candidates}
          onClose={() => setFusion(null)}
          onFusionnee={() => {
            setFusion(null)
            fusion.clearSelection()
            fusion.reload()
            setVersion((v) => v + 1)
          }}
        />
      )}
    </div>
  )
}
