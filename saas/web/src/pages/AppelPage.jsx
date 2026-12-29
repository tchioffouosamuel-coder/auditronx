import TableScroll from '../components/TableScroll'
import SelectField from '../components/SelectField'
import { useCallback, useEffect, useState } from 'react'
import ClassesTable from '../components/ClassesTable'
import LoadingState from '../components/LoadingState'
import { messageErreur } from '../lib/notes'
import api from '../lib/api'
import { todayIso } from '../lib/datetime'
import fetchAllPages from '../lib/fetchAllPages'
import { confirmAction, notify } from '../lib/swal'

/**
 * Appel des élèves côté administration (back-office) : on choisit une classe,
 * une date, puis une séance (créneau de l'emploi du temps ce jour-là), et on
 * pointe présent / retard / absent — comme l'enseignant le fait depuis son
 * portail. Le cumul alimente le bloc CONDUITE du bulletin (voir AppelEleve).
 *
 * L'API est la même que celle de l'enseignant (`/mes-cours-du-jour/appel`),
 * ouverte au back-office ; le périmètre est tenu côté serveur.
 */
const STATUTS = [
  ['present', 'Présent', 'bg-green-600'],
  ['retard', 'Retard', 'bg-amber-500'],
  ['absent', 'Absent', 'bg-red-600'],
]

const MOTIFS = [
  ['', 'Non justifié'],
  ['maladie', 'Maladie'],
  ['permission', 'Permission'],
  ['scolarite', 'Scolarité'],
  ['infirmerie', 'Infirmerie'],
]

/** 'YYYY-MM-DD' → jour ISO (1 = lundi … 7 = dimanche), en heure locale. */
function jourIso(dateIso) {
  const jour = new Date(`${dateIso}T00:00:00`).getDay()
  return ((jour + 6) % 7) + 1
}

export default function AppelPage() {
  const [classes, setClasses] = useState([])
  const [chargement, setChargement] = useState(true)
  const [recherche, setRecherche] = useState('')
  const [classeId, setClasseId] = useState('')
  const [date, setDate] = useState(todayIso)
  const [creneau, setCreneau] = useState(null)
  // Jours fériés / vacances, indexés par date (YYYY-MM-DD → libellé) : sert à
  // avertir qu'on pointe un jour non ouvré, sans l'interdire.
  const [feries, setFeries] = useState({})

  useEffect(() => {
    fetchAllPages('/classes')
      .then(setClasses)
      .finally(() => setChargement(false))
  }, [])

  useEffect(() => {
    fetchAllPages('/feries')
      .then((rows) => setFeries(Object.fromEntries(rows.map((f) => [f.date, f.libelle]))))
      .catch(() => setFeries({}))
  }, [])

  const classeCourante = classes.find((c) => String(c.id) === String(classeId))
  const ferieDuJour = feries[date] ?? null

  if (!classeId) {
    return (
      <div>
        <h1 className="page-title mb-1">Appel du jour</h1>
        <p className="page-subtitle mb-4">
          Pointez les élèves par séance. Les absences cumulées alimentent le bloc CONDUITE du bulletin.
        </p>
        <ClassesTable classes={classes} recherche={recherche} onRecherche={setRecherche} onPick={setClasseId} loading={chargement} />
      </div>
    )
  }

  return (
    <div>
      <button
        type="button"
        onClick={() => {
          setClasseId('')
          setCreneau(null)
        }}
        className="btn-ghost mb-2 inline-flex items-center gap-1 text-sm"
      >
        ← Toutes les classes
      </button>

      <div className="mb-4 flex flex-wrap items-end gap-3">
        <h1 className="page-title mr-2">
          Appel — {classeCourante ? (classeCourante.nom || classeCourante.code) : '…'}
        </h1>
        <label className="text-sm">
          <span className="mb-1 block text-ink-700">Date</span>
          <input
            type="date"
            value={date}
            onChange={(e) => {
              setDate(e.target.value)
              setCreneau(null)
            }}
            className="field w-44 py-2"
          />
        </label>
      </div>

      {ferieDuJour && (
        <div className="mb-4 flex items-start gap-2 rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900">
          <span className="material-symbols-rounded text-[20px] leading-5" aria-hidden="true">event_busy</span>
          <span>
            <strong>Jour non ouvré — {ferieDuJour}.</strong> L’appel reste possible (rattrapage,
            cours exceptionnel), mais une confirmation sera demandée avant d’enregistrer.
          </span>
        </div>
      )}

      {creneau ? (
        <Feuille
          creneau={creneau}
          date={date}
          ferie={ferieDuJour}
          onRetour={() => setCreneau(null)}
        />
      ) : (
        <Creneaux classeId={classeId} date={date} onChoisir={setCreneau} />
      )}
    </div>
  )
}

