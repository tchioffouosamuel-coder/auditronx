import TableScroll from '../components/TableScroll'
import SelectField from '../components/SelectField'
import { useCallback, useEffect, useState } from 'react'
import ClassesTable from '../components/ClassesTable'
import LoadingState from '../components/LoadingState'
import MenusExportAbsences from '../components/exports/MenusExportAbsences'
import { messageErreur } from '../lib/notes'
import api from '../lib/api'
import fetchAllPages from '../lib/fetchAllPages'
import { notify } from '../lib/swal'

/**
 * Saisie des absences des élèves (bloc CONDUITE du bulletin), page dédiée —
 * à la manière des notes et dans la même navigation que smapp : on ouvre la
 * liste des classes, on entre dans une classe, on saisit par trimestre.
 *
 * Les heures non justifiées / justifiées et la sanction se figent au bulletin
 * au calcul. Laissée vide, la sanction est déduite du barème des sanctions
 * (Configuration) selon les heures non justifiées.
 */
export default function AbsencesPage() {
  const [classes, setClasses] = useState([])
  const [chargementClasses, setChargementClasses] = useState(true)
  const [annees, setAnnees] = useState([])
  const [classeId, setClasseId] = useState('')
  const [trimestre, setTrimestre] = useState(1)
  const [annee, setAnnee] = useState('')
  const [q, setQ] = useState('')

  useEffect(() => {
    fetchAllPages('/classes').then(setClasses).finally(() => setChargementClasses(false))
    api.get('/eleves/annees').then(({ data }) => setAnnees(data))
  }, [])

  if (!classeId) {
    return (
      <div>
        <h1 className="page-title mb-1">Absences des élèves</h1>
        <p className="page-subtitle mb-4">
          Les heures d’absences (et la sanction) de chaque élève, par trimestre. Elles s’impriment dans le bloc CONDUITE du
          bulletin.
        </p>

        <div className="mb-4 flex flex-wrap items-end gap-3 rounded-xl border border-ink-100 bg-white p-3">
          <label className="text-sm">
            <span className="mb-1 block text-ink-700">Trimestre</span>
            <SelectField value={trimestre} onChange={(e) => setTrimestre(Number(e.target.value))} className="field w-32 py-2">
              {[1, 2, 3].map((t) => (
                <option key={t} value={t}>
                  Trimestre {t}
                </option>
              ))}
            </SelectField>
          </label>
          <label className="text-sm">
            <span className="mb-1 block text-ink-700">Année</span>
            <SelectField value={annee} onChange={(e) => setAnnee(e.target.value)} className="field w-40 py-2">
              <option value="">En cours</option>
              {annees.map((a) => (
                <option key={a} value={a}>
                  {a}
                </option>
              ))}
            </SelectField>
          </label>
          <div className="ml-auto flex items-end gap-2">
            <span className="mb-2 hidden text-sm text-ink-500 sm:block">Télécharger les absences :</span>
            <MenusExportAbsences classes={classes} trimestre={trimestre} annee={annee} />
          </div>
        </div>

        <ClassesTable
          classes={classes}
          recherche={q}
          onRecherche={setQ}
          onPick={setClasseId}
          loading={chargementClasses}
          actionsLabel="Absences"
          renderActions={(c) => <MenusExportAbsences classes={[c]} trimestre={trimestre} annee={annee} compact />}
        />
      </div>
    )
  }

  return (
    <SaisieClasse
      classeId={classeId}
      trimestre={trimestre}
      annee={annee}
      annees={annees}
      trimestres={[1, 2, 3]}
      onTrimestre={setTrimestre}
      onAnnee={setAnnee}
      onRetour={() => setClasseId('')}
    />
  )
}

