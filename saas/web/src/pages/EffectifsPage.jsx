import { Fragment, useEffect, useMemo, useState } from 'react'
import LoadingState from '../components/LoadingState'
import SelectField from '../components/SelectField'
import TableScroll from '../components/TableScroll'
import { useTaches } from '../context/TachesContext'
import { useTenant } from '../context/TenantContext'
import api from '../lib/api'
import { TIME_ZONE } from '../lib/datetime'
import { AXES, BLOCS, CLES, construireTableau } from '../lib/effectifs'
import { chargerEntete } from '../lib/exports/entete'
import { nomFichierSafe, telechargerBlob } from '../lib/exports/telecharger'

const COULEURS_BLOC = ['bg-red-50 text-red-800', 'bg-brand-50 text-brand-800', 'bg-ink-100 text-ink-800']

const FORMATS = {
  excel: { label: 'Excel', ext: 'xlsx', icon: 'grid_on', bouton: 'inline-flex items-center gap-1.5 rounded-xl bg-green-600 px-3.5 py-2 text-sm font-semibold text-white shadow-sm transition hover:bg-green-700 disabled:opacity-50' },
  pdf: { label: 'PDF', ext: 'pdf', icon: 'picture_as_pdf', bouton: 'inline-flex items-center gap-1.5 rounded-xl bg-red-600 px-3.5 py-2 text-sm font-semibold text-white shadow-sm transition hover:bg-red-700 disabled:opacity-50' },
  word: { label: 'Word', ext: 'docx', icon: 'description', bouton: 'inline-flex items-center gap-1.5 rounded-xl bg-blue-600 px-3.5 py-2 text-sm font-semibold text-white shadow-sm transition hover:bg-blue-700 disabled:opacity-50' },
}

function Tuile({ label, valeur, bordure }) {
  return (
    <div className={`card flex items-center justify-between gap-3 border-l-4 px-4 py-3 ${bordure}`}>
      <span className="text-xs font-semibold tracking-wide text-ink-500 uppercase">{label}</span>
      <span className="text-2xl font-bold tabular-nums text-ink-900">{valeur}</span>
    </div>
  )
}

function Chiffres({ valeurs }) {
  return CLES.map((cle, i) => (
    <td key={cle} className={`px-3 py-2 text-center tabular-nums ${i % 3 === 2 ? 'font-bold text-ink-900' : ''}`}>
      {valeurs[cle]}
    </td>
  ))
}

/**
 * Tableau des effectifs de l'année : redoublants, nouveaux et total, par sexe.
 * Table écrite à la main et non `DataTable` : en-tête à deux étages,
 * sous-totaux et total général n'y ont pas d'équivalent.
 */