/** Les séances d'une classe pour la date choisie (créneaux de l'emploi du temps ce jour-là). */
function Creneaux({ classeId, date, onChoisir }) {
  const [creneaux, setCreneaux] = useState(null)
  // Ids des séances dont l'appel a déjà été fait ce jour-là (tuiles colorées).
  const [faites, setFaites] = useState(new Set())

  useEffect(() => {
    setCreneaux(null)
    fetchAllPages(`/emplois?classe_id=${classeId}&per_page=500`).then((rows) => {
      const jour = jourIso(date)
      setCreneaux(
        rows
          .filter((c) => Number(c.jour) === jour)
          .sort((a, b) => `${a.heure_debut ?? ''}`.localeCompare(`${b.heure_debut ?? ''}`)),
      )
    })
  }, [classeId, date])

  useEffect(() => {
    api
      .get('/mes-cours-du-jour/appels-pris', { params: { classe_id: classeId, date } })
      .then(({ data }) => setFaites(new Set(data.faites ?? [])))
      .catch(() => setFaites(new Set()))
  }, [classeId, date])

  if (creneaux === null) return <LoadingState />

  if (creneaux.length === 0) {
    return (
      <div className="card p-6 text-sm text-ink-500">
        Aucune séance à l’emploi du temps de cette classe ce jour-là.
      </div>
    )
  }

  return (
    <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
      {creneaux.map((c) => {
        const fait = faites.has(c.id)
        return (
          <button
            key={c.id}
            type="button"
            onClick={() => onChoisir(c)}
            className={`card p-4 text-left transition hover:shadow-md ${
              fait ? 'border-green-400 bg-green-50 hover:border-green-500' : 'hover:border-brand-300'
            }`}
          >
            <div className="flex items-start justify-between gap-2">
              <p className="font-semibold text-ink-900">
                {c.heure_debut} – {c.heure_fin}
              </p>
              {fait && (
                <span className="inline-flex items-center gap-1 rounded-full bg-green-600 px-2 py-0.5 text-[11px] font-semibold text-white">
                  <span className="material-symbols-rounded text-[14px] leading-none" aria-hidden="true">check</span>
                  Appel fait
                </span>
              )}
            </div>
            <p className="mt-0.5 text-sm text-ink-600">{c.discipline?.nom ?? 'Matière'}</p>
            <p className="text-xs text-ink-400">{c.enseignant?.nom ?? 'Enseignant non attribué'}</p>
          </button>
        )
      })}
    </div>
  )
}

