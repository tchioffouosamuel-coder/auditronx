import { useEffect, useState } from 'react'
import DropdownButton from '../DropdownButton'
import Modal from '../Modal'
import api from '../../lib/api'
import { useTaches } from '../../context/TachesContext'
import { useTenant } from '../../context/TenantContext'
import { chargerEntete } from '../../lib/exports/entete'
import { nomFichierSafe, telechargerBlob } from '../../lib/exports/telecharger'
import { todayIso } from '../../lib/datetime'
import { notify } from '../../lib/swal'

/**
 * Export des emplois du temps en PDF (rouge), Excel (vert) et Word (bleu), par
 * menu déroulant. Portées : par classe, individuel (un enseignant), par niveau,
 * par spécialité et par section (emplois individuels des enseignants concernés).
 *
 * Tout est généré côté navigateur (grilles xlsx/docx + PDF). Le PDF des
 * enseignants réutilise la fiche individuelle officielle (emploi.js) ; les
 * classes utilisent une grille compacte.
 */
const FORMATS = [
  { key: 'excel', label: 'Excel', icon: 'grid_on', ext: 'xlsx', bouton: 'rounded-xl bg-green-600 px-3.5 py-2 text-sm font-semibold text-white shadow-sm transition hover:bg-green-700' },
  { key: 'pdf', label: 'PDF', icon: 'picture_as_pdf', ext: 'pdf', bouton: 'rounded-xl bg-red-600 px-3.5 py-2 text-sm font-semibold text-white shadow-sm transition hover:bg-red-700' },
  { key: 'word', label: 'Word', icon: 'description', ext: 'docx', bouton: 'rounded-xl bg-blue-600 px-3.5 py-2 text-sm font-semibold text-white shadow-sm transition hover:bg-blue-700' },
]
const FMT = { excel: 'Excel', pdf: 'PDF', word: 'Word' }

const SCOPES = [
  { key: 'par-classe', label: 'Toutes les classes', icon: 'meeting_room', type: 'classe', choix: null },
  { key: 'individuel', label: 'Un enseignant', icon: 'person', type: 'enseignant', choix: 'enseignant' },
  { key: 'par-niveau', label: 'Par niveau', icon: 'stairs', type: 'classe', choix: 'niveau' },
  { key: 'par-specialite', label: 'Par spécialité (enseignants)', icon: 'engineering', type: 'enseignant', choix: 'specialite' },
  { key: 'par-section', label: 'Par section (enseignants)', icon: 'account_tree', type: 'enseignant', choix: 'section' },
]

/** Petit sélecteur modal : liste filtrable d'options { value, label }. */
function ChoixModal({ titre, options, onChoisir, onClose }) {
  const [q, setQ] = useState('')
  const filtres = q.trim()
    ? options.filter((o) => o.label.toLowerCase().includes(q.trim().toLowerCase()))
    : options
  return (
    <Modal title={titre} onClose={onClose}>
      <div className="space-y-3">
        <input value={q} onChange={(e) => setQ(e.target.value)} placeholder="Filtrer…" autoFocus className="field w-full" />
        <div className="max-h-80 space-y-1 overflow-y-auto">
          {filtres.length === 0 ? (
            <p className="py-6 text-center text-sm text-ink-400">Aucun élément.</p>
          ) : (
            filtres.map((o) => (
              <button
                key={o.value}
                type="button"
                onClick={() => onChoisir(o)}
                className="block w-full truncate rounded-lg border border-ink-100 bg-white px-3 py-2 text-left text-sm font-medium text-ink-900 transition hover:border-brand-300 hover:bg-brand-50"
              >
                {o.label}
              </button>
            ))
          )}
        </div>
      </div>
    </Modal>
  )
}

function anneeScolaire() {
  const [an, mois] = todayIso().split('-').map(Number)
  return mois >= 9 ? `${an}/${an + 1}` : `${an - 1}/${an}`
}

