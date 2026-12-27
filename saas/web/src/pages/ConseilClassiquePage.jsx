import TableScroll from '../components/TableScroll'
import SelectField from '../components/SelectField'
import { useCallback, useEffect, useState } from 'react'
import ClassesTable from '../components/ClassesTable'
import LoadingState from '../components/LoadingState'
import Modal from '../components/Modal'
import api from '../lib/api'
import { downloadFile } from '../lib/download'
import fetchAllPages from '../lib/fetchAllPages'
import swal, { confirmAction, notify } from '../lib/swal'

function messageErreur(error, defaut) {
  const erreurs = error.response?.data?.errors
  return erreurs ? Object.values(erreurs).flat().join(' ') : (error.response?.data?.message ?? defaut)
}

const libellePeriode = (periode) => (periode === 'annuel' ? 'Bilan annuel' : `Trimestre ${periode}`)

const STATUTS = {
  aucun: { libelle: 'Bulletins non calculés', classe: 'bg-ink-100 text-ink-600' },
  brouillon: { libelle: 'Brouillon', classe: 'bg-amber-100 text-amber-800' },
  valide: { libelle: 'Validé', classe: 'bg-brand-100 text-brand-800' },
}

const nombre = (valeur) => (valeur === null || valeur === undefined ? '—' : String(valeur).replace('.', ','))

/**
 * Conseil de classe de l'ancien système (classique), sur 20.
 *
 * Pendant de ConseilPage (APC) : la classe triée par rang, les décisions
 * proposées modifiables, l'observation et la conduite par élève, et la
 * validation qui fige les bulletins et verrouille les notes.
 */
