import TableScroll from '../components/TableScroll'
import { Fragment, useCallback, useEffect, useMemo, useRef, useState } from 'react'
import LoadingState from '../components/LoadingState'
import Modal from '../components/Modal'
import SearchSelect from '../components/SearchSelect'
import SpreadsheetActions from '../components/SpreadsheetActions'
import MenusExportEmplois from '../components/exports/MenusExportEmplois'
import api from '../lib/api'
import {
  finApresPeriodes,
  nombrePeriodesEntre,
  plageAffichee,
  toHeureAffichee,
  toHeureMinute,
  usePauses,
} from '../lib/grilleHoraire'
import { cleCours, couleursCours } from '../lib/couleursCours'
import { todayIso } from '../lib/datetime'
import { downloadFile } from '../lib/download'
import { chargerEntete } from '../lib/exports/entete'
import { nomFichierSafe, telechargerBlob } from '../lib/exports/telecharger'
import { useTaches } from '../context/TachesContext'
import { useTenant } from '../context/TenantContext'
import fetchAllPages from '../lib/fetchAllPages'
import { confirmAction, notify } from '../lib/swal'

export const JOURS = [
  { value: 1, label: 'Lundi' },
  { value: 2, label: 'Mardi' },
  { value: 3, label: 'Mercredi' },
  { value: 4, label: 'Jeudi' },
  { value: 5, label: 'Vendredi' },
  { value: 6, label: 'Samedi' },
  { value: 7, label: 'Dimanche' },
]

export const nomJour = (jour) => JOURS.find((j) => j.value === Number(jour))?.label ?? 'Jour inconnu'

export {
  dureePeriodeMinutes,
  finApresPeriodes,
  nombrePeriodesEntre,
  toHeureAffichee,
  toHeureMinute,
} from '../lib/grilleHoraire'

const nomClasse = (creneau) => creneau.classe?.nom ?? `Classe #${creneau.classe_id}`
const nomDiscipline = (creneau) => creneau.discipline?.nom ?? `Matière #${creneau.discipline_id}`
const nomEnseignant = (creneau) => creneau.enseignant?.nom ?? `Enseignant #${creneau.enseignant_id}`

/** Désignation complète d'une séance, telle qu'elle est lue dans une alerte. */
const designation = (creneau) =>
  `${nomDiscipline(creneau)} · ${nomClasse(creneau)} · ${nomEnseignant(creneau)}`

/**
 * Périodes de cours de l'établissement (configurées dans Configuration). Le
 * couple début/fin est porté par la période : les deux listes indépendantes
 * d'avant laissaient composer des créneaux impossibles (début 15h30, fin
 * 08h10).
 */
function usePeriodes() {
  const [periodes, setPeriodes] = useState([])

  // Les pauses décident de l'heure de fin déduite d'un nombre de périodes :
  // elles sont chargées avec la grille, pour tout formulaire de cette page.
  usePauses()

  useEffect(() => {
    api
      .get('/periodes-cours')
      .then(({ data }) => setPeriodes(data.data ?? []))
      .catch(() => setPeriodes([]))
  }, [])

  return periodes
}

/* -------------------------------------------------------------------------- */
/* Formulaire d'un créneau                                                     */
/* -------------------------------------------------------------------------- */

