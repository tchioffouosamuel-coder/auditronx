import { useEffect, useMemo, useState } from 'react'
import ChoixAnnee from '../components/ChoixAnnee'
import BoutonsFormats, { FORMATS } from '../components/exports/BoutonsFormats'
import FiltresClasses, { useFiltresClasses } from '../components/FiltresClasses'
import LoadingState from '../components/LoadingState'
import PyramideAges from '../components/PyramideAges'
import TuileChiffre from '../components/TuileChiffre'
import { useTaches } from '../context/TachesContext'
import { useTenant } from '../context/TenantContext'
import api from '../lib/api'
import { formatDate } from '../lib/datetime'
import { chargerEntete } from '../lib/exports/entete'
import { nomFichierSafe, telechargerBlob } from '../lib/exports/telecharger'
import { construirePyramide, formaterAge } from '../lib/pyramide'

export default function PyramideAgesPage() {
  const { lancerTache } = useTaches()
  const { code, branding } = useTenant()
  const [annee, setAnnee] = useState('')
  const [donnees, setDonnees] = useState(null)
  const [erreur, setErreur] = useState(false)

  const { ids, perimetre, reinitialiser, props } = useFiltresClasses(donnees?.classes)

  useEffect(() => {
    let actif = true
    setDonnees(null)
    setErreur(false)
    api
      .get('/eleves/pyramide-ages', { params: annee ? { annee } : {} })
      .then(({ data }) => actif && setDonnees(data))
      .catch(() => actif && setErreur(true))
    return () => {
      actif = false
    }
  }, [annee])

  const pyramide = useMemo(() => construirePyramide(donnees?.comptes ?? [], ids), [donnees, ids])
  const aVerifier = (donnees?.a_verifier ?? []).filter((e) => ids.has(e.classe_id))
  const nomsClasses = new Map((donnees?.classes ?? []).map((c) => [c.id, c.nom]))

  function exporter(format) {
    const { label, ext } = FORMATS[format]
    lancerTache({
      titre: `${label} — Pyramide des âges`,
      sousTitre: perimetre,
      executer: async (maj) => {
        maj(0.2, 'Préparation…')
        const g = await import('../lib/exports/pyramide')
        const commun = { pyramide, annee: donnees.annee, perimetre }
        let blob
        if (format === 'excel') {
          blob = g.genererPyramideExcel({ ...commun, etablissement: branding?.nom || branding?.nom_court || '' })
        } else {
          const { codeBarres, referenceDocument } = await import('../lib/exports/codebarres')
          const officiel = {
            ...commun,
            entete: await chargerEntete(),
            codeBarres: codeBarres(referenceDocument(code, 'PYRAMIDE', donnees.annee)),
          }
          blob = format === 'pdf' ? g.genererPyramidePdf(officiel) : await g.genererPyramideWord(officiel)
        }
        telechargerBlob(blob, `pyramide-ages-${nomFichierSafe(donnees.annee)}.${ext}`)
        maj(1, 'Terminé')
      },
    })
  }

  return (
    <div>
      <div className="mb-4 flex flex-wrap items-start justify-between gap-3">
        <div>
          <h1 className="page-title mb-1">Pyramide des âges</h1>
          <p className="page-subtitle">
            Élèves inscrits{donnees ? ` en ${donnees.annee}` : ''}, par âge et par sexe. L’âge est celui atteint dans l’année
            civile de la rentrée.
          </p>
        </div>
        <BoutonsFormats onExport={exporter} disabled={pyramide.total === 0} />
      </div>

      <FiltresClasses {...props}>
        <ChoixAnnee
          value={annee}
          onChange={(a) => {
            setAnnee(a)
            reinitialiser()
          }}
        />
      </FiltresClasses>

      {erreur ? (
        <p className="card p-6 text-center text-sm text-red-700">La pyramide n’a pas pu être chargée. Rechargez la page.</p>
      ) : !donnees ? (
        <LoadingState />
      ) : (
        <>
          <div className="mb-4 grid grid-cols-2 gap-3 xl:grid-cols-4">
            <TuileChiffre label="Élèves" valeur={pyramide.total} bordure="border-l-brand-700" />
            <TuileChiffre label="Garçons" valeur={pyramide.garcons} bordure="border-l-blue-600" />
            <TuileChiffre label="Filles" valeur={pyramide.filles} bordure="border-l-pink-600" />
            <TuileChiffre label="Âge moyen" valeur={formaterAge(pyramide.ageMoyen)} bordure="border-l-brand-400" />
          </div>

          {aVerifier.length > 0 && (
            <details className="card mb-4 px-4 py-3 text-sm">
              <summary className="cursor-pointer font-medium text-amber-700">
                {aVerifier.length} élève{aVerifier.length > 1 ? 's' : ''} hors de la pyramide : fiche à corriger
              </summary>
              <ul className="mt-2 divide-y divide-ink-100">
                {aVerifier.map((e) => (
                  <li key={e.eleve_id} className="flex flex-wrap justify-between gap-x-4 py-1.5">
                    <span className="font-medium text-ink-900">
                      {e.nom_complet} <span className="font-normal text-ink-500">· {nomsClasses.get(e.classe_id)}</span>
                    </span>
                    <span className="text-ink-600">
                      {e.motif}{e.date_naissance ? ` (${formatDate(e.date_naissance)})` : ''}
                    </span>
                  </li>
                ))}
              </ul>
            </details>
          )}

          <div className="card p-4 sm:p-6">
            <h2 className="mb-4 font-semibold text-ink-900">{perimetre}</h2>
            {pyramide.total === 0 ? (
              <p className="py-8 text-center text-sm text-ink-500">Aucun élève à afficher.</p>
            ) : (
              <PyramideAges pyramide={pyramide} />
            )}
          </div>
        </>
      )}
    </div>
  )
}
