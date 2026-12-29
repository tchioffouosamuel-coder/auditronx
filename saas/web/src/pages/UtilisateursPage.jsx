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
      bulkConfig={{
        deleteEndpoint: '/utilisateurs/bulk-delete',
        updateEndpoint: '/utilisateurs/bulk-update',
        // Le nom, l'email et le mot de passe sont propres à chaque compte.
        champs: ['accreditation_id'],
      }}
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
        {
          // Distingue les comptes d'administration des comptes enseignants
          // (liés à une fiche, utilisateurs de l'app mobile), désormais listés
          // ici aussi — utile notamment pour leur assigner une accréditation.
          key: 'type',
          label: 'Type',
          render: (u) => (u.enseignant_id ? 'Enseignant' : 'Backoffice'),
          searchValue: (u) => (u.enseignant_id ? 'Enseignant' : 'Backoffice'),
        },
      ]}
      // Pas de suppression depuis cette liste pour : un compte administrateur
      // (accès total, groupe « * » — l'API le refuse aussi) ni un compte
      // enseignant (il se gère sous Personnel ; le supprimer ici retirerait son
      // accès à l'app sans toucher la fiche).
      canDelete={(u) => u.accreditation?.groupe !== '*' && !u.enseignant_id}
    />
  )
}
