import { useState } from 'react'
import { useNavigate } from 'react-router-dom'
import NiveauClasseField from '../components/NiveauClasseField'
import ResourceTable from '../components/ResourceTable'
import SpreadsheetActions from '../components/SpreadsheetActions'
import AffecterExamenModal from '../components/AffecterExamenModal'

export default function ClassesPage() {
  const [refreshKey, setRefreshKey] = useState(0)
  // Affectation d'un examen en lot : { ids, clearSelection }.
  const [affectation, setAffectation] = useState(null)
  const navigate = useNavigate()

  return (
    <div>
      <SpreadsheetActions entity="classes" label="classes" onImported={() => setRefreshKey((k) => k + 1)} />
      {affectation && (
        <AffecterExamenModal
          preselectedIds={affectation.ids}
          onClose={() => setAffectation(null)}
          onDone={() => {
            affectation.clearSelection?.()
            setAffectation(null)
            setRefreshKey((k) => k + 1)
          }}
        />
      )}
      <ResourceTable
        key={refreshKey}
        title="Classes"
        resource="/classes"
        bulkConfig={{
          deleteEndpoint: '/classes/bulk-delete',
          updateEndpoint: '/classes/bulk-update',
          // Seule l'option (métier) se pose en commun : le niveau et la
          // spécialité rattachent la maquette APC et restent à l'édition
          // ligne à ligne (voir ClasseController::bulkUpdate).
          champs: ['option'],
          customActions: [
            {
              label: 'Affecter un examen',
              onClick: (ids, { clearSelection }) => setAffectation({ ids, clearSelection }),
            },
          ],
        }}
        // Cliquer une ligne ouvre la liste des élèves de la classe. Les actions
        // (Maquette, Enseignants, éditer, supprimer) ne la déclenchent pas.
        onRowClick={(row) => navigate(`/eleves/classe/${row.id}`)}
        fields={[
          { key: 'nom', label: 'Nom', required: true },
          { key: 'code', label: 'Code', required: true },
          {
            key: 'specialite_id',
            label: 'Spécialité (référentiel APC)',
            type: 'select',
            optionsUrl: '/specialites',
            optionLabel: 'nom',
          },
          // Après la spécialité : ce sont ses niveaux qui sont proposés.
          { key: 'niveau', label: 'Niveau', renderInput: (props) => <NiveauClasseField {...props} /> },
          // Option de métier (Bâtiment, Électrotechnique, Menuiserie…) : s'imprime
          // sur le bulletin sous la forme « niveau option ».
          { key: 'option', label: 'Option (métier)' },
          // Système de notation : APC (modules + crédits, le défaut) ou classique
          // (matières + séquences + coefficients). Pilote la maquette ou l'écran
          // Matières selon le cas. Modifiable aussi en lot dans la configuration.
          {
            key: 'systeme_notation',
            label: 'Système de notation',
            type: 'select',
            options: [
              { value: 'apc', label: 'APC (modules et crédits)' },
              { value: 'classique', label: 'Classique (matières et coefficients)' },
            ],
          },
          { key: 'effectif', label: 'Effectif', type: 'number' },
          // Classe d'examen : rattachée à un examen du catalogue ; son code
          // s'imprime sur les photos d'examen.
          {
            key: 'est_classe_examen',
            label: "Classe d'examen",
            type: 'select',
            options: [
              { value: '0', label: 'Non' },
              { value: '1', label: 'Oui' },
            ],
            toForm: (v) => (v ? '1' : '0'),
          },
          {
            key: 'examen_id',
            label: 'Examen',
            type: 'select',
            optionsUrl: '/examens',
            optionLabel: 'nom',
            toForm: (v) => (v ? String(v) : ''),
          },
        ]}
        columns={[
          { key: 'nom', label: 'Nom' },
          { key: 'niveau', label: 'Niveau' },
          // Déduit du niveau par l'API (CycleNiveau), non saisi.
          { key: 'cycle', label: 'Cycle', render: (row) => (row.cycle ? `Cycle ${row.cycle}` : '—') },
          {
            key: 'specialite',
            label: 'Spécialité',
            // La colonne texte est tenue en miroir du rattachement : elle
            // reste renseignée sur les classes saisies avant le référentiel.
            render: (row) => row.specialite_apc?.code ?? row.specialite ?? '—',
          },
          // Élèves inscrits cette année, et non le champ `effectif` saisi à la main.
          { key: 'inscrits_count', label: 'Effectif' },
        ]}
        extraRowActions={(row) => (
          <>
            {row.systeme_notation === 'classique' ? (
              <button type="button" onClick={() => navigate(`/classes/${row.id}/matieres`)} className="btn-ghost">
                Matières
              </button>
            ) : (
              <button type="button" onClick={() => navigate(`/classes/${row.id}/maquette`)} className="btn-ghost">
                Maquette
              </button>
            )}
            <button type="button" onClick={() => navigate(`/attributions?classe=${row.id}`)} className="btn-ghost">
              Enseignants
            </button>
          </>
        )}
      />
    </div>
  )
}
