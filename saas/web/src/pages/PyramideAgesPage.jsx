import { useEffect, useMemo, useState } from 'react'
import BoutonsFormats, { FORMATS } from '../components/exports/BoutonsFormats'
import LoadingState from '../components/LoadingState'
import PyramideAges from '../components/PyramideAges'
import SelectField from '../components/SelectField'
import TuileChiffre from '../components/TuileChiffre'
import { useTaches } from '../context/TachesContext'
import { useTenant } from '../context/TenantContext'
import api from '../lib/api'
import { formatDate } from '../lib/datetime'
import { chargerEntete } from '../lib/exports/entete'
import { nomFichierSafe, telechargerBlob } from '../lib/exports/telecharger'
import { comparerNiveaux } from '../lib/niveaux'
import { construirePyramide, formaterAge } from '../lib/pyramide'

/** Filtres en cascade : chacun ne propose que ce que les précédents laissent. */
const FILTRES = [
  { cle: 'systeme', label: 'Système éducatif', tous: 'Tous les systèmes', largeur: 'w-80' },
  { cle: 'niveau', label: 'Niveau', tous: 'Tous les niveaux', largeur: 'w-52' },
  { cle: 'specialite', label: 'Spécialité', tous: 'Toutes les spécialités', largeur: 'w-72' },
  { cle: 'classe', label: 'Classe', tous: 'Toutes les classes', largeur: 'w-56' },
]
const FILTRES_VIDES = { systeme: '', niveau: '', specialite: '', classe: '' }

const valeurDe = (classe, cle) => (cle === 'classe' ? String(classe.id) : (classe[cle] ?? ''))

export default function PyramideAgesPage() {
  const { lancerTache } = useTaches()
  const { code, branding } = useTenant()
  const [annees, setAnnees] = useState([])
  const [annee, setAnnee] = useState('')
  const [filtres, setFiltres] = useState(FILTRES_VIDES)
  const [donnees, setDonnees] = useState(null)
  const [erreur, setErreur] = useState(false)

  useEffect(() => {
    api.get('/eleves/annees').then(({ data }) => setAnnees(data)).catch(() => {})
  }, [])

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

  const { classes, options } = useMemo(() => {
    let restantes = donnees?.classes ?? []
    const parNiveau = comparerNiveaux(new Map(restantes.map((c) => [c.niveau, c.cycle])))
    const options = {}
    for (const { cle } of FILTRES) {
      options[cle] =
        cle === 'classe'
          ? restantes.map((c) => ({ valeur: String(c.id), libelle: c.nom }))
          : [...new Set(restantes.map((c) => c[cle]).filter(Boolean))]
              .sort(cle === 'niveau' ? parNiveau : (a, b) => a.localeCompare(b, 'fr'))
              .map((v) => ({ valeur: v, libelle: v }))
      if (filtres[cle]) restantes = restantes.filter((c) => valeurDe(c, cle) === filtres[cle])
    }
    return { classes: restantes, options }
  }, [donnees, filtres])

  const ids = useMemo(() => new Set(classes.map((c) => c.id)), [classes])
  const pyramide = useMemo(() => construirePyramide(donnees?.comptes ?? [], ids), [donnees, ids])
  const aVerifier = (donnees?.a_verifier ?? []).filter((e) => ids.has(e.classe_id))
  const nomsClasses = new Map((donnees?.classes ?? []).map((c) => [c.id, c.nom]))

  const perimetre =
    FILTRES.map(({ cle }) => options[cle].find((o) => o.valeur === filtres[cle])?.libelle)
      .filter(Boolean)
      .join(' · ') || 'Tout l’établissement'

  /** Changer un filtre efface ceux qui en dépendent. */
  function filtrer(cle, valeur) {
    const rang = FILTRES.findIndex((f) => f.cle === cle)
    setFiltres((f) => ({
      ...f,
      ...Object.fromEntries(FILTRES.slice(rang + 1).map((suivant) => [suivant.cle, ''])),
      [cle]: valeur,
    }))
  }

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

      <div className="mb-4 flex flex-wrap items-end gap-3">
        <label className="text-sm">
          <span className="mb-1 block text-ink-700">Année scolaire</span>
          <SelectField
            value={annee}
            onChange={(e) => {
              setAnnee(e.target.value)
              setFiltres(FILTRES_VIDES)
            }}
            className="w-40 max-w-full"
          >
            <option value="">En cours</option>
            {annees.map((a) => (
              <option key={a} value={a}>{a}</option>
            ))}
          </SelectField>
        </label>
        {FILTRES.map(({ cle, label, tous, largeur }) => (
          <label key={cle} className="text-sm">
            <span className="mb-1 block text-ink-700">{label}</span>
            <SelectField value={filtres[cle]} onChange={(e) => filtrer(cle, e.target.value)} className={`${largeur} max-w-full`}>
              <option value="">{tous}</option>
              {options[cle].map((o) => (
                <option key={o.valeur} value={o.valeur}>{o.libelle}</option>
              ))}
            </SelectField>
          </label>
        ))}
      </div>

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