function CreneauModal({ creneau, periodes, options, onClose, onSaved }) {
  const [valeurs, setValeurs] = useState(() => ({
    enseignant_id: creneau?.enseignant_id ?? '',
    classe_id: creneau?.classe_id ?? '',
    discipline_id: creneau?.discipline_id ?? '',
    jour: creneau?.jour ?? '',
    heure_debut: toHeureMinute(creneau?.heure_debut),
    heure_fin: toHeureMinute(creneau?.heure_fin),
    salle: creneau?.salle ?? '',
    type_cours: creneau?.type_cours ?? '',
  }))
  const [erreurs, setErreurs] = useState({})
  const [enregistrement, setEnregistrement] = useState(false)
  const [nbPeriodes, setNbPeriodes] = useState(() =>
    creneau?.heure_debut ? nombrePeriodesEntre(toHeureMinute(creneau.heure_debut), toHeureMinute(creneau.heure_fin)) : 1,
  )

  // Un créneau se saisit comme il se pense : à quelle heure il commence et
  // combien de périodes il dure. La fin s'en déduit — la choisir à part
  // laissait composer des créneaux impossibles — et les pauses sont
  // enjambées : une récréation repousse la fin sans compter pour une période.
  const debuts = periodes.map((p) => ({
    value: toHeureMinute(p.heure_debut),
    label: p.libelle_complet ?? plageAffichee(p.heure_debut, p.heure_fin),
  }))

  // Un créneau saisi avant une reconfiguration de la grille peut ne commencer
  // sur aucune période : on le montre tel quel plutôt que de laisser croire
  // que l'horaire est perdu.
  const horsPeriode = valeurs.heure_debut && !debuts.some((o) => o.value === valeurs.heure_debut)

  function definirDebut(heureDebut) {
    setValeurs((v) => ({ ...v, heure_debut: heureDebut, heure_fin: finApresPeriodes(heureDebut, nbPeriodes) }))
  }

  function definirNbPeriodes(valeur) {
    setNbPeriodes(valeur)
    setValeurs((v) => ({ ...v, heure_fin: finApresPeriodes(v.heure_debut, valeur) }))
  }

  async function soumettre(e) {
    e.preventDefault()
    setErreurs({})
    setEnregistrement(true)
    try {
      if (creneau?.id) {
        await api.put(`/emplois/${creneau.id}`, valeurs)
      } else {
        await api.post('/emplois', valeurs)
      }
      onSaved()
    } catch (error) {
      setErreurs(error.response?.data?.errors ?? {})
    } finally {
      setEnregistrement(false)
    }
  }

  const champSelect = (cle, label, liste, requis = true) => (
    <label className="mb-3 block text-sm">
      <span className="mb-1 block text-ink-700">{label}</span>
      <SearchSelect
        id={`creneau-${cle}`}
        required={requis}
        options={liste}
        value={valeurs[cle]}
        onChange={(value) => setValeurs((v) => ({ ...v, [cle]: value }))}
      />
      {erreurs[cle] && <span className="mt-1 block text-xs text-red-600">{erreurs[cle][0]}</span>}
    </label>
  )

  return (
    <Modal title={creneau?.id ? 'Modifier le créneau' : 'Nouveau créneau'} onClose={onClose}>
      <form onSubmit={soumettre}>
        {champSelect('enseignant_id', 'Enseignant', options.enseignants)}
        {champSelect('classe_id', 'Classe', options.classes)}
        {champSelect('discipline_id', 'Discipline', options.disciplines)}
        {champSelect('jour', 'Jour', JOURS)}

        <label className="mb-3 block text-sm">
          <span className="mb-1 block text-ink-700">Heure de début</span>
          <SearchSelect
            id="creneau-debut"
            required
            options={
              horsPeriode
                ? [...debuts, { value: valeurs.heure_debut, label: `${toHeureAffichee(valeurs.heure_debut)} (hors grille)` }]
                : debuts
            }
            value={valeurs.heure_debut}
            onChange={(value) => definirDebut(String(value ?? ''))}
          />
          {erreurs.heure_debut && <span className="mt-1 block text-xs text-red-600">{erreurs.heure_debut[0]}</span>}
          {periodes.length === 0 && (
            <span className="mt-1 block text-xs text-ink-500">
              Aucune période configurée. Définissez la grille horaire dans Configuration.
            </span>
          )}
        </label>

        <div className="mb-3 grid grid-cols-2 gap-3">
          <label className="block text-sm">
            <span className="mb-1 block text-ink-700">Nombre de périodes</span>
            <input
              type="number"
              min="1"
              required
              value={nbPeriodes}
              onChange={(e) => definirNbPeriodes(e.target.value)}
              className="field w-full"
            />
          </label>
          <label className="block text-sm">
            <span className="mb-1 block text-ink-700">Heure de fin</span>
            <input type="time" readOnly disabled value={valeurs.heure_fin} className="field w-full opacity-70" />
            {erreurs.heure_fin && <span className="mt-1 block text-xs text-red-600">{erreurs.heure_fin[0]}</span>}
          </label>
        </div>

        {['salle', 'type_cours'].map((cle) => (
          <label key={cle} className="mb-3 block text-sm">
            <span className="mb-1 block text-ink-700">{cle === 'salle' ? 'Salle' : 'Type de cours'}</span>
            <input
              value={valeurs[cle] ?? ''}
              onChange={(e) => setValeurs((v) => ({ ...v, [cle]: e.target.value }))}
              className="field w-full"
            />
            {erreurs[cle] && <span className="mt-1 block text-xs text-red-600">{erreurs[cle][0]}</span>}
          </label>
        ))}

        <button
          type="submit"
          disabled={enregistrement}
          className="btn-primary mt-2 w-full"
        >
          {enregistrement ? 'Enregistrement…' : 'Enregistrer'}
        </button>
      </form>
    </Modal>
  )
}

/* -------------------------------------------------------------------------- */
/* Vues groupées                                                               */
/* -------------------------------------------------------------------------- */

