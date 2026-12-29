import { useState } from 'react'
import DropdownButton from '../DropdownButton'
import DispositionModale from './DispositionModale'
import { useTaches } from '../../context/TachesContext'
import { useTenant } from '../../context/TenantContext'
import { resoudreColonnes } from '../../lib/exports/catalogues'
import { chargerEntete } from '../../lib/exports/entete'
import { nomFichierSafe, telechargerBlob } from '../../lib/exports/telecharger'

/**
 * Trois boutons déroulants d'export — Excel (vert), PDF (rouge), Word (bleu) —
 * offrant les mêmes portées (liste des classes, par classe, tous les élèves).
 *
 * Excel : grille de données (un classeur, ou un ZIP par classe). PDF / Word :
 * liste administrative officielle (en-tête bilingue, cartouche effectif, « Fait
 * à … », signataire, code-barres), un fichier par classe en ZIP pour la portée
 * « par classe ». Tout est généré côté navigateur, dans une tâche suivie.
 */
const FORMATS = [
  { key: 'excel', label: 'Excel', icon: 'grid_on', bouton: 'rounded-xl bg-green-600 px-3.5 py-2 text-sm font-semibold text-white shadow-sm transition hover:bg-green-700' },
  { key: 'pdf', label: 'PDF', icon: 'picture_as_pdf', bouton: 'rounded-xl bg-red-600 px-3.5 py-2 text-sm font-semibold text-white shadow-sm transition hover:bg-red-700' },
  { key: 'word', label: 'Word', icon: 'description', bouton: 'rounded-xl bg-blue-600 px-3.5 py-2 text-sm font-semibold text-white shadow-sm transition hover:bg-blue-700' },
]

const FORMAT_LABEL = { excel: 'Excel', pdf: 'PDF', word: 'Word' }
const EXT = { excel: 'xlsx', pdf: 'pdf', word: 'docx' }

function chargerGenerateurs() {
  return import('../../lib/exports/generateurs')
}

/** Horodatage compact AAAAMMJJHHMM pour la référence du code-barres. */
function horodatage() {
  const d = new Date()
  const p = (n) => String(n).padStart(2, '0')
  return `${d.getFullYear()}${p(d.getMonth() + 1)}${p(d.getDate())}${p(d.getHours())}${p(d.getMinutes())}`
}

/** Effectif d'un groupe par sexe (M/F), pour le cartouche des listes d'élèves. */
function compterSexe(lignes) {
  let garcons = 0
  let filles = 0
  for (const r of lignes) {
    const s = String(r.sexe || '').toUpperCase()
    if (s === 'M') garcons++
    else if (s === 'F') filles++
  }
  return { garcons, filles, total: lignes.length }
}