export default function ConseilClassiquePage({ classeImposee = null, onRetour = null }) {
  const [classes, setClasses] = useState([])
  const [chargementClasses, setChargementClasses] = useState(!classeImposee)
  const [recherche, setRecherche] = useState('')
  const [contexte, setContexte] = useState({ classe_id: classeImposee ? String(classeImposee.id) : '', periode: '1', annee: '' })
  const [etat, setEtat] = useState(null)
  const [busy, setBusy] = useState(false)
  const [detail, setDetail] = useState(null)
  const [trimestreConfig, setTrimestreConfig] = useState('1')

  useEffect(() => {
    // Classe imposée par l'aiguilleur : pas de liste à charger.
    if (!classeImposee) {
      fetchAllPages('/classes')
        .then((liste) => setClasses(liste.filter((c) => c.systeme_notation === 'classique')))
        .finally(() => setChargementClasses(false))
    }
    api.get('/parametres/trimestres').then(({ data }) => {
      const ouverts = data.ouverts?.length ? data.ouverts : [1]
      const t = String(Math.max(...ouverts))
      setTrimestreConfig(t)
      setContexte((c) => ({ ...c, periode: t, annee: data.annee ?? '' }))
    })
  }, [classeImposee])

  const params = useCallback(
    () => ({
      classe_id: contexte.classe_id,
      periode: contexte.periode,
      ...(contexte.annee ? { annee: contexte.annee } : {}),
    }),
    [contexte],
  )

  const charger = useCallback(async () => {
    setEtat(null)
    if (!contexte.classe_id) return
    const { data } = await api.get('/conseil-classique', { params: params() })
    setEtat(data)
  }, [contexte.classe_id, params])

  useEffect(() => {
    charger()
  }, [charger])

  async function action(chemin, corps = {}, succes) {
    setBusy(true)
    try {
      const { data } = await api.post(`/conseil-classique/${chemin}`, { ...params(), ...corps })
      setEtat(data)
      if (succes) notify(succes, { icon: 'success' })
    } catch (error) {
      notify(messageErreur(error, 'L’opération a échoué.'), { icon: 'error' })
    } finally {
      setBusy(false)
    }
  }

  async function valider() {
    const ok = await confirmAction(
      'Les bulletins de toute la classe seront figés et les notes qui ont servi verrouillées. ' +
        'Pour les modifier ensuite, il faudra rouvrir le conseil, avec un motif.',
      { title: 'Valider le conseil', confirmText: 'Valider' },
    )
    if (ok) action('valider', {}, 'Conseil validé : bulletins figés, notes verrouillées.')
  }

  async function rouvrir() {
    const { value: motif, isConfirmed } = await swal.fire({
      title: 'Rouvrir le conseil',
      text: 'La version signée est conservée ; le prochain calcul produira une nouvelle version. Motif :',
      input: 'text',
      inputValidator: (v) => (!v || v.trim().length < 3 ? 'Le motif est obligatoire.' : undefined),
      showCancelButton: true,
      confirmButtonText: 'Rouvrir',
      cancelButtonText: 'Annuler',
      reverseButtons: true,
    })
    if (isConfirmed) action('rouvrir', { motif }, 'Conseil rouvert : les notes sont déverrouillées.')
  }

  function majBulletin(data) {
    setEtat((e) => ({
      ...e,
      eleves: e.eleves.map((el) => (el.bulletin?.id === data.id ? { ...el, bulletin: data } : el)),
    }))
  }

  async function modifier(bulletin, valeurs) {
    try {
      const { data } = await api.put(`/bulletins-classiques/${bulletin.id}`, valeurs)
      majBulletin(data)
      return data
    } catch (error) {
      notify(messageErreur(error, 'Modification refusée.'), { icon: 'error' })
    }
  }

  const suffixe = () => `${contexte.periode === 'annuel' ? 'annuel' : `T${contexte.periode}`}`
  const requete = () => new URLSearchParams({ classe_id: contexte.classe_id, periode: contexte.periode, ...(contexte.annee ? { annee: contexte.annee } : {}) })

  async function telecharger(url, nom) {
    setBusy(true)
    try {
      await downloadFile(url, nom)
    } catch (error) {
      let message = 'Le téléchargement a échoué.'
      try {
        message = JSON.parse(await error.response?.data?.text())?.message ?? message
      } catch {
        // corps illisible
      }
      notify(message, { icon: 'error' })
    } finally {
      setBusy(false)
    }
  }

  async function ouvrirDetail(bulletin) {
    const { data } = await api.get(`/bulletins-classiques/${bulletin.id}`)
    setDetail(data)
  }

  const modifiable = etat?.statut === 'brouillon'
  const statut = STATUTS[etat?.statut] ?? STATUTS.aucun
  const classeSelectionnee = classeImposee ?? classes.find((c) => String(c.id) === String(contexte.classe_id))

  const boutonsActions = etat && (
    <div className="flex flex-wrap gap-2">
      {etat.statut !== 'valide' && (
        <button type="button" disabled={busy} onClick={() => action('generer')} className="btn-secondary">
          {etat.statut === 'aucun' ? 'Calculer les bulletins' : 'Recalculer'}
        </button>
      )}
      {modifiable && (
        <button type="button" disabled={busy || etat.obstacles.length > 0} onClick={valider} className="btn-primary">
          Valider le conseil
        </button>
      )}
      {etat.statut === 'valide' && (
        <button type="button" disabled={busy} onClick={rouvrir} className="btn-secondary">
          Rouvrir
        </button>
      )}
      {etat.statut !== 'aucun' && (
        <button
          type="button"
          disabled={busy}
          onClick={() => telecharger(`/conseil-classique/pdf?${requete()}`, `bulletins-${etat.classe.code}-${suffixe()}.pdf`)}
          className="btn-secondary"
        >
          Bulletins figés (PDF)
        </button>
      )}
    </div>
  )

  return (
    <div>
      <div className="mb-4 flex flex-wrap items-center justify-between gap-3">
        <h1 className="page-title">Conseil de classe — système classique</h1>
        <span className="rounded-lg bg-brand-50 px-3 py-1.5 text-sm font-medium text-brand-800">
          {libellePeriode(contexte.periode)}
          {contexte.annee ? ` · ${contexte.annee}` : ''}
        </span>
      </div>

      {!contexte.classe_id ? (
        classes.length === 0 && !chargementClasses ? (
          <div className="card p-6 text-sm text-ink-500">
            Aucune classe en système classique. Basculez une classe en « classique » dans la configuration.
          </div>
        ) : (
          <ClassesTable
            classes={classes}
            recherche={recherche}
            onRecherche={setRecherche}
            onPick={(id) => setContexte((c) => ({ ...c, classe_id: String(id) }))}
            loading={chargementClasses}
          />
        )
      ) : (
        <>
          <div className="mb-4 flex flex-wrap items-center gap-3">
            <button
              type="button"
              onClick={() => {
                if (onRetour) return onRetour()
                setEtat(null)
                setContexte((c) => ({ ...c, classe_id: '' }))
              }}
              className="btn-ghost"
            >
              ← Toutes les classes
            </button>
            <span className="font-semibold text-ink-900">
              {classeSelectionnee ? (classeSelectionnee.nom || classeSelectionnee.code) : (etat?.classe?.nom ?? etat?.classe?.code ?? '')}
            </span>
            <button
              type="button"
              onClick={() => setContexte((c) => ({ ...c, periode: c.periode === 'annuel' ? trimestreConfig : 'annuel' }))}
              className={contexte.periode === 'annuel' ? 'btn-secondary' : 'btn-ghost'}
              title="Basculer entre le trimestre en cours et le bilan annuel"
            >
              {contexte.periode === 'annuel' ? `← Trimestre ${trimestreConfig}` : 'Bilan annuel'}
            </button>
            {boutonsActions}
          </div>

          {!etat && <LoadingState />}

          {etat && (
            <>
              <div className="card mb-4 flex flex-wrap items-center gap-6 p-4 text-sm">
                <span className={`rounded px-2 py-0.5 text-xs font-medium ${statut.classe}`}>{statut.libelle}</span>
                <span>
                  <span className="text-ink-500">Effectif</span> <strong>{etat.effectif}</strong>
                </span>
                <span>
                  <span className="text-ink-500">Moyenne de classe</span> <strong>{nombre(etat.moyenne_classe)}</strong>
                </span>
                <span>
                  <span className="text-ink-500">Plus haute / plus basse</span>{' '}
                  <strong>
                    {nombre(etat.moyenne_max)} / {nombre(etat.moyenne_min)}
                  </strong>
                </span>
                {etat.avancement.map((a) => (
                  <span key={a.trimestre} className={a.prete ? 'text-brand-700' : 'text-amber-700'}>
                    Saisie T{a.trimestre} {a.prete ? 'complète' : 'incomplète'}
                  </span>
                ))}
                {etat.versions_remplacees > 0 && (
                  <span className="text-ink-500">{etat.versions_remplacees} bulletin(s) d’une version antérieure conservé(s)</span>
                )}
              </div>

              {etat.statut === 'brouillon' && !etat.a_jour && (
                <p className="mb-2 text-sm text-amber-700">
                  Les données ont changé depuis le calcul : recalculez avant de valider.
                </p>
              )}

              {etat.obstacles.length > 0 && etat.statut === 'brouillon' && (
                <div className="card mb-4 border-l-4 border-amber-400 p-4 text-sm text-amber-800">
                  <p className="mb-1 font-medium">Validation impossible pour l’instant :</p>
                  <ul className="list-disc pl-5">
                    {etat.obstacles.map((o) => (
                      <li key={o}>{o}</li>
                    ))}
                  </ul>
                </div>
              )}

              <TableScroll className="card p-0">
                <table className="w-full min-w-[56rem] text-base">
                  <thead className="bg-ink-50 text-left text-sm uppercase tracking-wide text-ink-500">
                    <tr>
                      <th className="px-3 py-2">Rang</th>
                      <th className="px-3 py-2">Élève</th>
                      <th className="px-3 py-2">Moyenne /20</th>
                      <th className="px-3 py-2">Mention</th>
                      <th className="px-3 py-2">Total pts</th>
                      <th className="px-3 py-2" title="Heures d'absences non justifiées">Abs. NJ (h)</th>
                      <th className="px-3 py-2">Décision</th>
                      <th className="px-3 py-2" />
                    </tr>
                  </thead>
                  <tbody>
                    {etat.eleves.map((eleve) => {
                      const b = eleve.bulletin
                      return (
                        <tr key={eleve.inscription_id} className="border-t border-ink-100 align-top">
                          <td className="px-3 py-2 font-medium">
                            {b?.rang ? `${b.rang}${b.rang === 1 ? 'er' : 'e'}${b.ex_aequo ? ' ex æquo' : ''}` : '—'}
                          </td>
                          <td className="px-3 py-2">
                            <div>{eleve.nom_complet}</div>
                            <div className="text-xs text-ink-500">
                              {eleve.matricule_national || <span className="text-amber-700">Matricule national absent</span>}
                            </div>
                          </td>
                          <td className="px-3 py-2">
                            {b ? nombre(b.moyenne_generale) : '—'}
                            {b?.notes_manquantes > 0 && (
                              <div className="text-xs text-amber-700">{b.notes_manquantes} matière(s) non notée(s)</div>
                            )}
                          </td>
                          <td className="px-3 py-2">{b?.mention ?? '—'}</td>
                          <td className="px-3 py-2">{b ? nombre(b.total_points) : '—'}</td>
                          <td className="px-3 py-2 font-medium">
                            {b?.absences_non_justifiees != null ? `${b.absences_non_justifiees} h` : '—'}
                          </td>
                          <td className="px-3 py-2">
                            {!b ? (
                              '—'
                            ) : modifiable ? (
                              <SelectField
                                value={b.decision ?? ''}
                                onChange={(e) => modifier(b, { decision: e.target.value || null })}
                                className="field w-56 py-1"
                              >
                                <option value="">—</option>
                                {etat.decisions_possibles.map((d) => (
                                  <option key={d.valeur} value={d.valeur}>
                                    {d.libelle}
                                    {d.valeur === b.decision_proposee ? ' (proposée)' : ''}
                                  </option>
                                ))}
                              </SelectField>
                            ) : (
                              b.decision_libelle ?? '—'
                            )}
                            {b?.decision_conseil && <div className="text-xs text-ink-500">modifiée par le conseil</div>}
                          </td>
                          <td className="px-3 py-2 text-right">
                            {b && (
                              <div className="flex justify-end gap-1">
                                <button type="button" onClick={() => ouvrirDetail(b)} className="btn-ghost">
                                  Détail
                                </button>
                              </div>
                            )}
                          </td>
                        </tr>
                      )
                    })}
                  </tbody>
                </table>
              </TableScroll>
            </>
          )}
        </>
      )}

      {detail && (
        <DetailBulletin
          bulletin={detail}
          modifiable={modifiable}
          onEnregistre={async (valeurs) => {
            const data = await modifier(detail, valeurs)
            if (data) {
              // Recharge les lignes figées pour le détail.
              const { data: frais } = await api.get(`/bulletins-classiques/${detail.id}`)
              setDetail(frais)
            }
          }}
          onClose={() => setDetail(null)}
        />
      )}
    </div>
  )
}