function CreneauLigne({ creneau, libelle, onEdit, onDelete }) {
  return (
    <div className="flex items-center justify-between gap-3 border-t border-ink-100 px-4 py-2 text-sm first:border-t-0">
      <div className="min-w-0">
        <div className="truncate font-medium text-ink-900">
          {plageAffichee(creneau.heure_debut, creneau.heure_fin)} · {libelle}
        </div>
        <div className="truncate text-xs text-ink-500">
          {[creneau.salle, creneau.type_cours].filter(Boolean).join(' · ') || '—'}
        </div>
      </div>
      <div className="shrink-0 whitespace-nowrap">
        <button onClick={() => onEdit(creneau)} className="mr-3 text-ink-500 hover:text-ink-900">
          Éditer
        </button>
        <button onClick={() => onDelete(creneau)} className="text-red-500 hover:text-red-700">
          Suppr.
        </button>
      </div>
    </div>
  )
}

/**
 * Regroupement commun aux deux onglets : une entité (classe ou enseignant),
 * ses jours, ses séances. Le regroupement se fait sur l'identifiant et non sur
 * le nom — après une édition l'API renvoie le créneau sans ses relations, et
 * grouper par nom aurait créé une entrée « Classe #12 » à côté de la vraie.
 */
const minutesDe = (valeur) => {
  const [h, m] = toHeureMinute(valeur).split(':').map(Number)
  return (h || 0) * 60 + (m || 0)
}

/** Une séance dans sa case ; `style` porte sa couleur quand la case est partagée. */
function Seance({ creneau: c, style, detail, tc, onEdit, onDelete }) {
  return (
    <div style={style} className="group relative px-1.5 py-1 leading-tight break-words">
      <div className="font-bold text-ink-900">{nomDiscipline(c)}</div>
      <div className="mt-0.5 flex flex-wrap gap-x-1.5 text-[11px]">
        <span className="text-ink-500">{plageAffichee(c.heure_debut, c.heure_fin)}</span>
        <span className="font-medium text-brand-700">{detail}</span>
      </div>
      {(c.salle || c.type_cours) && (
        <div className="mt-0.5 text-[11px] text-ink-400">{[c.salle, c.type_cours].filter(Boolean).join(' · ')}</div>
      )}
      {tc && (
        <div className="mt-1">
          <span className="inline-block rounded bg-gold-100 px-1.5 py-0.5 text-[10px] font-bold tracking-wide text-gold-700 uppercase">
            Tronc commun · {tc.effectif}
          </span>
          {!tc.porteur && <div className="mt-0.5 text-[11px] text-ink-400 italic">Porté par {tc.porteuseClasse}</div>}
        </div>
      )}
      <div className="absolute top-0.5 right-0.5 flex gap-1 rounded bg-white/90 px-1 opacity-0 transition group-hover:opacity-100 focus-within:opacity-100">
        <button type="button" onClick={() => onEdit(c)} title="Éditer" className="text-ink-400 hover:text-brand-700">
          <span aria-hidden="true" className="material-symbols-rounded text-[16px]">
            edit
          </span>
        </button>
        <button type="button" onClick={() => onDelete(c)} title="Supprimer" className="text-red-400 hover:text-red-600">
          <span aria-hidden="true" className="material-symbols-rounded text-[16px]">
            delete
          </span>
        </button>
      </div>
    </div>
  )
}

/**
 * Emploi du temps d'une entité (classe ou enseignant) en grille hebdomadaire :
 * les jours en colonnes, les périodes de l'établissement en lignes. Une séance
 * occupe autant de lignes que de périodes qu'elle recouvre (rowspan) ; les
 * cases vides affichent « LIBRE ».
 */
