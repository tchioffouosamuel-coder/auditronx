import { useEffect, useState } from 'react'
import DataTable from '../components/DataTable'
import api from '../lib/api'
import { todayIso } from '../lib/datetime'
import { dureePeriodeMinutes, usePauses } from '../lib/grilleHoraire'

/** « 12:00:00 » -> 720 minutes ; null si l'heure n'en est pas une. */
const minutes = (heure) => {
  const [h, m] = String(heure ?? '').split(':').map(Number)
  return Number.isInteger(h) && Number.isInteger(m) ? h * 60 + m : null
}

/**
 * Fusionne les séances consécutives d'un même cours — même enseignant, classe et
 * discipline — séparées par moins d'une période. La grille les a saisies en deux
 * créneaux (ex. 12:00–13:20 puis 13:30–14:50, avec 10 min de coupure), mais c'est
 * un seul cours à valider : on n'affiche qu'une ligne 12:00–14:50. Les créneaux
 * restent distincts en base ; `membres` les porte pour la bascule groupée.
 */
function fusionner(cours) {
  // On regroupe d'abord par cours (enseignant + classe + discipline) : sinon, en
  // triant toute la liste par heure, les créneaux d'un même prof ne sont plus
  // adjacents (d'autres profs s'intercalent) et la fusion ne se déclenche jamais.
  const parCours = new Map()
  for (const c of cours) {
    const cle = `${c.enseignant}|${c.classe}|${c.discipline}`
    if (!parCours.has(cle)) parCours.set(cle, [])
    parCours.get(cle).push(c)
  }

  const lignes = []
  for (const groupe of parCours.values()) {
    groupe.sort((a, b) => `${a.heure_debut ?? ''}`.localeCompare(`${b.heure_debut ?? ''}`))
    let bloc = null
    for (const c of groupe) {
      const finPrec = bloc ? minutes(bloc.heure_fin) : null
      const debut = minutes(c.heure_debut)
      const ecart = finPrec !== null && debut !== null ? debut - finPrec : Infinity
      if (bloc && ecart >= 0 && ecart <= dureePeriodeMinutes()) {
        bloc.heure_fin = c.heure_fin
        bloc.membres.push(c)
        // Le bloc n'est « fait » que si chacun de ses créneaux l'est.
        if (c.status !== 'fait') bloc.status = 'non_fait'
      } else {
        bloc = { ...c, membres: [c] }
        lignes.push(bloc)
      }
    }
  }
  return lignes
}

export default function ValidationPage() {
  const [date, setDate] = useState(todayIso)
  const [cours, setCours] = useState([])
  const [loading, setLoading] = useState(true)
  // Charge pauses + durée d'une période : le critère de fusion en dépend, et le
  // chargement provoque un rendu qui recalcule les lignes avec la bonne durée.
  usePauses()

  function load() {
    setLoading(true)
    api.get('/presences/validation', { params: { date } }).then(({ data }) => {
      setCours(Array.isArray(data.cours) ? data.cours : [])
      setLoading(false)
    })
  }

  useEffect(load, [date])

  const lignes = fusionner(cours)

  async function toggle(ligne) {
    const membres = ligne.membres ?? [ligne]
    // On aligne tout le bloc sur un même statut (l'inverse de l'agrégat) : on ne
    // bascule que les créneaux qui n'y sont pas déjà.
    const cible = ligne.status === 'fait' ? 'non_fait' : 'fait'
    await Promise.all(
      membres
        .filter((m) => m.status !== cible)
        .map((m) => api.post('/presences/validation/toggle', { emploi_du_temps_id: m.emploi_du_temps_id, date })),
    )
    load()
  }

  return (
    <div>
      <div className="mb-4 flex items-center justify-between">
        <h1 className="page-title">Validation des présences</h1>
        <input type="date" value={date} onChange={(e) => setDate(e.target.value)} className="field py-2" />
      </div>

      <DataTable
        loading={loading}
        emptyMessage="Aucun cours ce jour."
        rows={lignes}
        idKey="emploi_du_temps_id"
        columns={[
          { key: 'horaire', label: 'Horaire', render: (c) => `${c.heure_debut} – ${c.heure_fin}`, sortValue: (c) => c.heure_debut },
          { key: 'enseignant', label: 'Enseignant' },
          { key: 'classe', label: 'Classe' },
          { key: 'discipline', label: 'Discipline' },
          {
            key: 'status',
            label: 'Statut',
            render: (c) => (
              <span className={c.status === 'fait' ? 'text-green-600' : 'text-ink-300'}>
                {c.status === 'fait' ? 'Fait' : 'Non fait'}
              </span>
            ),
            searchValue: (c) => (c.status === 'fait' ? 'Fait' : 'Non fait'),
            sortValue: (c) => c.status,
          },
        ]}
        renderActions={(c) => (
          <button onClick={() => toggle(c)} className="text-ink-500 hover:text-ink-900">
            Basculer
          </button>
        )}
      />
    </div>
  )
}
