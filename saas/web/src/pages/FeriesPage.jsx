import ResourceTable from '../components/ResourceTable'

export default function FeriesPage() {
  return (
    <ResourceTable
      title="Jours fériés"
      resource="/feries"
      bulkConfig={{
        // Suppression groupée seule : la date et le libellé nomment chaque
        // jour, rien ne se pose en commun sur une sélection.
        deleteEndpoint: '/feries/bulk-delete',
      }}
      fields={[
        { key: 'date', label: 'Date', type: 'date', required: true },
        { key: 'libelle', label: 'Libellé', required: true },
        { key: 'description', label: 'Description' },
      ]}
    />
  )
}