function GrilleEmploi({ creneaux, periodes, detailSeance, troncCommun = {}, onEdit, onDelete, onNew, prefill }) {
  const jours = JOURS.filter((j) => j.value <= 6)
  const lignes = useMemo(
    () => [...periodes].sort((a, b) => minutesDe(a.heure_debut) - minutesDe(b.heure_debut)),
    [periodes],
  )

  const couleurs = useMemo(() => couleursCours(creneaux, minutesDe), [creneaux])

  const parJour = useMemo(() => {
    const indicesCouverts = (c) => {
      const d = minutesDe(c.heure_debut)
      const f = minutesDe(c.heure_fin)
      const idx = []
      lignes.forEach((p, i) => {
        if (minutesDe(p.heure_debut) < f && minutesDe(p.heure_fin) > d) idx.push(i)
      })
      if (idx.length === 0) {
        // Créneau hors grille : on le pose sur la période la plus proche.
        let best = 0
        let ecart = Infinity
        lignes.forEach((p, i) => {
          const e = Math.abs(minutesDe(p.heure_debut) - d)
          if (e < ecart) {
            ecart = e
            best = i
          }
        })
        idx.push(best)
      }
      return idx
    }

    const resultat = {}
    for (const j of jours) {
      const cs = creneaux
        .filter((c) => Number(c.jour) === j.value)
        .sort((a, b) => minutesDe(a.heure_debut) - minutesDe(b.heure_debut))
      // Des séances qui se croisent (options en parallèle, demi-classes, erreur
      // de saisie) partagent une même case : deux cases superposées
      // décaleraient le reste de la ligne d'un jour.
      const cases = []
      for (const c of cs) {
        const idx = indicesCouverts(c)
        const [premiere, derniere] = [idx[0], idx[idx.length - 1]]
        const precedente = cases[cases.length - 1]
        if (precedente && premiere <= precedente.fin) {
          precedente.creneaux.push(c)
          precedente.fin = Math.max(precedente.fin, derniere)
        } else {
          cases.push({ debut: premiere, fin: derniere, creneaux: [c] })
        }
      }
      resultat[j.value] = cases
    }
    return resultat
  }, [creneaux, lignes, jours])

  if (lignes.length === 0) {
    return (
      <p className="card p-4 text-sm text-ink-500">
        Aucune période configurée. Définissez les périodes de cours dans Configuration.
      </p>
    )
  }

  return (
    <div className="card overflow-hidden p-0">
      <TableScroll>
        <table className="w-full min-w-[56rem] table-fixed border-collapse text-xs">
          <thead>
            <tr>
              <th className="w-24 border border-ink-100 bg-ink-50 px-1 py-1.5" />
              {jours.map((j) => (
                <th key={j.value} className="border border-ink-100 bg-ink-50 px-1 py-1.5 text-center text-sm font-bold text-ink-700">
                  {j.label}
                </th>
              ))}
            </tr>
          </thead>
          <tbody>
            {lignes.map((p, pi) => (
              <tr key={pi}>
                <th className="border border-ink-100 bg-ink-50 px-1 py-1.5 text-center text-[11px] font-semibold whitespace-nowrap text-ink-600">
                  {toHeureAffichee(p.heure_debut)}–{toHeureAffichee(p.heure_fin)}
                </th>
                {jours.map((j) => {
                  const cell = parJour[j.value].find((x) => x.debut <= pi && pi <= x.fin)
                  if (cell && cell.debut < pi) return null // couvert par un rowspan au-dessus
                  if (!cell) {
                    // Case vide cliquable : ouvre la création d'un créneau déjà
                    // positionné sur ce jour et cette période (classe/enseignant
                    // courant hérités de `prefill`).
                    return (
                      <td key={j.value} className="border border-ink-100 bg-red-50/40 p-0 align-middle">
                        {onNew ? (
                          <button
                            type="button"
                            onClick={() =>
                              onNew({
                                ...prefill,
                                jour: j.value,
                                heure_debut: toHeureMinute(p.heure_debut),
                                heure_fin: toHeureMinute(p.heure_fin),
                              })
                            }
                            title="Ajouter un créneau sur cette période"
                            className="group flex h-full w-full items-center justify-center px-1 py-1.5 text-[10px] font-semibold tracking-wide text-red-300 transition-colors hover:bg-brand-50 hover:text-brand-600"
                          >
                            <span className="group-hover:hidden">LIBRE</span>
                            <span aria-hidden="true" className="material-symbols-rounded hidden text-[16px] group-hover:inline">
                              add
                            </span>
                          </button>
                        ) : (
                          <span className="block px-1 py-1.5 text-center text-[10px] font-semibold tracking-wide text-red-300">
                            LIBRE
                          </span>
                        )}
                      </td>
                    )
                  }
                  const seule = cell.creneaux.length === 1
                  return (
                    <td
                      key={j.value}
                      rowSpan={cell.fin - cell.debut + 1}
                      style={seule ? couleurs.get(cleCours(cell.creneaux[0])) : undefined}
                      className="border border-ink-100 p-0 align-top"
                    >
                      {cell.creneaux.map((c) => (
                        <Seance
                          key={c.id}
                          creneau={c}
                          style={seule ? undefined : couleurs.get(cleCours(c))}
                          detail={detailSeance(c)}
                          tc={troncCommun[c.id]}
                          onEdit={onEdit}
                          onDelete={onDelete}
                        />
                      ))}
                    </td>
                  )
                })}
              </tr>
            ))}
          </tbody>
        </table>
      </TableScroll>
    </div>
  )
}

