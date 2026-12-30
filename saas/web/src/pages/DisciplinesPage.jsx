import { useState } from 'react'
import { useNavigate } from 'react-router-dom'
import FusionDisciplinesModal from '../components/FusionDisciplinesModal'
import MultiSelectField from '../components/MultiSelectField'
import ResourceTable from '../components/ResourceTable'
import SpreadsheetActions from '../components/SpreadsheetActions'
import { notify } from '../lib/swal'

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

/** Une matière sans spécialité est transversale ; sans classe, elle n'est enseignée nulle part. */
const FILTRES = [
  {
    cle: 'specialite',
    label: 'Spécialité',
    tous: 'Toutes les spécialités',
    aucun: 'Aucune spécialité',
    valeurs: (d) => (d.specialites ?? []).map((s) => ({ valeur: s.id, libelle: `${s.code} · ${s.nom}` })),
  },
  {
    cle: 'departement',
    label: 'Département',
    tous: 'Tous les départements',
    aucun: 'Aucun département',
    valeurs: (d) => (d.departements ?? []).map((x) => ({ valeur: x.id, libelle: `${x.code} · ${x.nom}` })),
  },
  {
    cle: 'classe',
    label: 'Enseignée dans',
    tous: 'Toutes les classes',
    aucun: 'Enseignée nulle part',
    valeurs: (d) => (d.classes ?? []).map((c) => ({ valeur: c.classe_id, libelle: c.classe_nom || c.classe_code || '' })),
  },
]

export default function DisciplinesPage() {
  const [refreshKey, setRefreshKey] = useState(0)
  const [fusion, setFusion] = useState(null) // { ids, reload, clearSelection }
  const navigate = useNavigate()

  return (
    <div>
      <SpreadsheetActions entity="disciplines" label="disciplines" onImported={() => setRefreshKey((k) => k + 1)} />
      <ResourceTable
        key={refreshKey}
        title="Disciplines"
        subtitle="Rattachez chaque matière à la ou les spécialités qui l’enseignent. Cliquez une matière pour ses statistiques."
        resource="/disciplines"
        filtres={FILTRES}
        onRowClick={(row) => navigate(`/disciplines/${row.id}`)}
        bulkConfig={{
          deleteEndpoint: '/disciplines/bulk-delete',
          updateEndpoint: '/disciplines/bulk-update',
          // Le nom et le code identifient la matière ; seul le département se
          // pose en commun (les spécialités, propres à chaque matière, non).
          champs: ['departement'],
          customActions: [
            {
              label: 'Fusionner…',
              onClick: (ids, outils) =>
                ids.length === 2
                  ? setFusion({ ids, ...outils })
                  : notify('Cochez exactement deux matières à fusionner.', { icon: 'info' }),
            },
          ],
        }}
        fields={[
          { key: 'nom', label: 'Nom', required: true },
          { key: 'code', label: 'Code', required: true },
          {
            key: 'specialites',
            label: 'Spécialités qui enseignent cette matière (vide des deux = transversale)',
            toForm: (v) => (v ?? []).map((s) => s.id),
            renderInput: (props) => (
              <MultiSelectField {...props} optionsUrl="/specialites" placeholder="Spécialités…" />
            ),
          },
          {
            key: 'departements',
            label: 'Départements (groupes de matières transversales)',
            toForm: (v) => (v ?? []).map((d) => d.id),
            renderInput: (props) => (
              <MultiSelectField {...props} optionsUrl="/departements" placeholder="Départements…" />
            ),
          },
        ]}
        columns={[
          { key: 'nom', label: 'Nom' },
          { key: 'specialites', label: 'Spécialités', render: (d) => codes(d.specialites) },
          { key: 'departements', label: 'Départements', render: (d) => codes(d.departements) },
          {
            key: 'classes',
            label: 'Enseignée dans',
            // Par nombre de classes : celles enseignées nulle part se regroupent en tête.
            sortValue: (d) => (d.classes ?? []).length,
            render: (d) => <ClassesEnseignees classes={d.classes} />,
          },
        ]}
      />
      {fusion && (
        <FusionDisciplinesModal
          ids={fusion.ids}
          onClose={() => setFusion(null)}
          onFusionnee={() => {
            setFusion(null)
            fusion.clearSelection()
            fusion.reload()
          }}
        />
      )}
    </div>
  )
}
