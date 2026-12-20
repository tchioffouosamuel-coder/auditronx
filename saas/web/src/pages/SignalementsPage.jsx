import ResourceTable from '../components/ResourceTable'

export default function SignalementsPage() {
  return (
    <ResourceTable
      title="Signalements & justificatifs"
      resource="/signalements"
      bulkConfig={{
        deleteEndpoint: '/signalements/bulk-delete',
        updateEndpoint: '/signalements/bulk-update',
        // L'enseignant et la date restent propres à chaque signalement ; le
        // motif et la durée peuvent se poser en commun.
        champs: ['motif', 'duree_jours'],
      }}
      columns={[
        { key: 'enseignant', label: 'Enseignant', render: (r) => r.enseignant?.nom },
        { key: 'date', label: 'Date' },
        { key: 'motif', label: 'Motif' },
        { key: 'duree_jours', label: 'Durée (j)' },
      ]}
      fields={[
        { key: 'enseignant_id', label: 'Enseignant', type: 'select', optionsUrl: '/personnel?per_page=500', required: true },
        { key: 'date', label: 'Date', type: 'date', required: true },
        { key: 'motif', label: 'Motif', required: true },
        { key: 'duree_jours', label: 'Durée (jours)', type: 'number' },
      ]}
    />
  )
}
