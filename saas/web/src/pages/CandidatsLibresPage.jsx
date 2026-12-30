import { useState } from 'react'
import ResourceTable from '../components/ResourceTable'
import ElevePhotoButton from '../components/ElevePhotoButton'
import ImportPhotosLot from '../components/ImportPhotosLot'
import { useTaches } from '../context/TachesContext'
import { formatDate } from '../lib/datetime'
import { genererCartesPdf, carteDepuisCandidat } from '../lib/exports/cartes'
import { telechargerBlob } from '../lib/exports/telecharger'
import { notify } from '../lib/swal'

/**
 * Candidats libres (§photos & carte scolaire). Fiches autonomes (hors classe) :
 * identité, photo et génération de la carte. Le CRUD s'appuie sur ResourceTable
 * (même socle que les élèves) ; la photo réutilise ElevePhotoButton pointé sur
 * l'endpoint candidats. L'import groupé et la génération de cartes travaillent
 * sur les lignes déjà chargées par le tableau (`onLoaded`).
 */
export default function CandidatsLibresPage() {
  const { lancerTache } = useTaches()
  const [sujets, setSujets] = useState([])
  const [refreshKey, setRefreshKey] = useState(0)

  const uploadUrlFor = (s) => `/candidats-libres/${s.id}/photo`

  async function genererCartes() {
    if (sujets.length === 0) {
      notify('Aucun candidat à imprimer.', { title: 'Rien à générer', icon: 'warning' })
      return
    }
    await lancerTache({
      titre: 'Cartes des candidats libres',
      sousTitre: `${sujets.length} candidat(s)`,
      executer: async (maj) => {
        const blob = await genererCartesPdf(sujets.map(carteDepuisCandidat), {}, maj)
        telechargerBlob(blob, 'cartes-candidats-libres.pdf')
      },
    })
  }

  return (
    <div>
      <h1 className="page-title mb-1">Candidats libres</h1>
      <p className="page-subtitle mb-4">
        Personnes présentées à un examen sans être élèves réguliers : identité, photo et carte.
      </p>

      <div className="card mb-4 space-y-3 p-4">
        <ImportPhotosLot
          sujets={sujets}
          uploadUrlFor={uploadUrlFor}
          onTermine={() => setRefreshKey((k) => k + 1)}
        />
        <div>
          <button type="button" className="btn-primary" onClick={genererCartes}>
            <span aria-hidden="true" className="material-symbols-rounded text-[18px]">badge</span>
            Générer les cartes
          </button>
        </div>
      </div>

      <ResourceTable
        key={refreshKey}
        title="Fiches candidats"
        createLabel="Nouveau candidat"
        resource="/candidats-libres"
        onLoaded={setSujets}
        fields={[
          { key: 'nom', label: 'Nom', required: true },
          { key: 'prenoms', label: 'Prénoms' },
          { key: 'numero_candidat', label: 'N° de candidat' },
          {
            key: 'sexe',
            label: 'Sexe',
            type: 'select',
            options: [
              { value: 'F', label: 'Féminin' },
              { value: 'M', label: 'Masculin' },
            ],
          },
          { key: 'date_naissance', label: 'Date de naissance', type: 'date', toForm: (v) => (v ? String(v).slice(0, 10) : '') },
          { key: 'lieu_naissance', label: 'Lieu de naissance' },
          { key: 'telephone', label: 'Téléphone' },
          { key: 'examen', label: 'Examen' },
          { key: 'serie', label: 'Série / Option' },
        ]}
        columns={[
          {
            key: 'photo_url',
            label: 'Photo',
            sortable: false,
            render: (row) => (
              <ElevePhotoButton
                eleve={row}
                uploadUrl={`/candidats-libres/${row.id}/photo`}
                deleteUrl={`/candidats-libres/${row.id}/photo`}
              />
            ),
          },
          { key: 'numero_candidat', label: 'N° candidat', render: (row) => row.numero_candidat || '—' },
          { key: 'nom_complet', label: 'Nom' },
          { key: 'sexe', label: 'Sexe' },
          { key: 'date_naissance', label: 'Né(e) le', render: (row) => formatDate(row.date_naissance) },
          { key: 'lieu_naissance', label: 'À' },
          { key: 'examen', label: 'Examen', render: (row) => row.examen || '—' },
          { key: 'serie', label: 'Série', render: (row) => row.serie || '—' },
          { key: 'telephone', label: 'Téléphone', render: (row) => row.telephone || '—' },
        ]}
      />
    </div>
  )
}
