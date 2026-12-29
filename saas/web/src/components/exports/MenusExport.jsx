import { useState } from 'react'
import DropdownButton from '../DropdownButton'
import DispositionModale from './DispositionModale'
import { useTaches } from '../../context/TachesContext'
import { resoudreColonnes } from '../../lib/exports/catalogues'
import { nomFichierSafe, telechargerBlob } from '../../lib/exports/telecharger'

/**
 * Trois boutons déroulants d'export — Excel (vert), PDF (rouge), Word (bleu) —
 * chacun offrant les mêmes portées (`scopes`) : liste des classes, liste des
 * élèves par classe, liste de tous les élèves.
 *
 * Choisir (format × portée) ouvre le choix des colonnes (DispositionModale),
 * puis la génération se fait côté client dans une tâche suivie (barre de
 * progression réductible, centre d'actions de la topbar).
 *
 * Un `scope` : `{ key, label, icon, contexte, titreDoc, titreFichier, collecter(maj) }`.
 */
const FORMATS = [
  { key: 'excel', label: 'Excel', icon: 'grid_on', ext: 'xlsx', bouton: 'rounded-xl bg-green-600 px-3.5 py-2 text-sm font-semibold text-white shadow-sm transition hover:bg-green-700' },
  { key: 'pdf', label: 'PDF', icon: 'picture_as_pdf', ext: 'pdf', bouton: 'rounded-xl bg-red-600 px-3.5 py-2 text-sm font-semibold text-white shadow-sm transition hover:bg-red-700' },
  { key: 'word', label: 'Word', icon: 'description', ext: 'docx', bouton: 'rounded-xl bg-blue-600 px-3.5 py-2 text-sm font-semibold text-white shadow-sm transition hover:bg-blue-700' },
]

const FORMAT_LABEL = { excel: 'Excel', pdf: 'PDF', word: 'Word' }

// Les librairies de génération (xlsx / jspdf / docx) sont lourdes : on les
// charge à la demande, au moment du premier export, pour ne pas alourdir le
// bundle initial de l'application.
async function genererSelonFormat(format, args) {
  const generateurs = await import('../../lib/exports/generateurs')
  if (format === 'excel') return generateurs.genererExcel(args)
  if (format === 'pdf') return generateurs.genererPdf(args)
  return generateurs.genererWord(args)
}

export default function MenusExport({ scopes, disabled }) {
  const { lancerTache } = useTaches()
  // Portée + format choisis, en attente du choix des colonnes.
  const [choix, setChoix] = useState(null)

  async function generer({ colonnes, feuilleParGroupe }) {
    const { format, scope } = choix
    setChoix(null)
    const colonnesResolues = resoudreColonnes(scope.contexte, colonnes)
    const ext = FORMATS.find((f) => f.key === format)?.ext ?? 'xlsx'

    await lancerTache({
      titre: `${FORMAT_LABEL[format]} — ${scope.label}`,
      sousTitre: scope.titreDoc,
      executer: async (maj) => {
        maj(0.03, 'Collecte des données…')
        const { groupes } = await scope.collecter((f, e) => maj(0.03 + (Number(f) || 0) * 0.6, e))
        maj(0.66, 'Génération du fichier…')
        const blob = await genererSelonFormat(format, {
          titre: scope.titreDoc,
          groupes,
          colonnes: colonnesResolues,
          options: { feuilleParGroupe },
        })
        maj(0.95, 'Téléchargement…')
        telechargerBlob(blob, `${nomFichierSafe(scope.titreFichier)}.${ext}`)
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