export default function EffectifsPage() {
  const { lancerTache } = useTaches()
  const { code, branding } = useTenant()
  const [annees, setAnnees] = useState([])
  const [annee, setAnnee] = useState('')
  const [systeme, setSysteme] = useState('')
  const [affichage, setAffichage] = useState('classe')
  const [sousTotal, setSousTotal] = useState('')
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
      .get('/classes/effectifs', { params: annee ? { annee } : {} })
      .then(({ data }) => actif && setDonnees(data))
      .catch(() => actif && setErreur(true))
    return () => {
      actif = false
    }
  }, [annee])

  const systemes = useMemo(
    () => [...new Set((donnees?.classes ?? []).map((c) => c.systeme).filter(Boolean))].sort((a, b) => a.localeCompare(b, 'fr')),
    [donnees],
  )
  const tableau = useMemo(() => {
    const classes = (donnees?.classes ?? []).filter((c) => !systeme || c.systeme === systeme)
    return construireTableau(classes, affichage, sousTotal)
  }, [donnees, systeme, affichage, sousTotal])

  const { total } = tableau
  const sansSexe = total.t - total.g - total.f
  const perimetre = systeme || 'Tout l’établissement'
  const vide = !donnees || tableau.nbLignes === 0

  function exporter(format) {
    const { label, ext } = FORMATS[format]
    lancerTache({
      titre: `${label} — Tableau des effectifs`,
      sousTitre: `${AXES[affichage].titre} · ${perimetre}`,
      executer: async (maj) => {
        maj(0.2, 'Préparation…')
        const g = await import('../lib/exports/scolarite')
        const commun = { tableau, affichage, annee: donnees.annee, perimetre }
        let blob
        if (format === 'excel') {
          blob = g.genererEffectifsExcel({ ...commun, etablissement: branding?.nom || branding?.nom_court || '' })
        } else {
          const { codeBarres } = await import('../lib/exports/codebarres')
          const horodatage = new Date().toLocaleString('sv-SE', { timeZone: TIME_ZONE }).replace(/\D/g, '').slice(0, 12)
          const reference = [code || 'DOC', 'EFFECTIFS', nomFichierSafe(donnees.annee), horodatage].join('-').toUpperCase()
          const officiel = { ...commun, entete: await chargerEntete(), codeBarres: codeBarres(reference) }
          blob = format === 'pdf' ? g.genererEffectifsPdf(officiel) : await g.genererEffectifsWord(officiel)
        }
        telechargerBlob(blob, `effectifs-${nomFichierSafe(donnees.annee)}.${ext}`)
        maj(1, 'Terminé')
      },
    })
  }

  return (
    <div>
      <div className="mb-4 flex flex-wrap items-start justify-between gap-3">
        <div>
          <h1 className="page-title mb-1">Tableau des effectifs</h1>
          <p className="page-subtitle">
            Élèves inscrits{donnees ? ` en ${donnees.annee}` : ''} : redoublants, nouveaux et total, par sexe.
          </p>
        </div>
        <div className="flex gap-2">
          {Object.entries(FORMATS).map(([cle, f]) => (
            <button key={cle} type="button" onClick={() => exporter(cle)} disabled={vide} className={f.bouton}>
              <span className="material-symbols-rounded text-[18px]" aria-hidden="true">{f.icon}</span>
              {f.label}
            </button>
          ))}
        </div>
      </div>

      <div className="mb-4 flex flex-wrap items-end gap-3">
        <label className="text-sm">
          <span className="mb-1 block text-ink-700">Année scolaire</span>
          <SelectField value={annee} onChange={(e) => setAnnee(e.target.value)} className="w-40 max-w-full">
            <option value="">En cours</option>
            {annees.map((a) => (
              <option key={a} value={a}>{a}</option>
            ))}
          </SelectField>
        </label>
        <label className="text-sm">
          <span className="mb-1 block text-ink-700">Système éducatif</span>
          <SelectField value={systeme} onChange={(e) => setSysteme(e.target.value)} className="w-80 max-w-full">
            <option value="">Tous les systèmes</option>
            {systemes.map((s) => (
              <option key={s} value={s}>{s}</option>
            ))}
          </SelectField>
        </label>
        <label className="text-sm">
          <span className="mb-1 block text-ink-700">Affichage par</span>
          <SelectField
            value={affichage}
            onChange={(e) => {
              setAffichage(e.target.value)
              if (e.target.value === sousTotal) setSousTotal('')
            }}
            className="w-48 max-w-full"
          >
            {Object.entries(AXES).map(([cle, axe]) => (
              <option key={cle} value={cle}>{axe.label}</option>
            ))}
          </SelectField>
        </label>
        <label className="text-sm">
          <span className="mb-1 block text-ink-700">Sous-totaux</span>
          <SelectField value={sousTotal} onChange={(e) => setSousTotal(e.target.value)} className="w-52 max-w-full">
            <option value="">Non</option>
            {Object.entries(AXES)
              .filter(([cle]) => cle !== 'classe' && cle !== affichage)
              .map(([cle, axe]) => (
                <option key={cle} value={cle}>{`Par ${axe.colonne.toLowerCase()}`}</option>
              ))}
          </SelectField>
        </label>
      </div>

      {erreur ? (
        <p className="card p-6 text-center text-sm text-red-700">Les effectifs n’ont pas pu être chargés. Rechargez la page.</p>
      ) : !donnees ? (
        <LoadingState />
      ) : (
        <>
          <div className="mb-4 grid grid-cols-2 gap-3 md:grid-cols-3 xl:grid-cols-5">
            <Tuile label="Effectif total" valeur={total.t} bordure="border-l-brand-700" />
            <Tuile label="Garçons" valeur={total.g} bordure="border-l-blue-600" />
            <Tuile label="Filles" valeur={total.f} bordure="border-l-pink-600" />
            <Tuile label="Nouveaux" valeur={total.nt} bordure="border-l-brand-400" />
            <Tuile label="Redoublants" valeur={total.rt} bordure="border-l-red-600" />
          </div>

          {sansSexe > 0 && (
            <p className="mb-4 text-sm text-amber-700">
              {sansSexe} élève{sansSexe > 1 ? 's' : ''} sans sexe renseigné : compté{sansSexe > 1 ? 's' : ''} dans les
              totaux, mais ni en garçons ni en filles.
            </p>
          )}

          <div className="card overflow-hidden">
            <div className="flex items-center justify-between gap-3 border-b border-ink-100 px-4 py-3">
              <h2 className="font-semibold text-ink-900">{AXES[affichage].titre}</h2>
              <span className="text-xs font-medium text-ink-400">
                {tableau.nbLignes} ligne{tableau.nbLignes > 1 ? 's' : ''}
              </span>
            </div>
            <TableScroll>
              <table className="min-w-full text-sm text-ink-700">
                <thead className="text-xs font-bold tracking-wide uppercase">
                  <tr>
                    <th scope="col" rowSpan={2} className="px-4 py-2 text-left text-ink-500">{AXES[affichage].colonne}</th>
                    {BLOCS.map((b, i) => (
                      <th key={b.titre} scope="colgroup" colSpan={3} className={`px-3 py-2 text-center ${COULEURS_BLOC[i]}`}>
                        {b.titre}
                      </th>
                    ))}
                  </tr>
                  <tr className="border-b border-ink-100 text-ink-500">
                    {BLOCS.flatMap((b) =>
                      [['G', 'Garçons'], ['F', 'Filles'], ['T', 'Total']].map(([court, long]) => (
                        <th key={b.titre + court} scope="col" title={long} className="px-3 py-1.5 text-center">{court}</th>
                      )),
                    )}
                  </tr>
                </thead>
                <tbody className="divide-y divide-ink-100">
                  {tableau.nbLignes === 0 && (
                    <tr>
                      <td colSpan={10} className="px-4 py-10 text-center text-ink-500">Aucune classe à afficher.</td>
                    </tr>
                  )}
                  {tableau.groupes.map((g) => (
                    <Fragment key={g.cle}>
                      {g.titre && (
                        <tr>
                          <th scope="rowgroup" colSpan={10} className="px-4 pt-4 pb-2 text-center font-semibold text-brand-800">
                            {g.titre}
                          </th>
                        </tr>
                      )}
                      {g.lignes.map((l) => (
                        <tr key={l.cle} className="hover:bg-ink-50">
                          <td className="px-4 py-2">
                            <span className="block font-semibold text-ink-900">{l.libelle}</span>
                            {l.detail && <span className="block text-xs text-ink-500">{l.detail}</span>}
                          </td>
                          <Chiffres valeurs={l} />
                        </tr>
                      ))}
                      {g.total && (
                        <tr className="bg-brand-50 font-semibold">
                          <td className="px-4 py-2 text-brand-900">Sous-total {g.titre}</td>
                          <Chiffres valeurs={g.total} />
                        </tr>
                      )}
                    </Fragment>
                  ))}
                </tbody>
                {tableau.nbLignes > 0 && (
                  <tfoot>
                    <tr className="border-t-2 border-brand-700 bg-brand-100 font-bold">
                      <td className="px-4 py-2.5 text-brand-950">Total</td>
                      <Chiffres valeurs={total} />
                    </tr>
                  </tfoot>
                )}
              </table>
            </TableScroll>
          </div>
        </>
      )}
    </div>
  )
}