export default function MenusExport({ scopes, disabled }) {
  const { lancerTache } = useTaches()
  const { code, branding } = useTenant()
  const [choix, setChoix] = useState(null)

  /** Descripteurs de documents (titre bilingue, effectif, code-barres) par groupe. */
  async function construireDocuments(groupes, scope) {
    const { codeBarres } = await import('../../lib/exports/codebarres')
    const stamp = horodatage()
    const annee = scope.annee ? nomFichierSafe(scope.annee).toUpperCase() : ''
    const etab = String(code || 'DOC').toUpperCase()

    return groupes.map((groupe) => {
      let titreFr
      let titreEn
      let refBase
      if (scope.contexte === 'eleves') {
        if (scope.key === 'tous') {
          titreFr = 'LISTE DE TOUS LES ÉLÈVES'
          titreEn = 'ALL STUDENTS LIST'
          refBase = 'TOUS'
        } else {
          const cl = groupe.code || groupe.titre
          // « 1A_COME » se lit « 1A COME » dans le titre ; le code brut reste
          // pour la référence du code-barres et le nom de fichier.
          const libelle = String(cl).replace(/_/g, ' ')
          titreFr = `LISTE DES ÉLÈVES DE LA CLASSE DE ${libelle}`
          titreEn = `${libelle} STUDENT LIST`
          refBase = nomFichierSafe(cl).toUpperCase()
        }
      } else {
        titreFr = 'LISTE DES CLASSES'
        titreEn = 'CLASS LIST'
        refBase = 'CLASSES'
      }
      const reference = [etab, refBase, annee, stamp].filter(Boolean).join('-')
      const effectif = scope.contexte === 'eleves' ? compterSexe(groupe.lignes) : null
      return { groupe, titreFr, titreEn, reference, effectif, codeBarres: codeBarres(reference) }
    })
  }

  async function generer({ colonnes, feuilleParGroupe, packaging, orientation }) {
    const { format, scope } = choix
    setChoix(null)
    const colRes = resoudreColonnes(scope.contexte, colonnes)
    const base = nomFichierSafe(scope.titreFichier)

    await lancerTache({
      titre: `${FORMAT_LABEL[format]} — ${scope.label}`,
      sousTitre: scope.titreDoc,
      executer: async (maj) => {
        maj(0.03, 'Collecte des données…')
        const { groupes } = await scope.collecter((f, e) => maj(0.03 + (Number(f) || 0) * 0.5, e))
        const g = await chargerGenerateurs()

        if (format === 'excel') {
          const etablissement = branding?.nom_court || branding?.nom || ''
          if (packaging === 'zip') {
            maj(0.6, 'Génération des fichiers…')
            const entries = []
            for (let i = 0; i < groupes.length; i++) {
              const grp = groupes[i]
              maj(0.6 + (i / Math.max(1, groupes.length)) * 0.3, `Fichier ${grp.titre} (${i + 1}/${groupes.length})`)
              const blob = g.genererExcel({ etablissement, titre: scope.titreDoc, groupes: [grp], colonnes: colRes, options: { feuilleParGroupe: true } })
              entries.push({ nom: `${nomFichierSafe(grp.titre) || 'classe'}.xlsx`, blob })
            }
            maj(0.92, 'Compression…')
            telechargerBlob(await g.zipper(entries, (f) => maj(0.92 + f * 0.05)), `${base}.zip`)
          } else {
            maj(0.66, 'Génération du fichier…')
            const blob = g.genererExcel({ etablissement, titre: scope.titreDoc, sousTitre: scope.titreDoc, groupes, colonnes: colRes, options: { feuilleParGroupe } })
            telechargerBlob(blob, `${base}.xlsx`)
          }
          maj(1, 'Terminé')
          return
        }

        // PDF / Word : documents officiels bilingues.
        maj(0.55, 'Préparation de l’en-tête…')
        const entete = await chargerEntete()
        const documents = await construireDocuments(groupes, scope)
        const faire = (docs) =>
          format === 'pdf'
            ? g.genererPdf({ entete, colonnes: colRes, documents: docs, orientation })
            : g.genererWord({ entete, colonnes: colRes, documents: docs, orientation })

        if (packaging === 'zip') {
          maj(0.66, 'Génération des fichiers…')
          const entries = []
          for (let i = 0; i < documents.length; i++) {
            const d = documents[i]
            maj(0.66 + (i / Math.max(1, documents.length)) * 0.26, `Fichier ${d.groupe.titre} (${i + 1}/${documents.length})`)
            entries.push({ nom: `${nomFichierSafe(d.groupe.titre) || 'classe'}.${EXT[format]}`, blob: await faire([d]) })
          }
          maj(0.93, 'Compression…')
          telechargerBlob(await g.zipper(entries, (f) => maj(0.93 + f * 0.05)), `${base}.zip`)
        } else {
          maj(0.7, 'Génération du document…')
          telechargerBlob(await faire(documents), `${base}.${EXT[format]}`)
        }
        maj(1, 'Terminé')
      },
    })
  }

  return (
    <>
      {FORMATS.map((format) => (
        <DropdownButton
          key={format.key}
          icon={format.icon}
          label={format.label}
          buttonClassName={format.bouton}
          disabled={disabled}
          items={scopes.map((scope) => ({
            key: scope.key,
            label: scope.label,
            icon: scope.icon,
            description: scope.description,
            onClick: () => setChoix({ format: format.key, scope }),
          }))}
        />
      ))}

      {choix && (
        <DispositionModale
          contexte={choix.scope.contexte}
          format={choix.format}
          scope={choix.scope}
          onGenerer={generer}
          onClose={() => setChoix(null)}
        />
      )}
    </>
  )
}
