import ResourceTable from '../components/ResourceTable'

/**
 * Comptes backoffice et leur accréditation — dont l'équipe « Conception »
 * (accès technique). Réservé aux accréditations à accès total côté API.
 *
 * Le mot de passe se saisit à la création ; à l'édition, le laisser vide
 * conserve l'actuel (le champ ne pré-remplit jamais un secret).
 */
export default function UtilisateursPage() {
  return (
    <ResourceTable
      title="Utilisateurs"
      createLabel="Nouvel utilisateur"
      resource="/utilisateurs"
      fields={[
        { key: 'name', label: 'Nom', required: true },
        { key: 'email', label: 'Email', required: true },
        {
          key: 'password',
          label: 'Mot de passe (laisser vide pour ne pas changer)',
          type: 'password',
          placeholder: 'Au moins 8 caractères',
        },
        {
          key: 'accreditation_id',
          label: 'Accréditation',
          type: 'select',
          optionsUrl: '/accreditations',
          optionLabel: 'label',
        },
      ]}
      columns={[
        { key: 'name', label: 'Nom' },
        { key: 'email', label: 'Email' },
        {
          key: 'accreditation',
          label: 'Accréditation',
          render: (u) => u.accreditation?.label ?? '—',
          searchValue: (u) => u.accreditation?.label ?? '',
        },
      ]}
      // Un compte administrateur (accréditation à accès total, groupe « * »)
      // ne se supprime pas depuis cette liste : l'API le refuse aussi.
      canDelete={(u) => u.accreditation?.groupe !== '*'}
    />
  )
}
