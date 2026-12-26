import { useState } from 'react'
import { useNavigate } from 'react-router-dom'
import MultiSelectField from '../components/MultiSelectField'
import ResourceTable from '../components/ResourceTable'
import SpreadsheetActions from '../components/SpreadsheetActions'

const codes = (liste) => (liste ?? []).map((s) => s.code).join(', ') || '—'

/** La liste des classes où une matière est enseignée : code · coef · enseignant. */
function ClassesEnseignees({ classes }) {
  const liste = classes ?? []
  if (liste.length === 0) return <span className="text-ink-400">—</span>
  return (
    <div>
      <span className="mb-1 inline-block rounded-full bg-brand-50 px-2 py-0.5 text-xs font-semibold text-brand-700">
        {liste.length} classe{liste.length > 1 ? 's' : ''}
      </span>
      <div className="max-h-28 space-y-0.5 overflow-y-auto pr-1">
        {liste.map((c) => (
          <div key={c.classe_id} className="text-xs text-ink-600 whitespace-nowrap">
            <span className="font-semibold text-ink-800">{c.classe_code}</span>
            <span className="text-ink-400"> · coef {c.coefficient} · </span>
            {c.enseignant ? c.enseignant : <span className="text-amber-700">non attribué</span>}
          </div>
        ))}
      </div>
    </div>
  )
}

export default function DisciplinesPage() {
  const [refreshKey, setRefreshKey] = useState(0)
  const navigate = useNavigate()

  return (
    <div>
      <SpreadsheetActions entity="disciplines" label="disciplines" onImported={() => setRefreshKey((k) => k + 1)} />
      <ResourceTable
        key={refreshKey}
        title="Disciplines"
        subtitle="Rattachez chaque matière à la ou les spécialités qui l’enseignent. Cliquez une matière pour ses statistiques."
        resource="/disciplines"
        onRowClick={(row) => navigate(`/disciplines/${row.id}`)}
        bulkConfig={{
          deleteEndpoint: '/disciplines/bulk-delete',
          updateEndpoint: '/disciplines/bulk-update',
          // Le nom et le code identifient la matière ; seul le département se
          // pose en commun (les spécialités, propres à chaque matière, non).
          champs: ['departement'],
        }}
        fields={[
          { key: 'nom', label: 'Nom', required: true },
          { key: 'code', label: 'Code', required: true },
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
          { key: 'specialites', label: 'Spécialités', render: (d) => codes(d.specialites), sortable: false },
          {
            key: 'classes',
            label: 'Enseignée dans',
            sortable: false,
            render: (d) => <ClassesEnseignees classes={d.classes} />,
          },
        ]}
      />
    </div>
  )
}
