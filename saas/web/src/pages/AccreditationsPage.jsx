import ResourceTable from '../components/ResourceTable'

export default function AccreditationsPage() {
  return (
    <ResourceTable
      title="Accréditations"
      resource="/accreditations"
      // Les accréditations système (ex. « Conception ») s'assignent mais ne se
      // gèrent pas comme les accréditations de section : masquées de la liste.
      // Le drapeau en base résiste au renommage, contrairement au libellé.
      filterRows={(a) => !a.systeme}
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