/** La feuille d'appel d'une séance : une ligne par élève, statut + motif. */
function Feuille({ creneau, date, ferie = null, onRetour }) {
  const [feuille, setFeuille] = useState(null)
  const [statuts, setStatuts] = useState({})
  const [busy, setBusy] = useState(false)

  const charger = useCallback(async () => {
    setFeuille(null)
    const { data } = await api.get('/mes-cours-du-jour/appel', {
      params: { emploi_du_temps_id: creneau.id, date },
    })
    setFeuille(data)
    setStatuts(
      Object.fromEntries(
        (data.eleves ?? []).map((e) => [e.inscription_id, { statut: e.statut ?? 'present', motif: e.motif ?? '' }]),
      ),
    )
  }, [creneau.id, date])

  useEffect(() => {
    charger()
  }, [charger])

  function setStatut(id, statut) {
    setStatuts((c) => ({
      ...c,
      [id]: { statut, motif: statut === 'absent' ? (c[id]?.motif ?? '') : '' },
    }))
  }

  function setMotif(id, motif) {
    setStatuts((c) => ({ ...c, [id]: { ...(c[id] ?? { statut: 'absent' }), motif } }))
  }

  async function enregistrer() {
    // La date est fériée / en vacances : on confirme avant d'écrire (l'appel
    // n'est pas interdit, mais ce n'est pas un jour de cours habituel).
    const ferieJour = ferie ?? feuille?.ferie
    if (ferieJour) {
      const ok = await confirmAction(
        `Le ${date} est un jour non ouvré (${ferieJour}). Enregistrer quand même l’appel ?`,
        { title: 'Jour férié', confirmText: 'Enregistrer' },
      )
      if (!ok) return
    }
    setBusy(true)
    try {
      const lignes = (feuille?.eleves ?? []).map((e) => {
        const ligne = statuts[e.inscription_id] ?? { statut: 'present', motif: '' }
        return {
          inscription_id: e.inscription_id,
          statut: ligne.statut,
          motif: ligne.statut === 'absent' ? ligne.motif || null : null,
        }
      })
      await api.post('/mes-cours-du-jour/appel', { emploi_du_temps_id: creneau.id, date, lignes })
      notify('Appel enregistré.', { icon: 'success' })
    } catch (error) {
      notify(messageErreur(error, 'L’enregistrement a échoué.'), { icon: 'error' })
    } finally {
      setBusy(false)
    }
  }

  if (!feuille) return <LoadingState />

  const absents = Object.values(statuts).filter((s) => s.statut === 'absent' || s.statut === 'renvoye').length
  const retards = Object.values(statuts).filter((s) => s.statut === 'retard').length

  return (
    <div>
      <div className="mb-3 flex flex-wrap items-center gap-3">
        <button type="button" onClick={onRetour} className="btn-ghost text-sm">
          ← Séances
        </button>
        <span className="font-semibold text-ink-900">
          {creneau.heure_debut} – {creneau.heure_fin} · {feuille.discipline ?? ''}
        </span>
        <span className="text-sm text-red-700">{absents} absent(s)</span>
        <span className="text-sm text-amber-700">{retards} en retard</span>
        {feuille.periodes != null && (
          <span className="text-sm text-ink-400">{feuille.periodes} période(s) par absence</span>
        )}
        <button type="button" disabled={busy} onClick={enregistrer} className="btn-primary ml-auto">
          {busy ? 'Enregistrement…' : 'Enregistrer l’appel'}
        </button>
      </div>

      {feuille.eleves.length === 0 ? (
        <div className="card p-6 text-sm text-ink-500">Aucun élève inscrit dans cette classe.</div>
      ) : (
        <TableScroll className="card p-0">
          <table className="w-full min-w-[40rem] text-sm">
            <thead className="bg-ink-50 text-left text-xs uppercase tracking-wide text-ink-500">
              <tr>
                <th className="px-3 py-2">Élève</th>
                <th className="px-3 py-2">Statut</th>
                <th className="px-3 py-2">Motif (si absent)</th>
              </tr>
            </thead>
            <tbody>
              {feuille.eleves.map((eleve) => {
                const ligne = statuts[eleve.inscription_id] ?? { statut: 'present', motif: '' }
                return (
                  <tr key={eleve.inscription_id} className="border-t border-ink-100">
                    <td className="px-3 py-2">
                      <div className="font-medium text-ink-900">{eleve.nom_complet}</div>
                      <div className="text-xs text-ink-500">{eleve.matricule}</div>
                    </td>
                    <td className="px-3 py-2">
                      <div className="inline-flex gap-1">
                        {STATUTS.map(([value, label, color]) => {
                          const actif = ligne.statut === value
                          return (
                            <button
                              key={value}
                              type="button"
                              onClick={() => setStatut(eleve.inscription_id, value)}
                              className={`rounded-lg px-3 py-1.5 text-xs font-bold transition ${
                                actif ? `${color} text-white` : 'bg-ink-50 text-ink-500 hover:bg-ink-100'
                              }`}
                            >
                              {label}
                            </button>
                          )
                        })}
                      </div>
                    </td>
                    <td className="px-3 py-2">
                      {ligne.statut === 'absent' && (
                        <SelectField
                          value={ligne.motif ?? ''}
                          onChange={(e) => setMotif(eleve.inscription_id, e.target.value)}
                          className="field w-44 py-1"
                        >
                          {MOTIFS.map(([value, label]) => (
                            <option key={value} value={value}>
                              {label}
                            </option>
                          ))}
                        </SelectField>
                      )}
                    </td>
                  </tr>
                )
              })}
            </tbody>
          </table>
        </TableScroll>
      )}
    </div>
  )
}