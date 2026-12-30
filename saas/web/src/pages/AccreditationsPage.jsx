import MultiSelectField from '../components/MultiSelectField'
import ResourceTable from '../components/ResourceTable'

/** Codes d'une liste de { code } liée, pour l'affichage compact en colonne. */
const codes = (liste) => (liste ?? []).map((o) => o.code).join(', ') || '—'

export default function AccreditationsPage() {
  return (
    <ResourceTable
      title="Accréditations"
      subtitle="La portée se décrit par accès total, par spécialités (animateur / censeur) et/ou par classes (surveillant général)."
      resource="/accreditations"
      // Nouvelle accréditation : gère la scolarité par défaut (comportement
      // historique). On décoche pour un rôle purement pédagogique (Générale).
      createDefaults={{ gere_scolarite: true }}
      bulkConfig={{
        deleteEndpoint: '/accreditations/bulk-delete',
        updateEndpoint: '/accreditations/bulk-update',
        champs: ['specialites', 'classes', 'departements', 'acces_total', 'exclut_administration', 'acces_technique', 'gere_scolarite'],
      }}
      // Les accréditations système (ex. « Conception ») s'assignent mais ne se
      // gèrent pas comme les autres : masquées de la liste.
      filterRows={(a) => !a.systeme}
      fields={[
        { key: 'label', label: 'Libellé', required: true },
        {
          key: 'acces_total',
          label: 'Accès total (Direction) — voit et gère tout',
          type: 'checkbox',
        },
        {
          key: 'specialites',
          label: 'Spécialités suivies (animateur pédagogique / censeur)',
          toForm: (v) => (v ?? []).map((s) => s.id),
          renderInput: (props) => (
            <MultiSelectField {...props} optionsUrl="/specialites" placeholder="Spécialités…" />
          ),
        },
        {
          key: 'classes',
          label: 'Classes confiées (surveillant général)',
          toForm: (v) => (v ?? []).map((c) => c.id),
          renderInput: (props) => (
            <MultiSelectField {...props} optionsUrl="/classes" optionLabel={(c) => c.nom || c.code} placeholder="Classes…" />
          ),
        },
        {
          key: 'departements',
          label: 'Départements gérés (pédagogie des matières transversales, sans classe ni élève)',
          toForm: (v) => (v ?? []).map((d) => d.id),
          renderInput: (props) => (
            <MultiSelectField {...props} optionsUrl="/departements" placeholder="Départements…" />
          ),
        },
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
        {
          key: 'gere_scolarite',
          label: 'Gère la scolarité — créer/modifier des classes, ajouter et inscrire des élèves (décochez pour un rôle purement pédagogique, ex. section Générale)',
          type: 'checkbox',
        },
        // Hérité : l'ancien périmètre texte, conservé le temps de la transition.
        { key: 'groupe', label: "Groupe texte (hérité, optionnel)" },
      ]}
      columns={[
        { key: 'label', label: 'Libellé' },
        {
          key: 'acces_total',
          label: 'Accès total',
          render: (a) => (a.acces_total ? 'Oui' : '—'),
          sortValue: (a) => (a.acces_total ? 1 : 0),
        },
        { key: 'specialites', label: 'Spécialités', render: (a) => codes(a.specialites), sortable: false },
        { key: 'classes', label: 'Classes', render: (a) => codes(a.classes), sortable: false },
        { key: 'departements', label: 'Départements', render: (a) => codes(a.departements), sortable: false },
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
        {
          key: 'gere_scolarite',
          label: 'Scolarité',
          render: (a) => (a.gere_scolarite ? 'Oui' : 'Non'),
          sortValue: (a) => (a.gere_scolarite ? 1 : 0),
        },
      ]}
    />
  )
}
