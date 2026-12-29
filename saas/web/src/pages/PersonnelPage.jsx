import { useState } from 'react'
import ResourceTable from '../components/ResourceTable'
import SpreadsheetActions from '../components/SpreadsheetActions'
import TeacherPhotoCell from '../components/TeacherPhotoCell'

export default function PersonnelPage() {
  const [refreshKey, setRefreshKey] = useState(0)

  return (
    <div>
      <SpreadsheetActions entity="personnel" label="personnel" onImported={() => setRefreshKey((k) => k + 1)} />

      <ResourceTable
        key={refreshKey}
        title="Personnel"
        resource="/personnel"
        bulkConfig={{
          deleteEndpoint: '/personnel/bulk-delete',
          updateEndpoint: '/personnel/bulk-update',
          // Pas l'identité ni les identifiants (nom, matricule, email, mot de
          // passe, accès admin) : seulement ce qu'une sélection peut partager.
          champs: ['fonction', 'section', 'grade', 'poste', 'heures_dues', 'abattement', 'date_prise_service'],
        }}
        fields={[
          { key: 'nom', label: 'Nom', required: true },
          { key: 'matricule', label: 'Matricule', required: true },
          { key: 'email', label: 'Email', type: 'email' },
          { key: 'fonction', label: 'Fonction' },
          { key: 'section', label: 'Section' },
          {
            key: 'specialite_id',
            label: 'Spécialité de base (affectation)',
            type: 'select',
            optionsUrl: '/specialites',
            optionLabel: 'nom',
          },
          { key: 'grade', label: 'Grade' },
          { key: 'tel', label: 'Téléphone' },
          { key: 'poste', label: 'Poste' },
          { key: 'heures_dues', label: 'Heures dues par semaine', type: 'number' },
          { key: 'abattement', label: 'Abattement (heures par semaine)', type: 'number' },
          { key: 'date_prise_service', label: 'Date de prise de service (donne l’ancienneté)', type: 'date' },
          {
            key: 'password',
            label:
              'Mot de passe app mobile (vide : ChangeMe123! à la création, inchangé en modification)',
            type: 'password',
          },
          { key: 'est_admin', label: 'Accès direct à l’app sans OTP (admin)', type: 'checkbox' },
        ]}
        columns={[
          {
            key: 'photo',
            label: 'Photo',
            sortable: false,
            render: (row) => (
              <TeacherPhotoCell enseignant={row} onUploaded={() => setRefreshKey((k) => k + 1)} />
            ),
          },
          { key: 'nom', label: 'Nom' },
          { key: 'matricule', label: 'Matricule' },
          { key: 'email', label: 'Email' },
          { key: 'fonction', label: 'Fonction' },
          { key: 'section', label: 'Section' },
          { key: 'grade', label: 'Grade' },
          { key: 'tel', label: 'Téléphone' },
          { key: 'poste', label: 'Poste' },
          { key: 'heures_dues', label: 'Heures dues' },
          { key: 'date_prise_service', label: 'Prise de service' },
        ]}
      />
    </div>
  )
}
