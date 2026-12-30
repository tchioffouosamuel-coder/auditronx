import { useState } from 'react'
import api from '../lib/api'
import { notify } from '../lib/swal'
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

/** Référentiel des fonctions du personnel : titres de l'établissement et titre de son chef. */
export default function FonctionsPersonnel() {
  const [fonctions, setFonctions] = useState([])
  const [version, setVersion] = useState(0)
  const [choixOuvert, setChoixOuvert] = useState(false)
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
    </div>
  )
}