function GroupedSchedule({ creneaux, cleGroupe, nomGroupe, detailSeance, periodes, troncCommun = {}, recherche, entiteLabel = 'Classe', onEdit, onDelete, onNew, onExport }) {
  const [filtre, setFiltre] = useState('')
  const [selection, setSelection] = useState(null) // cle du groupe ouvert en grille

  const groupes = useMemo(() => {
    const parGroupe = new Map()
    const noms = new Map()

    for (const creneau of creneaux) {
      const cle = String(creneau[cleGroupe] ?? '—')
      if (!parGroupe.has(cle)) parGroupe.set(cle, [])
      parGroupe.get(cle).push(creneau)

      const nom = nomGroupe(creneau)
      if (nom && !nom.startsWith('Classe #') && !nom.startsWith('Enseignant #')) noms.set(cle, nom)
    }

    return [...parGroupe.entries()]
      .map(([cle, items]) => ({ cle, nom: noms.get(cle) ?? nomGroupe(items[0]), items }))
      .sort((a, b) => a.nom.localeCompare(b.nom, 'fr'))
  }, [creneaux, cleGroupe, nomGroupe])

  // Le groupe ouvert est relu depuis `groupes` pour refléter les créneaux à jour
  // après une édition (la grille se rafraîchit sans refermer).
  const ouvert = selection ? groupes.find((g) => g.cle === selection) : null

  // Créneau pré-positionné sur l'entité ouverte : la classe (ou l'enseignant)
  // est déjà choisie, il ne reste qu'à compléter dans la modale.
  const prefill = ouvert ? { [cleGroupe]: Number(ouvert.cle) } : null

  if (ouvert) {
    return (
      <div>
        <div className="mb-3 flex flex-wrap items-center gap-3">
          <button type="button" onClick={() => setSelection(null)} className="btn-ghost inline-flex items-center gap-1">
            ← Retour aux {entiteLabel === 'Classe' ? 'classes' : 'enseignants'}
          </button>
          <span className="font-semibold text-ink-900">{ouvert.nom}</span>
          <div className="ml-auto flex flex-wrap items-center gap-2">
            {onNew && (
              <button
                type="button"
                onClick={() => onNew(prefill)}
                className="btn-primary inline-flex items-center gap-1 px-2.5 py-1 text-xs"
                title={`Ajouter un créneau à ${ouvert.nom}`}
              >
                <span aria-hidden="true" className="material-symbols-rounded text-[16px]">
                  add
                </span>
                Nouveau créneau
              </button>
            )}
            {onExport && (
              <button
                type="button"
                onClick={() => onExport(ouvert.cle, ouvert.nom)}
                className="btn-secondary px-2.5 py-1 text-xs"
                title="Exporter l'emploi du temps en PDF"
              >
                Exporter PDF
              </button>
            )}
          </div>
        </div>
        <GrilleEmploi
          creneaux={ouvert.items}
          periodes={periodes}
          detailSeance={detailSeance}
          troncCommun={troncCommun}
          onEdit={onEdit}
          onDelete={onDelete}
          onNew={onNew}
          prefill={prefill}
        />
      </div>
    )
  }

  const visibles = filtre.trim()
    ? groupes.filter((g) => g.nom.toLowerCase().includes(filtre.trim().toLowerCase()))
    : groupes

  return (
    <div>
      <input
        value={filtre}
        onChange={(e) => setFiltre(e.target.value)}
        placeholder={recherche}
        className="field mb-4 w-full max-w-sm"
      />

      {visibles.length === 0 ? (
        <p className="text-sm text-ink-500">Aucun résultat.</p>
      ) : (
        <div className="card overflow-hidden">
          <TableScroll>
            <table className="w-full min-w-[32rem] text-sm">
              <thead className="border-b border-ink-100 bg-white text-left text-xs font-bold tracking-wide text-ink-500 uppercase">
                <tr>
                  <th className="px-4 py-3">{entiteLabel}</th>
                  <th className="px-4 py-3">Séances</th>
                  <th className="px-4 py-3" />
                </tr>
              </thead>
              <tbody className="divide-y divide-ink-100">
                {visibles.map((groupe) => (
                  <tr
                    key={groupe.cle}
                    onClick={() => setSelection(groupe.cle)}
                    className="cursor-pointer transition-colors hover:bg-ink-50"
                  >
                    <td className="px-4 py-3 font-semibold text-ink-900">
                      <span className="inline-flex items-center gap-1.5">
                        <span aria-hidden="true" className="material-symbols-rounded text-[18px] text-ink-400">
                          chevron_right
                        </span>
                        {groupe.nom}
                      </span>
                    </td>
                    <td className="px-4 py-3 text-ink-600">
                      {groupe.items.length} séance{groupe.items.length > 1 ? 's' : ''}
                    </td>
                    <td className="px-4 py-3 text-right">
                      {onExport && (
                        <button
                          type="button"
                          onClick={(e) => {
                            e.stopPropagation()
                            onExport(groupe.cle, groupe.nom)
                          }}
                          className="btn-secondary px-2.5 py-1 text-xs"
                          title="Exporter l'emploi du temps en PDF"
                        >
                          Exporter PDF
                        </button>
                      )}
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          </TableScroll>
        </div>
      )}
    </div>
  )
}

/* -------------------------------------------------------------------------- */
/* Chevauchements                                                              */
/* -------------------------------------------------------------------------- */

const libelleMotifs = (motifs) =>
  motifs
    .map((motif) => (motif === 'enseignant' ? 'même enseignant' : 'même classe'))
    .join(' et ')

/**
 * Sheet de résolution : les deux séances en présence, côte à côte, et pour
 * chacune l'arbitrage possible — la déplacer (horaire, jour, salle) ou la
 * supprimer. L'alerte seule ne suffisait pas : elle laissait l'administrateur
 * retrouver à la main, dans la grille, lequel des deux cours déplacer.
 */
function ResolutionModal({ conflit, onClose, onEdit, onDelete }) {
  const carte = (creneau, titre) => (
    <div className="card p-3">
      <div className="mb-1 text-xs font-semibold tracking-wide text-ink-500 uppercase">{titre}</div>
      <div className="text-sm font-semibold text-ink-900">{nomDiscipline(creneau)}</div>
      <dl className="mt-2 space-y-1 text-sm text-ink-700">
        <div className="flex justify-between gap-3">
          <dt className="text-ink-500">Classe</dt>
          <dd className="text-right font-medium">{nomClasse(creneau)}</dd>
        </div>
        <div className="flex justify-between gap-3">
          <dt className="text-ink-500">Enseignant</dt>
          <dd className="text-right font-medium">{nomEnseignant(creneau)}</dd>
        </div>
        <div className="flex justify-between gap-3">
          <dt className="text-ink-500">Horaire</dt>
          <dd className="text-right font-medium">{plageAffichee(creneau.heure_debut, creneau.heure_fin)}</dd>
        </div>
        <div className="flex justify-between gap-3">
          <dt className="text-ink-500">Salle</dt>
          <dd className="text-right font-medium">{creneau.salle || '—'}</dd>
        </div>
      </dl>
      <div className="mt-3 flex gap-2">
        <button
          onClick={() => onEdit(creneau)}
          className="btn-secondary flex-1"
        >
          Déplacer
        </button>
        <button
          onClick={() => onDelete(creneau)}
          className="flex-1 rounded-md bg-red-600 py-1.5 text-sm text-white hover:bg-red-700"
        >
          Supprimer
        </button>
      </div>
    </div>
  )

  return (
    <Modal title="Résoudre le chevauchement" onClose={onClose}>
      <p className="mb-4 text-sm text-ink-700">
        {nomJour(conflit.jour)} de {plageAffichee(conflit.heure_debut, conflit.heure_fin)}, ces deux séances se
        superposent ({libelleMotifs(conflit.motifs)}). Déplacez-en une sur une autre période, ou supprimez
        celle qui est en trop.
      </p>
      <div className="space-y-3">
        {carte(conflit.a, 'Séance 1')}
        {carte(conflit.b, 'Séance 2')}
      </div>
    </Modal>
  )
}

function ConflitsTab({ conflits, chargement, onEdit, onDelete }) {
  const [ouvert, setOuvert] = useState(null)

  if (chargement) return <LoadingState />

  if (conflits.length === 0) {
    return (
      <div className="rounded-lg border border-green-200 bg-green-50 px-4 py-3 text-sm text-green-800">
        Aucun chevauchement : chaque enseignant et chaque classe n’a qu’une séance à la fois.
      </div>
    )
  }

  return (
    <div className="space-y-3">
      {conflits.map((conflit, index) => (
        <div
          key={`${conflit.a.id}-${conflit.b.id}`}
          className="rounded-lg border border-amber-200 bg-amber-50 p-4"
        >
          <div className="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
            <div className="min-w-0 text-sm">
              <div className="font-semibold text-amber-900">
                {nomJour(conflit.jour)} · {plageAffichee(conflit.heure_debut, conflit.heure_fin)} ·{' '}
                {libelleMotifs(conflit.motifs)}
              </div>
              <ul className="mt-2 space-y-1 text-amber-900">
                <li>
                  <span className="font-medium">{designation(conflit.a)}</span>{' '}
                  <span className="text-amber-700">
                    ({plageAffichee(conflit.a.heure_debut, conflit.a.heure_fin)}
                    {conflit.a.salle ? ` · ${conflit.a.salle}` : ''})
                  </span>
                </li>
                <li>
                  <span className="font-medium">{designation(conflit.b)}</span>{' '}
                  <span className="text-amber-700">
                    ({plageAffichee(conflit.b.heure_debut, conflit.b.heure_fin)}
                    {conflit.b.salle ? ` · ${conflit.b.salle}` : ''})
                  </span>
                </li>
              </ul>
            </div>
            <button
              onClick={() => setOuvert(index)}
              className="shrink-0 rounded-md bg-amber-600 px-3 py-1.5 text-sm font-medium text-white hover:bg-amber-700"
            >
              Résoudre
            </button>
          </div>
        </div>
      ))}

      {ouvert !== null && conflits[ouvert] && (
        <ResolutionModal
          conflit={conflits[ouvert]}
          onClose={() => setOuvert(null)}
          onEdit={(creneau) => {
            setOuvert(null)
            onEdit(creneau)
          }}
          onDelete={async (creneau) => {
            setOuvert(null)
            await onDelete(creneau)
          }}
        />
      )}
    </div>
  )
}

/* -------------------------------------------------------------------------- */

export default function EmploisPage() {
  const { lancerTache } = useTaches()
  const { code } = useTenant()
  const [tab, setTab] = useState('classes')
  const [creneaux, setCreneaux] = useState([])
  const [conflits, setConflits] = useState([])
  const [chargement, setChargement] = useState(true)
  const [erreur, setErreur] = useState(null)
  const [edition, setEdition] = useState(null) // null = fermé, {} = création
  const [options, setOptions] = useState({ enseignants: [], classes: [], disciplines: [] })
  const periodes = usePeriodes()

  // Troncs communs : un même enseignant assure la même matière, au même horaire
  // exact, pour plusieurs classes. On désigne une classe porteuse (la plus
  // petite par id — arbitraire mais stable) ; les autres affichent « Porté par ».
  const troncCommun = useMemo(() => {
    const groupes = new Map()
    for (const c of creneaux) {
      if (!c.enseignant_id || !c.discipline_id) continue
      const cle = [c.enseignant_id, c.jour, toHeureMinute(c.heure_debut), toHeureMinute(c.heure_fin), c.discipline_id].join('|')
      if (!groupes.has(cle)) groupes.set(cle, [])
      groupes.get(cle).push(c)
    }
    const map = {}
    for (const membres of groupes.values()) {
      const classes = new Set(membres.map((m) => m.classe_id))
      if (classes.size < 2) continue
      const porteur = membres.reduce((a, b) => (a.id <= b.id ? a : b))
      const porteuseClasse = porteur.classe?.nom ?? `Classe #${porteur.classe_id}`
      for (const m of membres) {
        map[m.id] = { effectif: classes.size, porteur: m.id === porteur.id, porteuseClasse }
      }
    }
    return map
  }, [creneaux])

  const charger = useCallback(async () => {
    setChargement(true)
    setErreur(null)
    try {
      // `per_page=500` : tout l'emploi du temps en un seul appel plutôt qu'en
      // pages de 50 enchaînées. Multiplié par les listes déroulantes et les
      // conflits, le paginage séquentiel ouvrait assez de connexions
      // simultanées pour saturer la base (erreurs 500 « Operation not
      // permitted »).
      const [liste, { data }] = await Promise.all([
        fetchAllPages('/emplois?per_page=500'),
        api.get('/emplois/conflits'),
      ])
      setCreneaux(liste)
      setConflits(data.data ?? [])
    } catch {
      setErreur('Impossible de charger les emplois du temps.')
    } finally {
      setChargement(false)
    }
  }, [])

  useEffect(() => {
    charger()
  }, [charger])

  // Les listes déroulantes ne servent qu'à la modale de créneau : on les charge
  // à sa première ouverture, pas au montage. Les tenir hors du pic initial de
  // requêtes évite de saturer les connexions à la base (cf. `charger`).
  const optionsChargees = useRef(false)
  const chargerOptions = useCallback(async () => {
    if (optionsChargees.current) return
    optionsChargees.current = true
    try {
      const [enseignants, classes, disciplines] = await Promise.all([
        fetchAllPages('/personnel?per_page=500'),
        fetchAllPages('/classes?per_page=500'),
        fetchAllPages('/disciplines?per_page=500'),
      ])
      const enOptions = (liste) => liste.map((item) => ({ value: item.id, label: item.nom }))
      setOptions({
        enseignants: enOptions(enseignants),
        classes: enOptions(classes),
        disciplines: enOptions(disciplines),
      })
    } catch {
      optionsChargees.current = false // autoriser une nouvelle tentative
    }
  }, [])

  useEffect(() => {
    if (edition) chargerOptions()
  }, [edition, chargerOptions])

  /** Emploi de temps individuel officiel : fiche de l'enseignant, grille, visa et code PDF417. */
  function exporterIndividuel(enseignantId, nom) {
    lancerTache({
      titre: 'Emploi de temps individuel',
      sousTitre: nom,
      executer: async (maj) => {
        maj(0.1, 'Lecture de l’emploi du temps…')
        // La fiche porte tous les cours de l'enseignant, y compris ceux des
        // matières hors du périmètre de la personne qui exporte.
        const [entete, fiche, grille, { genererEmploiIndividuelPdf }, { codeBarres, referenceDocument }] =
          await Promise.all([
            chargerEntete(),
            api.get(`/personnel/${enseignantId}`),
            api.get('/periodes-cours', { params: { type: 'tout' } }),
            import('../lib/exports/emploi'),
            import('../lib/exports/codebarres'),
          ])
        maj(0.7, 'Mise en page…')
        // L'emploi du temps est toujours celui de l'année en cours, qui commence en septembre.
        const [an, mois] = todayIso().split('-').map(Number)
        const annee = mois >= 9 ? `${an}/${an + 1}` : `${an - 1}/${an}`
        const blob = genererEmploiIndividuelPdf({
          entete,
          enseignant: fiche.data,
          creneaux: fiche.data.emploi_du_temps ?? [],
          periodes: grille.data.data ?? [],
          annee,
          codeBarres: codeBarres(referenceDocument(code, `EMPLOI-${enseignantId}`, annee)),
        })
        telechargerBlob(blob, `emploi-du-temps-${nomFichierSafe(nom)}.pdf`)
        maj(1, 'Terminé')
      },
    })
  }

  const supprimer = useCallback(
    async (creneau) => {
      const confirme = await confirmAction(
        `Supprimer ${designation(creneau)}, ${nomJour(creneau.jour)} de ${plageAffichee(
          creneau.heure_debut,
          creneau.heure_fin,
        )} ?`,
        { confirmText: 'Supprimer' },
      )
      if (!confirme) return
      try {
        await api.delete(`/emplois/${creneau.id}`)
        await charger()
      } catch {
        notify('La suppression a échoué.', { icon: 'error' })
      }
    },
    [charger],
  )

  const onglets = [
    ['classes', 'Par classe'],
    ['enseignants', 'Par enseignant'],
    ['conflits', `Chevauchements${conflits.length ? ` (${conflits.length})` : ''}`],
  ]

  return (
    <div>
      <div className="mb-4 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
        <h1 className="page-title">Emplois du temps</h1>
        <button
          onClick={() => setEdition({})}
          className="btn-primary self-start sm:ml-auto"
        >
          + Nouveau
        </button>
      </div>

      <SpreadsheetActions
        entity="emplois"
        label="emplois du temps"
        hint="Dans le classeur, le jour se choisit en clair (Lundi, Mardi…) et les heures parmi les périodes de l’établissement, configurées dans Configuration."
        onImported={charger}
        renderExport={<MenusExportEmplois creneaux={creneaux} />}
      />

      {conflits.length > 0 && tab !== 'conflits' && (
        <button
          onClick={() => setTab('conflits')}
          className="mb-4 block w-full rounded-md border border-amber-200 bg-amber-50 px-3 py-2 text-left text-sm text-amber-900 hover:bg-amber-100"
        >
          ⚠ {conflits.length} chevauchement{conflits.length > 1 ? 's' : ''} détecté
          {conflits.length > 1 ? 's' : ''} — voir le détail et résoudre.
        </button>
      )}

      <div className="mb-4 flex flex-wrap gap-2">
        {onglets.map(([cle, label]) => (
          <button
            key={cle}
            onClick={() => setTab(cle)}
            className={`${
              tab === cle ? 'btn-primary' : 'btn-secondary'
            }`}
          >
            {label}
          </button>
        ))}
      </div>

      {erreur && <div className="mb-4 rounded-md bg-red-50 px-3 py-2 text-sm text-red-700">{erreur}</div>}

      {chargement && tab !== 'conflits' ? (
        <LoadingState />
      ) : tab === 'classes' ? (
        <GroupedSchedule
          creneaux={creneaux}
          cleGroupe="classe_id"
          nomGroupe={nomClasse}
          detailSeance={nomEnseignant}
          periodes={periodes}
          troncCommun={troncCommun}
          recherche="Rechercher une classe…"
          onEdit={setEdition}
          onDelete={supprimer}
          onNew={setEdition}
          onExport={async (classeId, nom) => {
            try {
              await downloadFile(`/emplois/classe/${classeId}/pdf`, `emploi-du-temps-${nom}.pdf`)
            } catch {
              notify("L'export de l'emploi du temps a échoué.", { icon: 'error' })
            }
          }}
        />
      ) : tab === 'enseignants' ? (
        <GroupedSchedule
          creneaux={creneaux}
          cleGroupe="enseignant_id"
          nomGroupe={nomEnseignant}
          detailSeance={nomClasse}
          periodes={periodes}
          troncCommun={troncCommun}
          recherche="Rechercher un enseignant…"
          entiteLabel="Enseignant"
          onEdit={setEdition}
          onDelete={supprimer}
          onNew={setEdition}
          onExport={exporterIndividuel}
        />
      ) : (
        <ConflitsTab
          conflits={conflits}
          chargement={chargement}
          onEdit={setEdition}
          onDelete={supprimer}
        />
      )}

      {edition && (
        <CreneauModal
          creneau={edition}
          periodes={periodes}
          options={options}
          onClose={() => setEdition(null)}
          onSaved={() => {
            setEdition(null)
            charger()
          }}
        />
      )}
    </div>
  )
}