function SaisieClasse({ classeId, trimestre, annee, annees, trimestres, onTrimestre, onAnnee, onRetour }) {
  const [etat, setEtat] = useState(null)
  const [lignes, setLignes] = useState([])

  const params = useCallback(
    () => ({ classe_id: classeId, trimestre, ...(annee ? { annee } : {}) }),
    [classeId, trimestre, annee],
  )

  const charger = useCallback(async () => {
    setEtat(null)
    const { data } = await api.get('/absences-eleves', { params: params() })
    setEtat(data)
    setLignes(data.eleves)
  }, [params])

  useEffect(() => {
    charger()
  }, [charger])

  function modifier(inscriptionId, champ, valeur) {
    setLignes((actuelles) =>
      actuelles.map((l) => (l.inscription_id === inscriptionId ? { ...l, [champ]: valeur } : l)),
    )
  }

  async function enregistrer(ligne) {
    try {
      const { data } = await api.put('/absences-eleves', {
        ...params(),
        absences: [
          {
            inscription_id: ligne.inscription_id,
            heures_non_justifiees: ligne.heures_non_justifiees === '' ? null : ligne.heures_non_justifiees,
            heures_justifiees: ligne.heures_justifiees === '' ? null : ligne.heures_justifiees,
            sanctions: ligne.sanctions ?? null,
          },
        ],
      })
      setLignes(data.eleves)
    } catch (error) {
      notify(messageErreur(error, 'L’enregistrement a échoué.'), { icon: 'error' })
    }
  }

  const nombre = (v) => (v === '' || v === null || v === undefined ? null : Math.max(0, Math.trunc(Number(v))))

  return (
    <div>
      <button type="button" onClick={onRetour} className="btn-ghost mb-3">
        ← Toutes les classes
      </button>

      <div className="mb-4 flex flex-wrap items-end gap-3">
        <h1 className="page-title mr-2">
          {etat ? (etat.classe.nom || etat.classe.code) : 'Absences'}
        </h1>
        <label className="text-sm">
          <span className="mb-1 block text-ink-700">Trimestre</span>
          <SelectField
            value={trimestre}
            onChange={(e) => onTrimestre(Number(e.target.value))}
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
          <SelectField value={annee} onChange={(e) => onAnnee(e.target.value)} className="field w-40 py-2">
            <option value="">En cours</option>
            {annees.map((a) => (
              <option key={a} value={a}>
                {a}
              </option>
            ))}
          </SelectField>
        </label>
      </div>

      {!etat ? (
        <LoadingState />
      ) : lignes.length === 0 ? (
        <div className="card p-6 text-sm text-ink-500">Aucun élève inscrit dans cette classe.</div>
      ) : (
        <>
          <p className="mb-2 text-xs text-ink-500">
            La colonne <strong>Cumul appels</strong> est le total (lecture seule) des absences pointées en séance : c’est
            ce que le bulletin retient tant qu’aucune heure n’est saisie à la main sur la ligne. Une heure saisie ici
            remplace le cumul pour ce trimestre. Laissez la sanction vide pour qu’elle soit déduite du barème
            (Configuration). La saisie s’enregistre quand vous quittez la case.
          </p>
          <TableScroll className="card p-0">
            <table className="w-full min-w-[48rem] text-sm">
              <thead className="bg-ink-50 text-left text-xs uppercase tracking-wide text-ink-500">
                <tr>
                  <th className="px-3 py-2">Élève</th>
                  <th className="px-3 py-2" title="Total des absences pointées en séance (lecture seule)">Cumul appels</th>
                  <th className="w-28 px-3 py-2" title="Heures d’absences non justifiées">Abs. NJ (h)</th>
                  <th className="w-28 px-3 py-2" title="Heures d’absences justifiées">Abs. J (h)</th>
                  <th className="px-3 py-2">Sanction (facultatif)</th>
                </tr>
              </thead>
              <tbody>
                {lignes.map((l) => {
                  const cumulNj = l.cumul_non_justifiees ?? 0
                  const cumulJ = l.cumul_justifiees ?? 0
                  return (
                  <tr key={l.inscription_id} className="border-t border-ink-100">
                    <td className="px-3 py-2">
                      <div className="font-medium text-ink-900">{l.nom_complet}</div>
                      <div className="text-xs text-ink-500">{l.matricule_national}</div>
                    </td>
                    <td className="px-3 py-2 whitespace-nowrap">
                      {cumulNj === 0 && cumulJ === 0 ? (
                        <span className="text-ink-400">—</span>
                      ) : (
                        <span className="text-xs">
                          <span className="font-semibold text-red-700">{cumulNj} NJ</span>
                          <span className="text-ink-300"> / </span>
                          <span className="font-semibold text-brand-700">{cumulJ} J</span>
                        </span>
                      )}
                    </td>
                    <td className="px-3 py-2">
                      <input
                        type="number"
                        min="0"
                        max="999"
                        value={l.heures_non_justifiees ?? ''}
                        placeholder={`cumul ${cumulNj}`}
                        onChange={(e) => modifier(l.inscription_id, 'heures_non_justifiees', nombre(e.target.value))}
                        onBlur={() => enregistrer(l)}
                        className="field w-20 py-1"
                      />
                    </td>
                    <td className="px-3 py-2">
                      <input
                        type="number"
                        min="0"
                        max="999"
                        value={l.heures_justifiees ?? ''}
                        placeholder={`cumul ${cumulJ}`}
                        onChange={(e) => modifier(l.inscription_id, 'heures_justifiees', nombre(e.target.value))}
                        onBlur={() => enregistrer(l)}
                        className="field w-20 py-1"
                      />
                    </td>
                    <td className="px-3 py-2">
                      <input
                        type="text"
                        value={l.sanctions ?? ''}
                        placeholder="Auto. selon le barème"
                        onChange={(e) => modifier(l.inscription_id, 'sanctions', e.target.value)}
                        onBlur={() => enregistrer(l)}
                        className="field w-56 py-1"
                      />
                    </td>
                  </tr>
                  )
                })}
              </tbody>
            </table>
          </TableScroll>
        </>
      )}
    </div>
  )
}