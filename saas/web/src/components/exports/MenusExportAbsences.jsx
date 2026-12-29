import { useTaches } from '../../context/TachesContext'
import { useTenant } from '../../context/TenantContext'
import { chargerEntete } from '../../lib/exports/entete'
import { telechargerBlob } from '../../lib/exports/telecharger'
import api from '../../lib/api'
import { notify } from '../../lib/swal'

/**
 * Téléchargement des absences des élèves d'un trimestre donné — Excel (vert),
 * PDF (rouge), Word (bleu). Un seul fichier couvrant toutes les classes, une
 * feuille (Excel) ou une page (PDF/Word) par classe. Les heures retenues sont
 * celles qui pèsent au bulletin : la saisie manuelle si elle existe, sinon le
 * cumul des appels. Tout est généré côté navigateur, dans une tâche suivie.
 */
const FORMATS = [
  { key: 'excel', label: 'Excel', icon: 'grid_on', bouton: 'bg-green-600 hover:bg-green-700' },
  { key: 'pdf', label: 'PDF', icon: 'picture_as_pdf', bouton: 'bg-red-600 hover:bg-red-700' },
  { key: 'word', label: 'Word', icon: 'description', bouton: 'bg-blue-600 hover:bg-blue-700' },
]
const FORMAT_LABEL = { excel: 'Excel', pdf: 'PDF', word: 'Word' }
const EXT = { excel: 'xlsx', pdf: 'pdf', word: 'docx' }

// Heures effectivement retenues au bulletin : la saisie manuelle prime, sinon le
// cumul des appels (0 et saisie restent distincts, d'où le `??` et pas `||`).
const effNJ = (r) => r.heures_non_justifiees ?? r.cumul_non_justifiees ?? 0
const effJ = (r) => r.heures_justifiees ?? r.cumul_justifiees ?? 0

const COLONNES = [
  { label: 'Élève', valeur: (r) => r.nom_complet ?? '', largeur: 34 },
  { label: 'Matricule', valeur: (r) => r.matricule_national ?? '', largeur: 18 },
  { label: 'Abs. non justifiées (h)', valeur: (r) => effNJ(r), largeur: 16 },
  { label: 'Abs. justifiées (h)', valeur: (r) => effJ(r), largeur: 16 },
  { label: 'Sanction', valeur: (r) => r.sanctions ?? '', largeur: 24 },
]

/** Jeton de nom de fichier : lettres, chiffres, « _ », « - » ; le reste en « _ ». */
const assaini = (s) => String(s).trim().replace(/[^\w.-]+/g, '_').replace(/^_+|_+$/g, '') || 'X'

/** Horodatage compact AAAAMMJJHHMM. */
function horodatage() {
  const d = new Date()
  const p = (n) => String(n).padStart(2, '0')
  return `${d.getFullYear()}${p(d.getMonth() + 1)}${p(d.getDate())}${p(d.getHours())}${p(d.getMinutes())}`
}

export default function MenusExportAbsences({ classes, trimestre, annee }) {
  const { lancerTache } = useTaches()
  const { branding } = useTenant()

  async function generer(format) {
    if (!classes.length) {
      notify('Aucune classe à exporter.', { icon: 'info' })
      return
    }
    const stamp = horodatage()
    const anneeNom = annee || String(new Date().getFullYear())

    await lancerTache({
      titre: `${FORMAT_LABEL[format]} — Absences T${trimestre}`,
      sousTitre: `Trimestre ${trimestre} · ${anneeNom}`,
      executer: async (maj) => {
        maj(0.03, 'Collecte des absences…')
        const groupes = []
        for (let i = 0; i < classes.length; i++) {
          const c = classes[i]
          maj(0.03 + (i / classes.length) * 0.5, `${c.nom || c.code} (${i + 1}/${classes.length})`)
          try {
            const { data } = await api.get('/absences-eleves', {
              params: { classe_id: c.id, trimestre, ...(annee ? { annee } : {}) },
            })
            const lignes = data.eleves ?? []
            if (lignes.length) {
              groupes.push({ titre: data.classe?.nom || data.classe?.code || c.nom || c.code, code: data.classe?.code || c.code, lignes })
            }
          } catch {
            // Classe hors périmètre : on la saute sans interrompre l'export.
          }
        }

        if (groupes.length === 0) {
          notify('Aucune donnée d’absence pour ce trimestre.', { icon: 'info' })
          maj(1, 'Terminé')
          return
        }

        const g = await import('../../lib/exports/generateurs')
        const titre = `ABSENCES DES ÉLÈVES — TRIMESTRE ${trimestre} — ${anneeNom}`
        const nom = `Absences_T${trimestre}_${assaini(anneeNom)}_${stamp}`

        if (format === 'excel') {
          maj(0.7, 'Génération du classeur…')
          const etablissement = branding?.nom_court || branding?.nom || ''
          const blob = g.genererExcel({ etablissement, titre, groupes, colonnes: COLONNES, options: { feuilleParGroupe: true } })
          telechargerBlob(blob, `${nom}.xlsx`)
          maj(1, 'Terminé')
          return
        }

        // PDF / Word : liste officielle, une page par classe (sans cartouche
        // Garçons/Filles — hors sujet pour les absences).
        maj(0.6, 'Préparation de l’en-tête…')
        const entete = await chargerEntete()
        const documents = groupes.map((groupe) => ({
          groupe,
          titreFr: `ABSENCES — ${String(groupe.titre).replace(/_/g, ' ')} — TRIMESTRE ${trimestre}`,
          titreEn: null,
          effectif: null,
          codeBarres: null,
        }))
        maj(0.75, 'Génération du document…')
        const blob =
          format === 'pdf'
            ? g.genererPdf({ entete, colonnes: COLONNES, documents, orientation: 'portrait' })
            : await g.genererWord({ entete, colonnes: COLONNES, documents, orientation: 'portrait' })
        telechargerBlob(blob, `${nom}.${EXT[format]}`)
        maj(1, 'Terminé')
      },
    })
  }

  return (
    <div className="flex flex-wrap items-center gap-2">
      {FORMATS.map((f) => (
        <button
          key={f.key}
          type="button"
          onClick={() => generer(f.key)}
          className={`inline-flex items-center gap-1.5 rounded-xl px-3.5 py-2 text-sm font-semibold text-white shadow-sm transition ${f.bouton}`}
        >
          <span className="material-symbols-rounded text-[18px] leading-none" aria-hidden="true">{f.icon}</span>
          {f.label}
        </button>
      ))}
    </div>
  )
}
