import { useState } from 'react'
import MultiSelectField from '../components/MultiSelectField'
import ResourceTable from '../components/ResourceTable'
import SpreadsheetActions from '../components/SpreadsheetActions'

const codes = (liste) => (liste ?? []).map((s) => s.code).join(', ') || '—'

export default function DisciplinesPage() {
  const [refreshKey, setRefreshKey] = useState(0)

  return (
    <div>
      <SpreadsheetActions entity="disciplines" label="disciplines" onImported={() => setRefreshKey((k) => k + 1)} />
      <ResourceTable
        key={refreshKey}
        title="Disciplines"
        subtitle="Rattachez chaque matière à la ou les spécialités qui l’enseignent."
        resource="/disciplines"
        bulkConfig={{
          deleteEndpoint: '/disciplines/bulk-delete',
          updateEndpoint: '/disciplines/bulk-update',
          // Le nom et le code identifient la matière : seul le coefficient se
          // pose en commun (les spécialités, propres à chaque matière, non).
          champs: ['coefficient'],
        }}
        fields={[
          { key: 'nom', label: 'Nom', required: true },
          { key: 'code', label: 'Code', required: true },
          { key: 'coefficient', label: 'Coefficient', type: 'number' },
          {
            key: 'specialites',
            label: 'Spécialités qui enseignent cette matière (vide = transversale)',
            toForm: (v) => (v ?? []).map((s) => s.id),
            renderInput: (props) => (
              <MultiSelectField {...props} optionsUrl="/specialites" placeholder="Spécialités…" />
            ),
          },
        ]}
        columns={[
          { key: 'nom', label: 'Nom' },
          { key: 'code', label: 'Code' },
          { key: 'coefficient', label: 'Coef.' },
          { key: 'specialites', label: 'Spécialités', render: (d) => codes(d.specialites), sortable: false },
        ]}
      />
    </div>
  )
}