/** Les lignes d'un bulletin classique + l'observation et la conduite du conseil. */
function DetailBulletin({ bulletin, modifiable, onEnregistre, onClose }) {
  const [observation, setObservation] = useState(bulletin.observation ?? '')
  const [absNj, setAbsNj] = useState(bulletin.absences_non_justifiees ?? '')
  const [absJ, setAbsJ] = useState(bulletin.absences_justifiees ?? '')
  const [sanctions, setSanctions] = useState(bulletin.sanctions ?? '')
  const [saving, setSaving] = useState(false)

  async function enregistrer() {
    setSaving(true)
    try {
      await onEnregistre({
        observation: observation || null,
        absences_non_justifiees: absNj === '' ? null : Number(absNj),
        absences_justifiees: absJ === '' ? null : Number(absJ),
        sanctions: sanctions || null,
      })
      notify('Observation et conduite enregistrées.', { icon: 'success' })
    } finally {
      setSaving(false)
    }
  }

  return (
    <Modal size="5xl" title={`${bulletin.eleve?.nom_complet ?? ''} · ${bulletin.type === 'annuel' ? 'Bilan annuel' : `Trimestre ${bulletin.trimestre}`}`} onClose={onClose}>
      <TableScroll>
        <table className="w-full text-sm">
          <thead className="bg-ink-50 text-left text-xs uppercase tracking-wide text-ink-500">
            <tr>
              <th className="px-2 py-1">Code</th>
              <th className="px-2 py-1">Matière</th>
              <th className="px-2 py-1">Coef.</th>
              <th className="px-2 py-1">Moyenne</th>
              <th className="px-2 py-1">M × Coef</th>
              <th className="px-2 py-1">Rang</th>
              <th className="px-2 py-1">Mention</th>
            </tr>
          </thead>
          <tbody>
            {bulletin.lignes.map((l) => (
              <tr key={l.id} className="border-t border-ink-100">
                <td className="px-2 py-1 font-medium">{l.code}</td>
                <td className="px-2 py-1">{l.nom}</td>
                <td className="px-2 py-1">{nombre(l.coefficient)}</td>
                <td className={`px-2 py-1 font-medium ${l.note_manquante ? 'text-amber-700' : ''}`}>
                  {l.note_manquante ? 'non notée' : nombre(l.moyenne)}
                </td>
                <td className="px-2 py-1">{nombre(l.total)}</td>
                <td className="px-2 py-1">{l.rang_matiere ?? '—'}</td>
                <td className="px-2 py-1">{l.mention ?? '—'}</td>
              </tr>
            ))}
          </tbody>
          <tfoot>
            <tr className="border-t-2 border-ink-200 font-medium">
              <td className="px-2 py-1" colSpan={3}>
                Total
              </td>
              <td className="px-2 py-1">{nombre(bulletin.moyenne_generale)}</td>
              <td className="px-2 py-1">{nombre(bulletin.total_points)}</td>
              <td className="px-2 py-1" />
              <td className="px-2 py-1">{bulletin.mention ?? '—'}</td>
            </tr>
          </tfoot>
        </table>
      </TableScroll>

      <div className="mt-4 grid gap-3 sm:grid-cols-3">
        <label className="text-sm">
          <span className="field-label">Absences non justifiées (h)</span>
          <input type="number" min={0} disabled={!modifiable} value={absNj} onChange={(e) => setAbsNj(e.target.value)} className="field w-full" />
        </label>
        <label className="text-sm">
          <span className="field-label">Absences justifiées (h)</span>
          <input type="number" min={0} disabled={!modifiable} value={absJ} onChange={(e) => setAbsJ(e.target.value)} className="field w-full" />
        </label>
        <label className="text-sm">
          <span className="field-label">Sanctions</span>
          <input type="text" disabled={!modifiable} value={sanctions} onChange={(e) => setSanctions(e.target.value)} className="field w-full" />
        </label>
      </div>
      <label className="mt-3 block text-sm">
        <span className="field-label">Observation du conseil</span>
        <textarea
          rows={2}
          disabled={!modifiable}
          value={observation}
          onChange={(e) => setObservation(e.target.value)}
          className="field w-full"
        />
      </label>

      {modifiable && (
        <div className="mt-3 flex justify-end">
          <button type="button" disabled={saving} onClick={enregistrer} className="btn-primary">
            {saving ? 'Enregistrement…' : 'Enregistrer'}
          </button>
        </div>
      )}
    </Modal>
  )
}