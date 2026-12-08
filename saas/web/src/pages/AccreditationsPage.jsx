import ResourceTable from '../components/ResourceTable'

export default function AccreditationsPage() {
  return (
    <ResourceTable
      title="Accréditations"
      resource="/accreditations"
      // « Conception » est une accréditation système (accès technique) : elle
      // s'assigne mais ne se gère pas comme une accréditation de section — on
      // la masque de la liste.
      filterRows={(a) => a.label !== 'Conception'}
      fields={[
        { key: 'label', label: 'Libellé', required: true },
        { key: 'groupe', label: "Groupe (section, ou '*' pour accès total)" },
        { key: 'niveau', label: 'Niveau (1-4)', type: 'number' },
        {
          key: 'exclut_administration',
          label: 'Exclure le personnel administratif (surveillance générale)',
          type: 'checkbox',
        },
        {
          key: 'acces_technique',
          label: 'Accès aux détails techniques (appareils, bornes, points QR, firmwares, WiFi des bornes)',
          type: 'checkbox',
        },
      ]}
      columns={[
        { key: 'label', label: 'Libellé' },
        { key: 'groupe', label: 'Groupe' },
        { key: 'niveau', label: 'Niveau' },
        {
          key: 'exclut_administration',
          label: 'Administration',
          render: (a) => (a.exclut_administration ? 'Exclue' : 'Visible'),
          sortValue: (a) => (a.exclut_administration ? 1 : 0),
        },
        {
          key: 'acces_technique',
          label: 'Technique',
          render: (a) => (a.acces_technique ? 'Oui' : '—'),
          sortValue: (a) => (a.acces_technique ? 1 : 0),
        },
      ]}
    />
  )
}
