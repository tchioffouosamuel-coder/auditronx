import TableScroll from '../components/TableScroll'
import SelectField from '../components/SelectField'
import { useCallback, useEffect, useRef, useState } from 'react'
import ClassesTable from '../components/ClassesTable'
import LoadingState from '../components/LoadingState'
import GrilleNotes from '../components/notes/GrilleNotes'
import { messageErreur, telechargerReleve } from '../lib/notes'
import api from '../lib/api'
import fetchAllPages from '../lib/fetchAllPages'
import { notify } from '../lib/swal'

/**
 * Saisie des notes (§bulletins APC), côté administration.
 *
 * **Un module à la fois.** Une classe de 40 élèves × 12 modules ne se saisit
 * pas d'un bloc : l'écran s'ouvre sur l'avancement — ce qu'il reste à
 * remplir — et on entre dans un module pour saisir ses deux évaluations du
 * trimestre (voir GrilleNotes).
 *
 * L'administration voit tous les modules ; l'enseignant a son propre écran
 * (/enseignant/notes), limité aux modules qui lui sont attribués.
 */
export default function NotesPage({ classeImposee = null, onRetour = null }) {
  const [classes, setClasses] = useState([])
  const [chargementClasses, setChargementClasses] = useState(!classeImposee)
  const [annees, setAnnees] = useState([])
  const [recherche, setRecherche] = useState('')
  const [contexte, setContexte] = useState({ classe_id: classeImposee?.id ?? '', trimestre: 1, annee: '' })

  const [avancement, setAvancement] = useState(null)
  const [moduleCourant, setModuleCourant] = useState(null)
  const [busy, setBusy] = useState(false)
  const fichierRef = useRef(null)

  useEffect(() => {
    // Classe imposée par l'aiguilleur : pas de liste à charger.
    if (!classeImposee) {
      fetchAllPages('/classes').then(setClasses).finally(() => setChargementClasses(false))
    }
    api.get('/eleves/annees').then(({ data }) => setAnnees(data))
  }, [classeImposee])

  const params = useCallback(
    () => ({
      classe_id: contexte.classe_id,
      trimestre: contexte.trimestre,
      ...(contexte.annee ? { annee: contexte.annee } : {}),
    }),
    [contexte],
  )

  const chargerAvancement = useCallback(async () => {
    if (!contexte.classe_id) {
      setAvancement(null)
      return
    }
    const { data } = await api.get('/notes/avancement', { params: params() })
    setAvancement(data)
  }, [contexte.classe_id, params])

  useEffect(() => {
    chargerAvancement()
    setModuleCourant(null)
  }, [chargerAvancement])

  async function telechargerClasseur() {
    setBusy(true)
    try {
      const { data } = await api.get('/notes/classeur/export', { params: params(), responseType: 'blob' })
      const url = window.URL.createObjectURL(data)
      const lien = document.createElement('a')
      lien.href = url
      lien.download = `notes-T${contexte.trimestre}.xlsx`
      document.body.appendChild(lien)
      lien.click()
      lien.remove()
      window.URL.revokeObjectURL(url)
    } finally {
      setBusy(false)
    }
  }

  async function importerClasseur(fichier) {
    setBusy(true)
    try {
      const corps = new FormData()
      corps.append('file', fichier)
      corps.append('classe_id', contexte.classe_id)
      corps.append('trimestre', contexte.trimestre)
      if (contexte.annee) corps.append('annee', contexte.annee)

      const { data } = await api.post('/notes/classeur/import', corps, {
        headers: { 'Content-Type': 'multipart/form-data' },
      })

      setAvancement(data.avancement)
      setModuleCourant(null)

      const refusees = data.erreurs?.length ?? 0
      notify(
        `${data.lues} note(s) importée(s)${refusees ? `, ${refusees} ligne(s) refusée(s) : ${data.erreurs[0].erreur}` : '.'}`,
        { icon: refusees ? 'warning' : 'success' },
      )
    } catch (error) {
      notify(messageErreur(error, 'L’import a échoué.'), { icon: 'error' })
    } finally {
      setBusy(false)
    }
  }

  async function releve(options) {
    setBusy(true)
    try {
      await telechargerReleve(contexte, options)
    } finally {
      setBusy(false)
    }
  }

  // Tableau des modules non remplis (toutes classes) : enseignant, matière,
  // classe — pour relancer qui doit encore saisir. Indépendant de la classe
  // sélectionnée.
  async function telechargerNonRemplies() {
    setBusy(true)
    try {
      const { data } = await api.get('/notes/non-remplies/pdf', {
        params: { trimestre: contexte.trimestre, ...(contexte.annee ? { annee: contexte.annee } : {}) },
        responseType: 'blob',
      })
      const url = window.URL.createObjectURL(data)
      const lien = document.createElement('a')
      lien.href = url
      lien.download = `notes-non-remplies-T${contexte.trimestre}.pdf`
      document.body.appendChild(lien)
      lien.click()
      lien.remove()
      window.URL.revokeObjectURL(url)
    } finally {
      setBusy(false)
    }
  }

  const trimestres = [1, 2, 3]
  const classeCourante = classeImposee ?? classes.find((c) => String(c.id) === String(contexte.classe_id))

  return (
    <div>
      {(contexte.classe_id || classeImposee) && (
        <button
          type="button"
          onClick={() => (onRetour ? onRetour() : setContexte((c) => ({ ...c, classe_id: '' })))}
          className="btn-ghost mb-2 inline-flex items-center gap-1 text-sm"
        >
          ← Toutes les classes
        </button>
      )}
      <h1 className="page-title mb-4">
        Saisie des notes{classeCourante ? ` — ${classeCourante.nom || classeCourante.code}` : ''}
      </h1>

      <div className="mb-4 flex flex-wrap items-end gap-3">
        <label className="text-sm">
          <span className="mb-1 block text-ink-700">Trimestre</span>
          <SelectField
            value={contexte.trimestre}
            onChange={(e) => setContexte((c) => ({ ...c, trimestre: Number(e.target.value) }))}
            className="field w-32 py-2"
          >
            {trimestres.map((t) => (
              <option key={t} value={t}>
                Trimestre {t}
              </option>
            ))}
          </SelectField>
        </label>

        <label className="text-sm">
          <span className="mb-1 block text-ink-700">Année</span>
          <SelectField
            value={contexte.annee}
            onChange={(e) => setContexte((c) => ({ ...c, annee: e.target.value }))}
            className="field w-40 py-2"
          >
            <option value="">En cours</option>
            {annees.map((a) => (
              <option key={a} value={a}>
                {a}
              </option>
            ))}
          </SelectField>
        </label>

        {!moduleCourant && (
          <button type="button" disabled={busy} onClick={telechargerNonRemplies} className="btn-secondary">
            Notes non remplies (PDF)
          </button>
        )}

        {contexte.classe_id && !moduleCourant && (
          <>
            <button type="button" disabled={busy} onClick={telechargerClasseur} className="btn-secondary">
              Classeur de saisie (XLSX)
            </button>
            <button type="button" disabled={busy} onClick={() => fichierRef.current?.click()} className="btn-secondary">
              Réimporter le classeur
            </button>
            <button type="button" disabled={busy} onClick={() => releve({ vierge: true })} className="btn-secondary">
              Relevés annuels vierges de la classe
            </button>
            <button type="button" disabled={busy} onClick={() => releve({ vierge: false })} className="btn-secondary">
              Relevés annuels remplis de la classe
            </button>
            <button
              type="button"
              disabled={busy}
              onClick={() => releve({ sansModule: true })}
              className="btn-secondary"
              title="Une page vierge : matière et enseignant à remplir au stylo, avec la liste des élèves"
            >
              Relevé modèle vierge (à compléter)
            </button>
            <input
              ref={fichierRef}
              type="file"
              accept=".xlsx,.xls,.csv"
              onChange={(e) => {
                const fichier = e.target.files?.[0]
                e.target.value = ''
                if (fichier) importerClasseur(fichier)
              }}
              className="hidden"
            />
          </>
        )}
      </div>

      {!classeImposee && !contexte.classe_id && (
        <ClassesTable
          classes={classes}
          recherche={recherche}
          onRecherche={setRecherche}
          onPick={(id) => setContexte((c) => ({ ...c, classe_id: id }))}
          loading={chargementClasses}
        />
      )}

      {contexte.classe_id && !avancement && <LoadingState />}

      {avancement && !moduleCourant && (
        <>
          <div className="card mb-4 flex flex-wrap gap-6 p-4 text-sm">
            <span>
              <span className="text-ink-500">Effectif</span> <strong>{avancement.effectif}</strong>
            </span>
            <span>
              <span className="text-ink-500">Modules saisis</span>{' '}
              <strong>
                {avancement.modules_complets} / {avancement.modules.length}
              </strong>
            </span>
            {avancement.prete ? (
              <span className="text-brand-700">Saisie complète — la classe est prête pour le conseil.</span>
            ) : (
              <span className="text-amber-700">Saisie incomplète</span>
            )}
          </div>

          {avancement.modules.length === 0 ? (
            <div className="card p-6 text-sm text-ink-500">
              Aucun module programmé au trimestre {contexte.trimestre} dans la maquette de cette classe.
            </div>
          ) : (
            <TableScroll className="card p-0">
              <table className="w-full min-w-[48rem] text-sm">
                <thead className="bg-ink-50 text-left text-xs uppercase tracking-wide text-ink-500">
                  <tr>
                    <th className="px-3 py-2">Code</th>
                    <th className="px-3 py-2">Module</th>
                    <th className="px-3 py-2">Enseignant</th>
                    <th className="px-3 py-2">Crédit</th>
                    <th className="px-3 py-2">Notes trim.</th>
                    <th className="px-3 py-2" />
                  </tr>
                </thead>
                <tbody>
                  {avancement.modules.map((module) => (
                    <tr key={module.classe_module_id} className="border-t border-ink-100">
                      <td className="px-3 py-2 font-medium">{module.code}</td>
                      <td className="px-3 py-2">{module.intitule}</td>
                      <td className="px-3 py-2">
                        {module.enseignant ?? <span className="text-amber-700">non attribué</span>}
                      </td>
                      <td className="px-3 py-2">{module.credit ?? <span className="text-amber-700">à saisir</span>}</td>
                      <td className="px-3 py-2">
                        <span className={module.complet ? 'text-brand-700' : 'text-amber-700'}>
                          {module.saisies} / {module.attendus}
                        </span>
                      </td>
                      <td className="px-3 py-2 text-right whitespace-nowrap">
                        <button
                          type="button"
                          disabled={busy}
                          title="Relevé annuel vierge à imprimer"
                          onClick={() =>
                            releve({ classeModuleId: module.classe_module_id, code: module.code, vierge: true })
                          }
                          className="btn-ghost"
                        >
                          Relevé annuel vierge
                        </button>
                        <button type="button" disabled={busy} onClick={() => setModuleCourant(module)} className="btn-ghost">
                          Saisir
                        </button>
                      </td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </TableScroll>
          )}
        </>
      )}

      {moduleCourant && (
        <GrilleNotes
          contexte={contexte}
          module={moduleCourant}
          onRetour={() => setModuleCourant(null)}
          onEnregistre={chargerAvancement}
        />
      )}
    </div>
  )
}