const distinct = (vals) => [...new Set(vals.filter((v) => v != null && String(v).trim() !== ''))]

export default function MenusExportEmplois({ creneaux }) {
  const { lancerTache } = useTaches()
  const { code, branding } = useTenant()
  const [classesMeta, setClassesMeta] = useState([])
  // Choix en attente : { format, scope } tant que la cible n'est pas choisie.
  const [choixPour, setChoixPour] = useState(null)

  useEffect(() => {
    api.get('/classes/effectifs').then(({ data }) => setClassesMeta(data.classes ?? [])).catch(() => setClassesMeta([]))
  }, [])

  /** Options du sélecteur selon la portée. */
  function optionsChoix(scope) {
    if (scope.choix === 'enseignant') {
      const vus = new Map()
      for (const c of creneaux) if (c.enseignant_id && !vus.has(c.enseignant_id)) vus.set(c.enseignant_id, c.enseignant?.nom ?? `Enseignant #${c.enseignant_id}`)
      return [...vus.entries()].map(([value, label]) => ({ value, label })).sort((a, b) => a.label.localeCompare(b.label, 'fr'))
    }
    const champ = scope.choix // 'niveau' | 'specialite' | 'section'
    return distinct(classesMeta.map((c) => c[champ])).sort((a, b) => String(a).localeCompare(String(b), 'fr')).map((v) => ({ value: v, label: v }))
  }

  /** Entités à exporter (classes ou enseignants) avec leurs créneaux. */
  function entites(scope, cible) {
    if (scope.type === 'classe') {
      let classes = classesMeta
      if (scope.key === 'par-niveau') classes = classes.filter((c) => c.niveau === cible)
      return classes
        .map((c) => ({ id: c.id, nom: c.nom || c.code, type: 'classe', creneaux: creneaux.filter((cr) => cr.classe_id === c.id) }))
        .filter((e) => e.creneaux.length)
        .sort((a, b) => a.nom.localeCompare(b.nom, 'fr'))
    }
    // Enseignants
    if (scope.key === 'individuel') {
      const crs = creneaux.filter((cr) => String(cr.enseignant_id) === String(cible))
      return crs.length ? [{ id: cible, nom: crs[0].enseignant?.nom ?? 'Enseignant', type: 'enseignant', creneaux: crs }] : []
    }
    // par spécialité / section : enseignants qui enseignent dans ces classes,
    // avec leur emploi du temps COMPLET.
    const champ = scope.key === 'par-specialite' ? 'specialite' : 'section'
    const classeIds = new Set(classesMeta.filter((c) => c[champ] === cible).map((c) => c.id))
    const ids = distinct(creneaux.filter((cr) => classeIds.has(cr.classe_id)).map((cr) => cr.enseignant_id))
    return ids
      .map((id) => ({ id, nom: creneaux.find((cr) => cr.enseignant_id === id)?.enseignant?.nom ?? 'Enseignant', type: 'enseignant', creneaux: creneaux.filter((cr) => cr.enseignant_id === id) }))
      .sort((a, b) => a.nom.localeCompare(b.nom, 'fr'))
  }

  async function generer(format, scope, cible) {
    const liste = entites(scope, cible)
    if (liste.length === 0) {
      notify('Aucun emploi du temps pour cette sélection.', { icon: 'info' })
      return
    }
    const annee = anneeScolaire()
    const etablissement = branding?.nom_court || branding?.nom || ''
    const libelleCible = cible && scope.choix !== 'enseignant' ? ` ${cible}` : ''
    const base = nomFichierSafe(`emplois-${scope.key}${libelleCible}`)

    await lancerTache({
      titre: `${FMT[format]} — ${scope.label}`,
      sousTitre: liste.length > 1 ? `${liste.length} emplois du temps` : liste[0].nom,
      executer: async (maj) => {
        maj(0.08, 'Préparation…')
        const [periodesTout, entete, g] = await Promise.all([
          api.get('/periodes-cours', { params: { type: 'tout' } }).then((r) => r.data.data ?? []),
          chargerEntete(),
          import('../../lib/exports/emploiGrilles'),
        ])
        const titreDoc = 'EMPLOIS DU TEMPS'
        const sousTitre = `Année ${annee}`

        if (format === 'excel' || format === 'word') {
          const documents = liste.map((e) => ({
            titre: e.nom,
            sousTitre: e.type === 'classe' ? 'Classe' : 'Enseignant',
            creneaux: e.creneaux,
            cellule: e.type === 'classe' ? g.celluleClasse : g.celluleEnseignant,
          }))
          maj(0.5, 'Génération…')
          const blob = format === 'excel'
            ? g.genererEmploisExcel({ etablissement, titre: titreDoc, sousTitre, documents, periodes: periodesTout })
            : await g.genererEmploisWord({ etablissement, titre: titreDoc, sousTitre, documents, periodes: periodesTout })
          telechargerBlob(blob, `${base}.${format === 'excel' ? 'xlsx' : 'docx'}`)
          maj(1, 'Terminé')
          return
        }

        // PDF
        if (scope.type === 'classe') {
          maj(0.5, 'Génération du PDF…')
          const documents = liste.map((e) => ({ titre: e.nom, sousTitre: '', creneaux: e.creneaux, cellule: g.celluleClasse }))
          telechargerBlob(g.genererEmploisPdf({ entete, titre: titreDoc, documents, periodes: periodesTout }), `${base}.pdf`)
          maj(1, 'Terminé')
          return
        }

        // PDF enseignants : fiche individuelle officielle, une par enseignant.
        const [{ genererEmploiIndividuelPdf }, { codeBarres, referenceDocument }, { zipper }] = await Promise.all([
          import('../../lib/exports/emploi'),
          import('../../lib/exports/codebarres'),
          import('../../lib/exports/generateurs'),
        ])
        const entrees = []
        for (let i = 0; i < liste.length; i++) {
          const e = liste[i]
          maj(0.3 + (i / liste.length) * 0.6, `${e.nom} (${i + 1}/${liste.length})`)
          let fiche = { nom: e.nom }
          try {
            fiche = (await api.get(`/personnel/${e.id}`)).data
          } catch {
            // Fiche inaccessible (périmètre) : grille seule, rubriques en pointillés.
          }
          const blob = genererEmploiIndividuelPdf({
            entete,
            enseignant: fiche,
            creneaux: fiche.emploi_du_temps ?? e.creneaux,
            periodes: periodesTout,
            annee,
            codeBarres: codeBarres(referenceDocument(code, `EMPLOI-${e.id}`, annee)),
          })
          entrees.push({ nom: `emploi-${nomFichierSafe(e.nom)}.pdf`, blob })
        }
        if (entrees.length === 1) {
          telechargerBlob(entrees[0].blob, `${base}.pdf`)
        } else {
          maj(0.95, 'Compression…')
          telechargerBlob(await zipper(entrees), `${base}.zip`)
        }
        maj(1, 'Terminé')
      },
    })
  }

  function surScope(format, scope) {
    if (scope.choix) setChoixPour({ format, scope })
    else generer(format, scope)
  }

  return (
    <>
      {FORMATS.map((format) => (
        <DropdownButton
          key={format.key}
          icon={format.icon}
          label={format.label}
          buttonClassName={format.bouton}
          items={SCOPES.map((scope) => ({
            key: scope.key,
            label: scope.label,
            icon: scope.icon,
            onClick: () => surScope(format.key, scope),
          }))}
        />
      ))}

      {choixPour && (
        <ChoixModal
          titre={choixPour.scope.label}
          options={optionsChoix(choixPour.scope)}
          onClose={() => setChoixPour(null)}
          onChoisir={(o) => {
            const { format, scope } = choixPour
            setChoixPour(null)
            generer(format, scope, o.value)
          }}
        />
      )}
    </>
  )
}
