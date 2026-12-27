import TableScroll from '../components/TableScroll'
import SelectField from '../components/SelectField'
import { useCallback, useEffect, useState } from 'react'
import { useNavigate, useParams } from 'react-router-dom'
import LoadingState from '../components/LoadingState'
import api from '../lib/api'
import fetchAllPages from '../lib/fetchAllPages'
import { confirmAction, notify } from '../lib/swal'

/** Messages de validation Laravel aplatis en une phrase. */
function messageErreur(error, defaut) {
  const erreurs = error.response?.data?.errors
  return erreurs ? Object.values(erreurs).flat().join(' ') : (error.response?.data?.message ?? defaut)
}

/**
 * Matières d'une classe sous l'ancien système (classique) : les disciplines
 * qu'elle suit, avec leur coefficient et l'enseignant chargé.
 *
 * Équivalent classique de la maquette APC : le coefficient et l'enseignant
 * vivent sur le couple (classe, discipline), jamais sur la discipline — deux
 * classes partagent une matière sans partager son coefficient. Les lignes sont
 * modifiées en mémoire puis enregistrées en un envoi (l'envoi remplace la liste).
 */
export default function MatieresClassePage() {
  const { id } = useParams()
  const navigate = useNavigate()

  const [donnees, setDonnees] = useState(null)
  const [enseignants, setEnseignants] = useState([])
  const [lignes, setLignes] = useState([])
  const [ajout, setAjout] = useState('')
  const [modifie, setModifie] = useState(false)
  const [busy, setBusy] = useState(false)

  const charger = useCallback(async () => {
    const { data } = await api.get(`/classes/${id}/matieres`)
    setDonnees(data)
    setLignes(data.lignes)
    setModifie(false)
  }, [id])

  useEffect(() => {
    charger()
    fetchAllPages('/personnel').then(setEnseignants)
  }, [charger])

  function definir(disciplineId, champ, valeur) {
    setLignes((actuelles) =>
      actuelles.map((l) => (l.discipline_id === disciplineId ? { ...l, [champ]: valeur } : l)),
    )
    setModifie(true)
  }

  function ajouterDiscipline(disciplineId) {
    const discipline = donnees.disciplines.find((d) => d.id === disciplineId)
    if (!discipline) return
    setLignes((actuelles) => [
      ...actuelles,
      {
        discipline_id: discipline.id,
        code: discipline.code,
        nom: discipline.nom,
        coefficient: Number(discipline.coefficient) || 1,
        enseignant_id: null,
        enseignant: null,
        ordre: actuelles.length,
      },
    ])
    setModifie(true)
    setAjout('')
  }

  function retirer(disciplineId) {
    setLignes((actuelles) => actuelles.filter((l) => l.discipline_id !== disciplineId))
    setModifie(true)
  }

  async function initialiser() {
    setBusy(true)
    try {
      const { data } = await api.post(`/classes/${id}/matieres/initialiser`)
      setDonnees(data)
      setLignes(data.lignes)
      setModifie(false)
      notify('Matières reprises de la spécialité.', { icon: 'success' })
    } catch (error) {
      notify(messageErreur(error, "L'initialisation a échoué."), { icon: 'error' })
    } finally {
      setBusy(false)
    }
  }

  async function enregistrer() {
    setBusy(true)
    try {
      const { data } = await api.put(`/classes/${id}/matieres`, {
        lignes: lignes.map((l, index) => ({
          discipline_id: l.discipline_id,
          coefficient: l.coefficient === '' || l.coefficient == null ? 1 : Number(l.coefficient),
          enseignant_id: l.enseignant_id || null,
          ordre: index,
        })),
      })
      setDonnees(data)
      setLignes(data.lignes)
      setModifie(false)
      notify('Matières enregistrées.', { icon: 'success' })
    } catch (error) {
      notify(messageErreur(error, "L'enregistrement a échoué."), { icon: 'error' })
    } finally {
      setBusy(false)
    }
  }

  async function reinitialiser() {
    const confirme = await confirmAction(
      'Reprendre les matières de la spécialité ? Les lignes déjà saisies sont conservées.',
      { confirmText: 'Reprendre' },
    )
    if (confirme) initialiser()
  }

  if (!donnees) return <LoadingState />

  const { classe } = donnees
  const disponibles = donnees.disciplines.filter(
    (d) => !lignes.some((l) => l.discipline_id === d.id),
  )
  const totalCoefficient = lignes.reduce((s, l) => s + (Number(l.coefficient) || 0), 0)

  return (
    <div>
      <div className="mb-4 flex flex-wrap items-center justify-between gap-3">
        <div>
          <h1 className="page-title">Matières · {classe.code}</h1>
          <p className="text-sm text-ink-500">
            {classe.nom}
            {classe.niveau && ` · ${classe.niveau}`}
            {classe.specialite && ` · ${classe.specialite.code} — ${classe.specialite.nom}`}
          </p>
        </div>
        <button type="button" onClick={() => navigate('/classes')} className="btn-ghost">
          Retour aux classes
        </button>
      </div>

      {classe.systeme_notation !== 'classique' && (
        <div className="card mb-4 border-amber-200 bg-amber-50 p-4 text-sm text-amber-800">
          Cette classe est en <strong>système APC</strong> (modules et crédits). Les matières et
          coefficients ne s'appliquent qu'aux classes en système <strong>classique</strong> — à
          changer dans la configuration ou l'édition de la classe.
        </div>
      )}

      <div className="mb-4 flex flex-wrap items-center gap-2">
        <button type="button" disabled={busy} onClick={reinitialiser} className="btn-secondary">
          Reprendre la spécialité
        </button>
        <button type="button" disabled={busy || !modifie} onClick={enregistrer} className="btn-primary">
          {busy ? 'Enregistrement…' : 'Enregistrer'}
        </button>
        {modifie && <span className="text-sm text-amber-700">Modifications non enregistrées</span>}
      </div>

      <div className="card mb-4 flex flex-wrap items-center gap-6 p-4 text-sm">
        <span>
          <span className="text-ink-500">Matières</span> <strong>{lignes.length}</strong>
        </span>
        <span>
          <span className="text-ink-500">Total coefficients</span>{' '}
          <strong>{Math.round(totalCoefficient * 10) / 10}</strong>
        </span>
        <label className="ml-auto flex items-center gap-2">
          <span className="text-ink-500">Ajouter une matière</span>
          <SelectField
            value={ajout}
            onChange={(e) => e.target.value && ajouterDiscipline(Number(e.target.value))}
            className="field w-64 py-1"
            disabled={disponibles.length === 0}
          >
            <option value="">{disponibles.length ? '— choisir —' : 'Toutes ajoutées'}</option>
            {disponibles.map((d) => (
              <option key={d.id} value={d.id}>
                {d.code} — {d.nom}
              </option>
            ))}
          </SelectField>
        </label>
      </div>

      {lignes.length === 0 ? (
        <div className="card p-6 text-sm text-ink-500">
          Aucune matière. « Reprendre la spécialité » y verse les disciplines de la spécialité, ou
          ajoutez-les une à une ci-dessus.
        </div>
      ) : (
        <TableScroll className="card p-0">
          <table className="w-full min-w-[44rem] text-sm">
            <thead className="bg-ink-50 text-left text-xs uppercase tracking-wide text-ink-500">
              <tr>
                <th className="px-3 py-2">Code</th>
                <th className="px-3 py-2">Matière</th>
                <th className="w-28 px-3 py-2">Coefficient</th>
                <th className="px-3 py-2">Enseignant chargé</th>
                <th className="px-3 py-2" />
              </tr>
            </thead>
            <tbody>
              {lignes.map((ligne) => (
                <tr key={ligne.discipline_id} className="border-t border-ink-100">
                  <td className="px-3 py-2 font-medium">{ligne.code}</td>
                  <td className="px-3 py-2">{ligne.nom}</td>
                  <td className="px-3 py-2">
                    <input
                      type="number"
                      min={0.5}
                      max={20}
                      step={0.5}
                      value={ligne.coefficient ?? ''}
                      onChange={(e) =>
                        definir(
                          ligne.discipline_id,
                          'coefficient',
                          e.target.value === '' ? '' : Number(e.target.value),
                        )
                      }
                      className="field w-24 py-1"
                    />
                  </td>
                  <td className="px-3 py-2">
                    <SelectField
                      value={ligne.enseignant_id ?? ''}
                      onChange={(e) =>
                        definir(
                          ligne.discipline_id,
                          'enseignant_id',
                          e.target.value === '' ? null : Number(e.target.value),
                        )
                      }
                      className="field w-64 py-1"
                    >
                      <option value="">—</option>
                      {enseignants.map((e) => (
                        <option key={e.id} value={e.id}>
                          {e.nom}
                        </option>
                      ))}
                    </SelectField>
                  </td>
                  <td className="px-3 py-2 text-right">
                    <button
                      type="button"
                      onClick={() => retirer(ligne.discipline_id)}
                      className="btn-ghost text-red-600"
                    >
                      Retirer
                    </button>
                  </td>
                </tr>
              ))}
            </tbody>
          </table>
        </TableScroll>
      )}
    </div>
  )
}