import TableScroll from '../components/TableScroll'
import SelectField from '../components/SelectField'
import { useCallback, useEffect, useState } from 'react'
import { useSearchParams } from 'react-router-dom'
import { useAuth } from '../context/AuthContext'
import LoadingState from '../components/LoadingState'
import ClesApiManager from '../components/ClesApiManager'
import FonctionsPersonnel from '../components/FonctionsPersonnel'
import ResourceTable from '../components/ResourceTable'
import SearchSelect from '../components/SearchSelect'
import { aAccesTotal } from '../lib/acces'
import api from '../lib/api'
import { rafraichirEntete } from '../lib/exports/entete'
import fetchAllPages from '../lib/fetchAllPages'
import { confirmAction, notify } from '../lib/swal'
import { definirDureePeriode, definirPauses, dureePeriodeMinutes } from '../lib/grilleHoraire'
import { JOURS, finApresPeriodes, nomJour, nombrePeriodesEntre, toHeureAffichee, toHeureMinute } from './EmploisPage'
import AccreditationsPage from './AccreditationsPage'
import FeriesPage from './FeriesPage'
import JournalAuditPage from './JournalAuditPage'
import SanctionsPage from './SanctionsPage'
import UtilisateursPage from './UtilisateursPage'

/** Messages de validation Laravel aplatis en une phrase. */
function messageErreur(error, defaut) {
  const erreurs = error.response?.data?.errors
  return erreurs ? Object.values(erreurs).flat().join(' ') : defaut
}

const CARTE = 'card p-4 sm:p-6'

function ReseauxBorne() {
  const [reseaux, setReseaux] = useState(() =>
    Array.from({ length: 5 }, () => ({ ssid: '', mot_de_passe: '', mot_de_passe_configure: false })),
  )
  const [loading, setLoading] = useState(true)
  const [saving, setSaving] = useState(false)

  useEffect(() => {
    api.get('/parametres/reseaux-borne').then(({ data }) => {
      setReseaux(
        data.reseaux.map((reseau) => ({
          ...reseau,
          mot_de_passe: '',
        })),
      )
      setLoading(false)
    }).catch((error) => {
      notify(messageErreur(error, 'Impossible de charger les réseaux WiFi.'), { icon: 'error' })
      setLoading(false)
    })
  }, [])

  function modifier(index, champ, valeur) {
    setReseaux((actuels) =>
      actuels.map((reseau, i) => (i === index ? { ...reseau, [champ]: valeur } : reseau)),
    )
  }

  async function enregistrer(e) {
    e.preventDefault()
    setSaving(true)
    try {
      const { data } = await api.put('/parametres/reseaux-borne', {
        reseaux: reseaux.map(({ ssid, mot_de_passe }) => ({ ssid, mot_de_passe })),
      })
      setReseaux(data.reseaux.map((reseau) => ({ ...reseau, mot_de_passe: '' })))
      notify('Réseaux des bornes enregistrés. Les boîtiers les récupéreront à leur prochaine synchronisation.', {
        icon: 'success',
      })
    } catch (error) {
      notify(messageErreur(error, "L'enregistrement des réseaux a échoué."), { icon: 'error' })
    } finally {
      setSaving(false)
    }
  }

  if (loading) return <LoadingState />

  return (
    <form onSubmit={enregistrer} className={`max-w-3xl ${CARTE}`}>
      <h2 className="text-sm font-medium text-ink-900">Réseaux WiFi des bornes</h2>
      <p className="mt-1 mb-4 text-sm text-ink-500">
        Cette liste est commune aux bornes de l’établissement. Un boîtier connecté à Internet la vérifie
        périodiquement et actualise sa configuration. Les mots de passe sont chiffrés sur le serveur et ne sont
        jamais relus dans cet écran.
      </p>
      <div className="space-y-3">
        {reseaux.map((reseau, index) => (
          <div key={index} className="grid gap-3 rounded-xl border border-ink-100 p-3 sm:grid-cols-2">
            <label className="block text-sm">
              <span className="field-label">Réseau WiFi {index + 1}</span>
              <input
                type="text"
                maxLength={31}
                value={reseau.ssid}
                onChange={(e) => modifier(index, 'ssid', e.target.value)}
                placeholder="laisser vide pour supprimer ce réseau"
                className="field w-full"
              />
            </label>
            <label className="block text-sm">
              <span className="field-label">Mot de passe WiFi {index + 1}</span>
              <input
                type="password"
                maxLength={64}
                value={reseau.mot_de_passe}
                onChange={(e) => modifier(index, 'mot_de_passe', e.target.value)}
                placeholder={
                  reseau.mot_de_passe_configure && reseau.ssid
                    ? 'laisser vide pour conserver le mot de passe'
                    : '8 à 64 caractères'
                }
                className="field w-full"
              />
            </label>
          </div>
        ))}
      </div>
      <p className="my-4 text-xs text-ink-500">
        Laisser le mot de passe vide conserve le secret actuel si le SSID ne change pas. Un nouveau SSID nécessite
        son mot de passe. Au moins un réseau doit rester configuré.
      </p>
      <button type="submit" disabled={saving} className="btn-primary">
        {saving ? 'Enregistrement…' : 'Enregistrer les réseaux'}
      </button>
    </form>
  )
}

/* -------------------------------------------------------------------------- */
/* Horaires du personnel administratif                                         */
/* -------------------------------------------------------------------------- */

function HorairesAdministratifs() {
  const [jours, setJours] = useState([1, 2, 3, 4, 5])
  const [heureDebut, setHeureDebut] = useState('07:30')
  const [heureFin, setHeureFin] = useState('15:30')
  const [loading, setLoading] = useState(true)
  const [saving, setSaving] = useState(false)

  useEffect(() => {
    api.get('/parametres/horaires-administratifs').then(({ data }) => {
      setJours(data.jours)
      setHeureDebut(data.heure_debut)
      setHeureFin(data.heure_fin)
      setLoading(false)
    })
  }, [])

  function toggleJour(jour) {
    setJours((actuels) => (actuels.includes(jour) ? actuels.filter((j) => j !== jour) : [...actuels, jour].sort()))
  }

  async function save(e) {
    e.preventDefault()
    setSaving(true)
    try {
      await api.put('/parametres/horaires-administratifs', { jours, heure_debut: heureDebut, heure_fin: heureFin })
      notify('Horaires du personnel administratif enregistrés.', { icon: 'success' })
    } catch (error) {
      notify(messageErreur(error, "L'enregistrement a échoué."), { icon: 'error' })
    } finally {
      setSaving(false)
    }
  }

  if (loading) return <LoadingState />

  return (
    <form onSubmit={save} className={`max-w-2xl ${CARTE}`}>
      <h2 className="text-sm font-medium text-ink-900">Horaires du personnel administratif</h2>
      <p className="mt-1 mb-4 text-sm text-ink-500">
        Le personnel de la section « Administration » n’est pas évalué selon un emploi du temps : il est attendu
        chaque jour coché ci-dessous, sur la plage horaire indiquée. Présences, absences, retards et départs
        anticipés sont calculés à partir de ces valeurs. Un emploi du temps spécial, s’il existe, prime sur ces
        horaires.
      </p>

      <fieldset className="mb-4">
        <legend className="mb-2 text-sm text-ink-700">Jours de présence</legend>
        <div className="flex flex-wrap gap-x-4 gap-y-2">
          {JOURS.map((jour) => (
            <label key={jour.value} className="flex items-center gap-2 text-sm text-ink-700">
              <input type="checkbox" checked={jours.includes(jour.value)} onChange={() => toggleJour(jour.value)} />
              {jour.label}
            </label>
          ))}
        </div>
      </fieldset>

      <div className="mb-4 flex flex-wrap gap-4">
        <label className="text-sm">
          <span className="mb-1 block text-ink-700">Début de journée</span>
          <input
            type="time"
            required
            value={heureDebut}
            onChange={(e) => setHeureDebut(e.target.value)}
            className="field py-2"
          />
        </label>
        <label className="text-sm">
          <span className="mb-1 block text-ink-700">Fin de journée</span>
          <input
            type="time"
            required
            value={heureFin}
            onChange={(e) => setHeureFin(e.target.value)}
            className="field py-2"
          />
        </label>
      </div>

      <button
        type="submit"
        disabled={saving || jours.length === 0}
        className="btn-primary"
      >
        {saving ? 'Enregistrement…' : 'Enregistrer'}
      </button>
    </form>
  )
}

/* -------------------------------------------------------------------------- */
/* Périodes de cours                                                           */
/* -------------------------------------------------------------------------- */

const PERIODE_VIDE = { ordre: '', libelle: '', heure_debut: '', heure_fin: '' }

/**
 * Durée d'une période, en minutes. Toutes les grilles ne découpent pas
 * l'heure de la même façon (40, 45, 50, 55 minutes selon l'établissement) :
 * cette valeur décide de l'heure de fin déduite d'un nombre de périodes — ici
 * comme à la saisie d'un emploi du temps, web et mobile — et du décompte des
 * périodes d'une plage dans les bilans d'assiduité.
 *
 * [onChange] prévient le formulaire voisin : sa colonne « Fin » se recalcule
 * tout de suite, sans recharger la page.
 */
function DureePeriode({ onChange }) {
  const [minutes, setMinutes] = useState(dureePeriodeMinutes())
  const [bornes, setBornes] = useState({ min: 5, max: 240 })
  const [loading, setLoading] = useState(true)
  const [saving, setSaving] = useState(false)

  useEffect(() => {
    api
      .get('/parametres/grille-horaire')
      .then(({ data }) => {
        definirDureePeriode(data.duree_periode_minutes)
        setMinutes(data.duree_periode_minutes)
        setBornes({ min: data.duree_periode_min ?? 5, max: data.duree_periode_max ?? 240 })
      })
      .finally(() => setLoading(false))
  }, [])

  async function enregistrer(e) {
    e.preventDefault()
    setSaving(true)
    try {
      const { data } = await api.put('/parametres/grille-horaire', { duree_periode_minutes: Number(minutes) })
      definirDureePeriode(data.duree_periode_minutes)
      setMinutes(data.duree_periode_minutes)
      onChange?.(data.duree_periode_minutes)
      notify('Durée d’une période enregistrée.', { icon: 'success' })
    } catch (error) {
      notify(messageErreur(error, "L'enregistrement a échoué."), { icon: 'error' })
    } finally {
      setSaving(false)
    }
  }

  if (loading) return <LoadingState />

  return (
    <form onSubmit={enregistrer} className={`mb-4 ${CARTE}`}>
      <h2 className="text-sm font-medium text-ink-900">Durée d’une période</h2>
      <p className="mt-1 mb-4 text-sm text-ink-500">
        La durée d’une période de cours, en minutes. Elle sert à déduire l’heure de fin d’un créneau de son heure de
        début et de son nombre de périodes, et à compter les périodes d’une plage dans les bilans d’assiduité. La
        changer ne modifie aucun créneau déjà saisi : leurs horaires restent les mêmes, c’est leur décompte en
        périodes qui suit la nouvelle valeur.
      </p>

      <div className="flex flex-wrap items-end gap-3">
        <label className="text-sm">
          <span className="mb-1 block text-ink-700">Minutes</span>
          <input
            type="number"
            min={bornes.min}
            max={bornes.max}
            required
            value={minutes}
            onChange={(e) => setMinutes(e.target.value)}
            className="field w-24 py-2"
          />
        </label>
        <button type="submit" disabled={saving} className="btn-primary">
          {saving ? 'Enregistrement…' : 'Enregistrer'}
        </button>
      </div>
    </form>
  )
}

/**
 * Grille horaire de l'établissement. Ce sont ces périodes — et elles seules —
 * qui alimentent la liste déroulante « Période de cours » à la saisie d'un
 * créneau, côté web comme côté mobile.
 */
function PeriodesCours() {
  const [periodes, setPeriodes] = useState([])
  const [loading, setLoading] = useState(true)
  const [form, setForm] = useState(PERIODE_VIDE)
  const [nbPeriodes, setNbPeriodes] = useState(1)
  const [edition, setEdition] = useState(null) // id en cours de modification
  const [saving, setSaving] = useState(false)

  const charger = useCallback(async () => {
    setLoading(true)
    try {
      const { data } = await api.get('/periodes-cours')
      setPeriodes(data.data ?? [])
    } finally {
      setLoading(false)
    }
  }, [])

  useEffect(() => {
    charger()
  }, [charger])

  function reinitialiser() {
    setForm(PERIODE_VIDE)
    setNbPeriodes(1)
    setEdition(null)
  }

  function modifier(periode) {
    setEdition(periode.id)
    const heureDebut = toHeureMinute(periode.heure_debut)
    const heureFin = toHeureMinute(periode.heure_fin)
    setNbPeriodes(nombrePeriodesEntre(heureDebut, heureFin))
    setForm({
      ordre: periode.ordre,
      libelle: periode.libelle ?? '',
      heure_debut: heureDebut,
      heure_fin: heureFin,
    })
  }

  /** Début ou nombre de périodes changé : la fin se recalcule, jamais saisie à la main. */
  function definirDebut(heureDebut) {
    setForm((f) => ({ ...f, heure_debut: heureDebut, heure_fin: finApresPeriodes(heureDebut, nbPeriodes) }))
  }

  function definirNbPeriodes(valeur) {
    setNbPeriodes(valeur)
    setForm((f) => ({ ...f, heure_fin: finApresPeriodes(f.heure_debut, valeur) }))
  }

  async function enregistrer(e) {
    e.preventDefault()
    setSaving(true)
    try {
      if (edition) {
        await api.put(`/periodes-cours/${edition}`, form)
      } else {
        await api.post('/periodes-cours', form)
      }
      reinitialiser()
      await charger()
    } catch (error) {
      notify(messageErreur(error, "L'enregistrement a échoué."), { icon: 'error' })
    } finally {
      setSaving(false)
    }
  }

  async function supprimer(periode) {
    const libelle = periode.libelle_complet ?? toHeureAffichee(periode.heure_debut)
    if (!(await confirmAction(`Supprimer la période ${libelle} ?`, { confirmText: 'Supprimer' }))) return
    try {
      await api.delete(`/periodes-cours/${periode.id}`)
      await charger()
    } catch (error) {
      // L'API refuse de supprimer une période encore portée par des créneaux,
      // et dit combien : le message est plus utile que « échec ».
      notify(messageErreur(error, 'La suppression a échoué.'), { icon: 'error' })
    }
  }

  return (
    <>
    <DureePeriode onChange={() => setForm((f) => ({ ...f, heure_fin: finApresPeriodes(f.heure_debut, nbPeriodes) }))} />
    <div className={CARTE}>
      <h2 className="text-sm font-medium text-ink-900">Périodes de cours</h2>
      <p className="mt-1 mb-4 text-sm text-ink-500">
        La grille horaire de l’établissement. Chaque période est un couple début/fin : c’est cette liste qui est
        proposée à la saisie d’un emploi du temps. Les pauses (récréation, midi) se saisissent dans l’onglet voisin :
        ce ne sont pas des périodes.
      </p>

      {loading ? (
        <LoadingState />
      ) : (
        <TableScroll className="mb-4">
          <table className="w-full min-w-[32rem] text-sm">
            <thead>
              <tr className="border-b border-ink-100 text-left text-xs tracking-wide text-ink-500 uppercase">
                <th className="py-2 pr-3">Ordre</th>
                <th className="py-2 pr-3">Libellé</th>
                <th className="py-2 pr-3">Début</th>
                <th className="py-2 pr-3">Fin</th>
                <th className="py-2" />
              </tr>
            </thead>
            <tbody>
              {periodes.length === 0 ? (
                <tr>
                  <td colSpan={5} className="py-3 text-sm text-ink-500">
                    Aucune période configurée. Ajoutez-en ci-dessous.
                  </td>
                </tr>
              ) : (
                periodes.map((periode) => (
                  <tr key={periode.id} className="border-b border-ink-50">
                    <td className="py-2 pr-3 text-ink-700">{periode.ordre}</td>
                    <td className="py-2 pr-3 text-ink-900">{periode.libelle || '—'}</td>
                    <td className="py-2 pr-3 text-ink-700">{toHeureAffichee(periode.heure_debut)}</td>
                    <td className="py-2 pr-3 text-ink-700">{toHeureAffichee(periode.heure_fin)}</td>
                    <td className="py-2 text-right whitespace-nowrap">
                      <button onClick={() => modifier(periode)} className="mr-3 text-ink-500 hover:text-ink-900">
                        Éditer
                      </button>
                      <button onClick={() => supprimer(periode)} className="text-red-500 hover:text-red-700">
                        Suppr.
                      </button>
                    </td>
                  </tr>
                ))
              )}
            </tbody>
          </table>
        </TableScroll>
      )}

      <form onSubmit={enregistrer} className="flex flex-wrap items-end gap-3 border-t border-ink-100 pt-4">
        <label className="text-sm">
          <span className="mb-1 block text-ink-700">Ordre</span>
          <input
            type="number"
            min="1"
            max="99"
            required
            value={form.ordre}
            onChange={(e) => setForm((f) => ({ ...f, ordre: e.target.value }))}
            className="field w-20 py-2"
          />
        </label>
        <label className="text-sm">
          <span className="mb-1 block text-ink-700">Libellé</span>
          <input
            placeholder="P1, P2…"
            value={form.libelle}
            onChange={(e) => setForm((f) => ({ ...f, libelle: e.target.value }))}
            className="field w-40 py-2"
          />
        </label>
        <label className="text-sm">
          <span className="mb-1 block text-ink-700">Début</span>
          <input
            type="time"
            required
            value={form.heure_debut}
            onChange={(e) => definirDebut(e.target.value)}
            className="field py-2"
          />
        </label>
        <label className="text-sm">
          <span className="mb-1 block text-ink-700">Nombre de périodes</span>
          <input
            type="number"
            min="1"
            required
            value={nbPeriodes}
            onChange={(e) => definirNbPeriodes(e.target.value)}
            className="field w-24 py-2"
          />
        </label>
        <label className="text-sm">
          <span className="mb-1 block text-ink-700">Fin</span>
          <input type="time" readOnly disabled value={form.heure_fin} className="field py-2 opacity-70" />
        </label>
        <button
          type="submit"
          disabled={saving || !form.heure_debut}
          className="btn-primary"
        >
          {edition ? 'Modifier' : 'Ajouter'}
        </button>
        {edition && (
          <button type="button" onClick={reinitialiser} className="btn-ghost">
            Annuler
          </button>
        )}
      </form>
    </div>
    </>
  )
}

/* -------------------------------------------------------------------------- */
/* Pauses                                                                      */
/* -------------------------------------------------------------------------- */

const PAUSE_VIDE = { libelle: '', heure_debut: '', heure_fin: '' }

/**
 * Pauses de la journée : récréation, pause de midi. Ce ne sont pas des
 * périodes — elles ne se proposent pas à la saisie d'un créneau, un créneau
 * les enjambe sans qu'elles comptent pour une période, et une absence ne les
 * fait pas rattraper (voir `App\Services\GrilleHoraire` côté serveur).
 */
function Pauses() {
  const [pauses, setPauses] = useState([])
  const [loading, setLoading] = useState(true)
  const [form, setForm] = useState(PAUSE_VIDE)
  const [edition, setEdition] = useState(null)
  const [saving, setSaving] = useState(false)

  const charger = useCallback(async () => {
    setLoading(true)
    try {
      const { data } = await api.get('/periodes-cours', { params: { type: 'pause' } })
      const liste = data.data ?? []
      setPauses(liste)
      // Les calculs d'heure de fin lisent cette grille : elle suit la saisie
      // sans attendre un rechargement de la page.
      definirPauses(liste)
    } finally {
      setLoading(false)
    }
  }, [])

  useEffect(() => {
    charger()
  }, [charger])

  function reinitialiser() {
    setForm(PAUSE_VIDE)
    setEdition(null)
  }

  function modifier(pause) {
    setEdition(pause.id)
    setForm({
      libelle: pause.libelle ?? '',
      heure_debut: toHeureMinute(pause.heure_debut),
      heure_fin: toHeureMinute(pause.heure_fin),
    })
  }

  async function enregistrer(e) {
    e.preventDefault()
    setSaving(true)
    try {
      const corps = { ...form, est_pause: true }
      if (edition) {
        await api.put(`/periodes-cours/${edition}`, corps)
      } else {
        await api.post('/periodes-cours', corps)
      }
      reinitialiser()
      await charger()
    } catch (error) {
      notify(messageErreur(error, "L'enregistrement a échoué."), { icon: 'error' })
    } finally {
      setSaving(false)
    }
  }

  async function supprimer(pause) {
    const libelle = pause.libelle || toHeureAffichee(pause.heure_debut)
    if (!(await confirmAction(`Supprimer la pause ${libelle} ?`, { confirmText: 'Supprimer' }))) return
    try {
      await api.delete(`/periodes-cours/${pause.id}`)
      await charger()
    } catch (error) {
      notify(messageErreur(error, 'La suppression a échoué.'), { icon: 'error' })
    }
  }

  return (
    <div className={CARTE}>
      <h2 className="text-sm font-medium text-ink-900">Pauses</h2>
      <p className="mt-1 mb-4 text-sm text-ink-500">
        Récréation, pause de midi… Une pause n’est pas une période : un créneau qui l’enjambe dure plus longtemps sans
        compter une période de plus, et elle ne se rattrape pas.
      </p>

      {loading ? (
        <LoadingState />
      ) : (
        <TableScroll className="mb-4">
          <table className="w-full min-w-[28rem] text-sm">
            <thead>
              <tr className="border-b border-ink-100 text-left text-xs tracking-wide text-ink-500 uppercase">
                <th className="py-2 pr-3">Libellé</th>
                <th className="py-2 pr-3">Début</th>
                <th className="py-2 pr-3">Fin</th>
                <th className="py-2" />
              </tr>
            </thead>
            <tbody>
              {pauses.length === 0 ? (
                <tr>
                  <td colSpan={4} className="py-3 text-sm text-ink-500">
                    Aucune pause configurée. Ajoutez-en ci-dessous.
                  </td>
                </tr>
              ) : (
                pauses.map((pause) => (
                  <tr key={pause.id} className="border-b border-ink-50">
                    <td className="py-2 pr-3 text-ink-900">{pause.libelle || '—'}</td>
                    <td className="py-2 pr-3 text-ink-700">{toHeureAffichee(pause.heure_debut)}</td>
                    <td className="py-2 pr-3 text-ink-700">{toHeureAffichee(pause.heure_fin)}</td>
                    <td className="py-2 text-right whitespace-nowrap">
                      <button onClick={() => modifier(pause)} className="mr-3 text-ink-500 hover:text-ink-900">
                        Éditer
                      </button>
                      <button onClick={() => supprimer(pause)} className="text-red-500 hover:text-red-700">
                        Suppr.
                      </button>
                    </td>
                  </tr>
                ))
              )}
            </tbody>
          </table>
        </TableScroll>
      )}

      <form onSubmit={enregistrer} className="flex flex-wrap items-end gap-3 border-t border-ink-100 pt-4">
        <label className="text-sm">
          <span className="mb-1 block text-ink-700">Libellé</span>
          <input
            placeholder="Récréation, Pause de midi…"
            value={form.libelle}
            onChange={(e) => setForm((f) => ({ ...f, libelle: e.target.value }))}
            className="field w-48 py-2"
          />
        </label>
        <label className="text-sm">
          <span className="mb-1 block text-ink-700">Début</span>
          <input
            type="time"
            required
            value={form.heure_debut}
            onChange={(e) => setForm((f) => ({ ...f, heure_debut: e.target.value }))}
            className="field py-2"
          />
        </label>
        <label className="text-sm">
          <span className="mb-1 block text-ink-700">Fin</span>
          <input
            type="time"
            required
            value={form.heure_fin}
            onChange={(e) => setForm((f) => ({ ...f, heure_fin: e.target.value }))}
            className="field py-2"
          />
        </label>
        <button type="submit" disabled={saving || !form.heure_debut || !form.heure_fin} className="btn-primary">
          {edition ? 'Modifier' : 'Ajouter'}
        </button>
        {edition && (
          <button type="button" onClick={reinitialiser} className="btn-ghost">
            Annuler
          </button>
        )}
      </form>
    </div>
  )
}

/* -------------------------------------------------------------------------- */
/* Emplois du temps spéciaux                                                   */
/* -------------------------------------------------------------------------- */

const PLAGE_VIDE = { enseignant_id: '', jour: '', heure_debut: '', heure_fin: '' }

/**
 * Emplois du temps spéciaux : un membre du personnel dont l'activité à l'école
 * est générale — elle ne se découpe pas en cours — est attendu sur une plage
 * par jour. Son assiduité se calcule sur cette plage, et sa fiche ne porte
 * aucune période à rattraper. L'attribution est libre : n'importe quel membre
 * du personnel peut en recevoir un, et en avoir un suffit à y être soumis.
 */
function EmploisSpeciaux() {
  const [plages, setPlages] = useState([])
  const [personnel, setPersonnel] = useState([])
  const [loading, setLoading] = useState(true)
  const [form, setForm] = useState(PLAGE_VIDE)
  const [nbPeriodes, setNbPeriodes] = useState(1)
  const [edition, setEdition] = useState(null)
  const [saving, setSaving] = useState(false)

  const charger = useCallback(async () => {
    setLoading(true)
    try {
      setPlages(await fetchAllPages('/emplois-speciaux'))
    } finally {
      setLoading(false)
    }
  }, [])

  useEffect(() => {
    charger()
    fetchAllPages('/personnel?per_page=500').then((liste) =>
      setPersonnel(liste.map((item) => ({ value: item.id, label: item.nom }))),
    )
  }, [charger])

  function reinitialiser() {
    setForm(PLAGE_VIDE)
    setNbPeriodes(1)
    setEdition(null)
  }

  function modifier(plage) {
    setEdition(plage.id)
    const heureDebut = toHeureMinute(plage.heure_debut)
    const heureFin = toHeureMinute(plage.heure_fin)
    setNbPeriodes(nombrePeriodesEntre(heureDebut, heureFin))
    setForm({
      enseignant_id: plage.enseignant_id,
      jour: plage.jour,
      heure_debut: heureDebut,
      heure_fin: heureFin,
    })
  }

  /** Début ou nombre de périodes changé : la fin se recalcule, jamais saisie à la main. */
  function definirDebut(heureDebut) {
    setForm((f) => ({ ...f, heure_debut: heureDebut, heure_fin: finApresPeriodes(heureDebut, nbPeriodes) }))
  }

  function definirNbPeriodes(valeur) {
    setNbPeriodes(valeur)
    setForm((f) => ({ ...f, heure_fin: finApresPeriodes(f.heure_debut, valeur) }))
  }

  async function enregistrer(e) {
    e.preventDefault()
    setSaving(true)
    try {
      if (edition) {
        await api.put(`/emplois-speciaux/${edition}`, form)
      } else {
        await api.post('/emplois-speciaux', form)
      }
      reinitialiser()
      await charger()
    } catch (error) {
      notify(messageErreur(error, "L'enregistrement a échoué."), { icon: 'error' })
    } finally {
      setSaving(false)
    }
  }

  async function supprimer(plage) {
    const qui = plage.enseignant?.nom ?? `#${plage.enseignant_id}`
    if (!(await confirmAction(`Supprimer la plage du ${nomJour(plage.jour).toLowerCase()} de ${qui} ?`, { confirmText: 'Supprimer' })))
      return
    await api.delete(`/emplois-speciaux/${plage.id}`)
    await charger()
  }

  // Une personne, ses jours : la même lecture que sur sa fiche d'assiduité.
  const parPersonne = new Map()
  for (const plage of plages) {
    const cle = String(plage.enseignant_id)
    if (!parPersonne.has(cle)) {
      parPersonne.set(cle, { nom: plage.enseignant?.nom ?? `Personnel #${plage.enseignant_id}`, plages: [] })
    }
    parPersonne.get(cle).plages.push(plage)
  }
  const groupes = [...parPersonne.values()].sort((a, b) => a.nom.localeCompare(b.nom, 'fr'))

  return (
    <div className={CARTE}>
      <h2 className="text-sm font-medium text-ink-900">Emplois du temps spéciaux</h2>
      <p className="mt-1 mb-4 text-sm text-ink-500">
        Pour un membre du personnel dont l’activité à l’école est générale et ne se découpe pas en cours. Il est
        attendu, chaque jour déclaré, entre l’heure de début et l’heure de fin indiquées — c’est sur cette base que
        son assiduité est calculée, et sa fiche ne porte aucune période de cours à rattraper. Une seule plage par
        jour et par personne.
      </p>

      {loading ? (
        <LoadingState />
      ) : groupes.length === 0 ? (
        <p className="mb-4 text-sm text-ink-500">Aucun emploi du temps spécial.</p>
      ) : (
        <div className="mb-4 space-y-3">
          {groupes.map((groupe) => (
            <div key={groupe.nom} className="card">
              <div className="border-b border-ink-100 px-3 py-2 text-sm font-semibold text-ink-900">{groupe.nom}</div>
              {groupe.plages
                .slice()
                .sort((a, b) => a.jour - b.jour)
                .map((plage) => (
                  <div
                    key={plage.id}
                    className="flex items-center justify-between gap-3 border-t border-ink-50 px-3 py-2 text-sm first:border-t-0"
                  >
                    <span className="text-ink-700">
                      {nomJour(plage.jour)} · {toHeureAffichee(plage.heure_debut)}–
                      {toHeureAffichee(plage.heure_fin)}
                    </span>
                    <span className="shrink-0 whitespace-nowrap">
                      <button onClick={() => modifier(plage)} className="mr-3 text-ink-500 hover:text-ink-900">
                        Éditer
                      </button>
                      <button onClick={() => supprimer(plage)} className="text-red-500 hover:text-red-700">
                        Suppr.
                      </button>
                    </span>
                  </div>
                ))}
            </div>
          ))}
        </div>
      )}

      <form onSubmit={enregistrer} className="flex flex-wrap items-end gap-3 border-t border-ink-100 pt-4">
        <label className="min-w-[14rem] flex-1 text-sm">
          <span className="mb-1 block text-ink-700">Membre du personnel</span>
          <SearchSelect
            id="special-enseignant"
            required
            options={personnel}
            value={form.enseignant_id}
            onChange={(value) => setForm((f) => ({ ...f, enseignant_id: value }))}
          />
        </label>
        <label className="min-w-[10rem] text-sm">
          <span className="mb-1 block text-ink-700">Jour</span>
          <SearchSelect
            id="special-jour"
            required
            options={JOURS}
            value={form.jour}
            onChange={(value) => setForm((f) => ({ ...f, jour: value }))}
          />
        </label>
        <label className="text-sm">
          <span className="mb-1 block text-ink-700">Début</span>
          <input
            type="time"
            required
            value={form.heure_debut}
            onChange={(e) => definirDebut(e.target.value)}
            className="field py-2"
          />
        </label>
        <label className="text-sm">
          <span className="mb-1 block text-ink-700">Nombre de périodes</span>
          <input
            type="number"
            min="1"
            required
            value={nbPeriodes}
            onChange={(e) => definirNbPeriodes(e.target.value)}
            className="field w-24 py-2"
          />
        </label>
        <label className="text-sm">
          <span className="mb-1 block text-ink-700">Fin</span>
          <input type="time" readOnly disabled value={form.heure_fin} className="field py-2 opacity-70" />
        </label>
        <button
          type="submit"
          disabled={saving || !form.enseignant_id || !form.jour || !form.heure_debut}
          className="btn-primary"
        >
          {edition ? 'Modifier' : 'Ajouter'}
        </button>
        {edition && (
          <button type="button" onClick={reinitialiser} className="btn-ghost">
            Annuler
          </button>
        )}
      </form>
    </div>
  )
}

/* -------------------------------------------------------------------------- */
/* En-tête officiel des documents                                              */
/* -------------------------------------------------------------------------- */

/** Champs de l'en-tête, colonne par colonne, dans l'ordre d'impression. */
const ENTETE_FRANCAIS = [
  ['republique', 'République'],
  ['devise', 'Devise'],
  ['ministere', 'Ministère de tutelle'],
  ['delegation', 'Délégation'],
  ['etablissement', 'Établissement'],
]

const ENTETE_ANGLAIS = [
  ['republique_en', 'Republic'],
  ['devise_en', 'Motto'],
  ['ministere_en', 'Ministry'],
  ['delegation_en', 'Delegation'],
  ['etablissement_en', 'School'],
]

const ENTETE_VIDE = Object.fromEntries(
  [...ENTETE_FRANCAIS, ...ENTETE_ANGLAIS, ['contact', ''], ['signataire', ''], ['chef_etablissement', '']].map(([cle]) => [cle, '']),
)

/** Intitulé d'une ligne venue des champs nommés, pour la repérer dans la liste. */
const LIBELLES_LIGNE = Object.fromEntries([...ENTETE_FRANCAIS, ...ENTETE_ANGLAIS])

const COLONNES_ENTETE = [
  ['gauche', 'Colonne française'],
  ['droite', 'Colonne anglaise'],
]

/**
 * Bandeau officiel repris en haut des documents exportés (journaux, bilans,
 * fiches). Il était écrit en dur dans les vues PDF du serveur : le nom d'un
 * établissement s'imprimait donc sur les documents de tous les autres.
 *
 * Une ligne laissée vide n'est pas imprimée — un établissement qui ne dépend
 * d'aucune délégation régionale n'a pas à inventer la mention.
 */
function EnteteEtablissement() {
  const [valeurs, setValeurs] = useState(ENTETE_VIDE)
  const [loading, setLoading] = useState(true)
  const [saving, setSaving] = useState(false)
  // Le logo ne se saisit pas comme une ligne de texte : il s'envoie seul, et
  // prend effet sans attendre l'enregistrement du reste de l'en-tête.
  const [logoUrl, setLogoUrl] = useState(null)
  const [logoEnCours, setLogoEnCours] = useState(false)
  // Chaque colonne est une liste ordonnée : c'est elle qui décide de ce qui
  // s'imprime et dans quel ordre. Une ligne garde sa `cle` quand elle vient
  // d'un champ nommé (République, Ministère…), pour rester écrivable par les
  // clients plus anciens.
  const [lignes, setLignes] = useState({ gauche: [], droite: [] })

  useEffect(() => {
    api.get('/parametres/entete-etablissement').then(({ data }) => {
      setValeurs({ ...ENTETE_VIDE, ...data })
      setLignes({ gauche: data.lignes?.gauche ?? [], droite: data.lignes?.droite ?? [] })
      setLogoUrl(data.logo_url ?? null)
      setLoading(false)
    })
  }, [])

  function modifierLigne(colonne, index, texte) {
    setLignes((actuelles) => ({
      ...actuelles,
      [colonne]: actuelles[colonne].map((ligne, i) => (i === index ? { ...ligne, texte } : ligne)),
    }))
  }

  function ajouterLigne(colonne) {
    setLignes((actuelles) => ({ ...actuelles, [colonne]: [...actuelles[colonne], { cle: null, texte: '' }] }))
  }

  function retirerLigne(colonne, index) {
    setLignes((actuelles) => ({
      ...actuelles,
      [colonne]: actuelles[colonne].filter((_, i) => i !== index),
    }))
  }

  /** Déplace une ligne d'un cran : c'est l'ordre de la liste qui est imprimé. */
  function deplacerLigne(colonne, index, pas) {
    const cible = index + pas
    setLignes((actuelles) => {
      const liste = [...actuelles[colonne]]
      if (cible < 0 || cible >= liste.length) return actuelles
      ;[liste[index], liste[cible]] = [liste[cible], liste[index]]
      return { ...actuelles, [colonne]: liste }
    })
  }

  async function envoyerLogo(fichier) {
    if (!fichier) return
    setLogoEnCours(true)
    try {
      const corps = new FormData()
      corps.append('logo', fichier)
      const { data } = await api.post('/parametres/entete-etablissement/logo', corps)
      setLogoUrl(data.logo_url ?? null)
      notify('Logo enregistré.', { icon: 'success' })
    } catch (error) {
      notify(messageErreur(error, "L'envoi du logo a échoué."), { icon: 'error' })
    } finally {
      setLogoEnCours(false)
    }
  }

  async function retirerLogo() {
    if (!(await confirmAction('Retirer le logo des documents ?', { confirmText: 'Retirer' }))) return
    setLogoEnCours(true)
    try {
      await api.delete('/parametres/entete-etablissement/logo')
      setLogoUrl(null)
    } catch (error) {
      notify(messageErreur(error, 'La suppression a échoué.'), { icon: 'error' })
    } finally {
      setLogoEnCours(false)
    }
  }

  function definir(cle, valeur) {
    setValeurs((actuelles) => ({ ...actuelles, [cle]: valeur }))
  }

  async function save(e) {
    e.preventDefault()
    setSaving(true)
    try {
      const corps = {
        contact: valeurs.contact ?? '',
        signataire: valeurs.signataire ?? '',
        chef_etablissement: valeurs.chef_etablissement ?? '',
        lignes: {
          gauche: lignes.gauche.filter((l) => l.texte.trim() !== ''),
          droite: lignes.droite.filter((l) => l.texte.trim() !== ''),
        },
      }
      const { data } = await api.put('/parametres/entete-etablissement', corps)
      setValeurs({ ...ENTETE_VIDE, ...data })
      setLignes({ gauche: data.lignes?.gauche ?? [], droite: data.lignes?.droite ?? [] })
      rafraichirEntete()
      notify('En-tête de l’établissement enregistré.', { icon: 'success' })
    } catch (error) {
      notify(messageErreur(error, "L'enregistrement a échoué."), { icon: 'error' })
    } finally {
      setSaving(false)
    }
  }

  const colonne = (cle) => lignes[cle].map((ligne) => ligne.texte.trim()).filter((ligne) => ligne !== '')

  const gauche = colonne('gauche')
  const droite = colonne('droite')
  const contact = (valeurs.contact || '').trim()

  if (loading) return <LoadingState />

  return (
    <form onSubmit={save} className={`max-w-5xl ${CARTE}`}>
      <h2 className="text-sm font-medium text-ink-900">En-tête des documents</h2>
      <p className="mt-1 mb-4 text-sm text-ink-500">
        Ces lignes coiffent les journaux, bilans et fiches exportés en PDF ou en Word. Ajoutez-en autant
        que nécessaire et rangez-les dans l’ordre d’impression ; une ligne laissée vide n’est pas imprimée.
      </p>

      {/* Aperçu : évite d'exporter un document pour vérifier une saisie. */}
      <div className="mb-6 rounded-lg bg-ink-50 p-4 text-center text-[11px] leading-snug text-ink-900">
        {gauche.length === 0 && droite.length === 0 && !logoUrl ? (
          <p className="text-ink-500">
            Aucun en-tête : les documents commenceront directement par leur titre.
          </p>
        ) : (
          <>
            <div className="grid grid-cols-[1fr_auto_1fr] items-center gap-4">
              <div>
                {gauche.map((ligne) => (
                  <div key={ligne}>{ligne}</div>
                ))}
              </div>
              <div>
                {logoUrl && <img src={logoUrl} alt="Logo de l’établissement" className="mx-auto h-12 w-auto" />}
              </div>
              <div>
                {droite.map((ligne) => (
                  <div key={ligne}>{ligne}</div>
                ))}
              </div>
            </div>
            {contact !== '' && <div className="mt-2 text-[10px] text-ink-500">{contact}</div>}
          </>
        )}
      </div>

      <div className="grid gap-6 sm:grid-cols-2">
        {COLONNES_ENTETE.map(([colonne, titre]) => (
          <fieldset key={colonne}>
            <legend className="mb-2 text-xs font-semibold tracking-wide text-brand-700 uppercase">
              {titre}
            </legend>

            {lignes[colonne].length === 0 && (
              <p className="mb-2 text-sm text-ink-500">Aucune ligne : cette colonne restera vide.</p>
            )}

            {lignes[colonne].map((ligne, index) => (
              <div key={`${colonne}-${index}`} className="mb-2">
                {ligne.cle && LIBELLES_LIGNE[ligne.cle] && (
                  <span className="mb-1 block text-sm text-ink-500">{LIBELLES_LIGNE[ligne.cle]}</span>
                )}
                <div className="flex items-center gap-1">
                  <input
                    type="text"
                    maxLength={150}
                    value={ligne.texte}
                    onChange={(e) => modifierLigne(colonne, index, e.target.value)}
                    className="field w-full py-3 text-base"
                  />
                  <button
                    type="button"
                    title="Monter"
                    disabled={index === 0}
                    onClick={() => deplacerLigne(colonne, index, -1)}
                    className="btn-ghost px-2 disabled:opacity-30"
                  >
                    ↑
                  </button>
                  <button
                    type="button"
                    title="Descendre"
                    disabled={index === lignes[colonne].length - 1}
                    onClick={() => deplacerLigne(colonne, index, 1)}
                    className="btn-ghost px-2 disabled:opacity-30"
                  >
                    ↓
                  </button>
                  <button
                    type="button"
                    title="Retirer la ligne"
                    onClick={() => retirerLigne(colonne, index)}
                    className="btn-ghost px-2 text-red-600"
                  >
                    ✕
                  </button>
                </div>
              </div>
            ))}

            <button type="button" onClick={() => ajouterLigne(colonne)} className="btn-secondary mt-1 text-sm">
              Ajouter une ligne
            </button>
          </fieldset>
        ))}
      </div>

      <fieldset className="mt-2 mb-4">
        <legend className="mb-2 text-xs font-semibold tracking-wide text-brand-700 uppercase">Logo</legend>
        <p className="mb-2 text-sm text-ink-500">
          Imprimé au centre de l’en-tête, entre les deux colonnes. PNG, JPG ou WebP, 2 Mo au plus.
        </p>
        <div className="flex flex-wrap items-center gap-3">
          {logoUrl && (
            <img
              src={logoUrl}
              alt="Logo de l’établissement"
              className="h-16 w-auto rounded border border-ink-100 bg-white p-1"
            />
          )}
          <label className="btn-secondary cursor-pointer">
            {logoUrl ? 'Remplacer le logo' : 'Choisir un logo'}
            <input
              type="file"
              accept="image/png,image/jpeg,image/webp"
              disabled={logoEnCours}
              className="hidden"
              onChange={(e) => {
                envoyerLogo(e.target.files?.[0])
                // Le même fichier rechoisi doit relancer l'envoi.
                e.target.value = ''
              }}
            />
          </label>
          {logoUrl && (
            <button type="button" onClick={retirerLogo} disabled={logoEnCours} className="btn-ghost text-red-600">
              Retirer
            </button>
          )}
          {logoEnCours && <span className="text-sm text-ink-500">Envoi…</span>}
        </div>
      </fieldset>

      <label className="mt-2 block text-sm">
        <span className="mb-1 block text-ink-700">Ligne de contact</span>
        <input
          type="text"
          maxLength={150}
          placeholder="BP 42 Ngaoundal — Tél. 699 00 00 00"
          value={valeurs.contact || ''}
          onChange={(e) => definir('contact', e.target.value)}
          className="field w-full py-3 text-base"
        />
      </label>

      <label className="mt-2 block text-sm">
        <span className="mb-1 block text-ink-700">Signataire des documents</span>
        <input
          type="text"
          maxLength={150}
          placeholder="Le Proviseur"
          value={valeurs.signataire || ''}
          onChange={(e) => definir('signataire', e.target.value)}
          className="field w-full py-3 text-base"
        />
        <span className="mt-1 block text-xs text-ink-400">
          Imprimé en bas des listes et fiches (Proviseur, Principal, Directeur…).
        </span>
      </label>

      <label className="mt-2 block text-sm">
        <span className="mb-1 block text-ink-700">Nom du chef d’établissement</span>
        <input
          type="text"
          maxLength={150}
          placeholder="Nom et prénoms"
          value={valeurs.chef_etablissement || ''}
          onChange={(e) => definir('chef_etablissement', e.target.value)}
          className="field w-full py-3 text-base"
        />
        <span className="mt-1 block text-xs text-ink-400">
          Imprimé sur les certificats de scolarité. Laissé vide, il reste en pointillés.
        </span>
      </label>

      <button type="submit" disabled={saving} className="btn-primary mt-5">
        {saving ? 'Enregistrement…' : 'Enregistrer'}
      </button>
    </form>
  )
}

/* -------------------------------------------------------------------------- */
/* Barème des bulletins de compétences (APC)                                   */
/* -------------------------------------------------------------------------- */

const LETTRES_MENTION = ['A', 'B', 'C', 'D', 'E']

/**
 * Barème des bulletins de compétences, modèle APC.
 *
 * Les valeurs présentées par défaut sont celles du modèle national : note sur
 * 100 composée de la moyenne des UEA (/60) et de l'épreuve intégratrice (/40),
 * compétence acquise à partir de 70, mentions A à E. Un établissement qui s'en
 * écarte le fait ici plutôt que dans le code.
 *
 * Les bornes de mention sont des bornes **inférieures** : « 85 » en face de B
 * signifie « B à partir de 85 ». Le tableau officiel les écrit en intervalles
 * fermés (85-89), ce qui laissait 84,5 sans mention alors que les notes
 * finales ont un dixième.
 */
function BaremeApc() {
  const [valeurs, setValeurs] = useState(null)
  const [saving, setSaving] = useState(false)

  useEffect(() => {
    api.get('/parametres/bareme-apc').then(({ data }) => setValeurs(data))
  }, [])

  function definir(champ, valeur) {
    setValeurs((actuelles) => ({ ...actuelles, [champ]: valeur }))
  }

  function definirMention(lettre, valeur) {
    setValeurs((actuelles) => ({ ...actuelles, mentions: { ...actuelles.mentions, [lettre]: valeur } }))
  }

  async function enregistrer(e) {
    e.preventDefault()
    setSaving(true)
    try {
      const { data } = await api.put('/parametres/bareme-apc', {
        seuil_reussite: Number(valeurs.seuil_reussite),
        bareme_uea: Number(valeurs.bareme_uea),
        nombre_trimestres: Number(valeurs.nombre_trimestres),
        mentions: Object.fromEntries(LETTRES_MENTION.map((lettre) => [lettre, Number(valeurs.mentions[lettre])])),
      })
      setValeurs(data)
      notify('Barème des bulletins enregistré.', { icon: 'success' })
    } catch (error) {
      notify(messageErreur(error, "L'enregistrement a échoué."), { icon: 'error' })
    } finally {
      setSaving(false)
    }
  }

  if (!valeurs) return <LoadingState />

  const integratrice = valeurs.note_maximale - Number(valeurs.bareme_uea || 0)

  return (
    <form onSubmit={enregistrer} className={`max-w-2xl ${CARTE}`}>
      <h2 className="text-sm font-medium text-ink-900">Barème des bulletins de compétences</h2>
      <p className="mt-1 mb-4 text-sm text-ink-500">
        Ce barème décide de la note finale d’un module, de sa mention et de sa sanction, de la moyenne générale
        pondérée par les crédits et de la décision proposée au conseil de classe. Le modifier ne retouche aucun
        bulletin déjà généré — ceux-ci gardent les valeurs figées le jour de leur édition — seuls les calculs à venir
        suivent.
      </p>

      <div className="mb-5 flex flex-wrap items-end gap-3">
        <label className="text-sm">
          <span className="mb-1 block text-ink-700">Moyenne des UEA</span>
          <input
            type="number"
            min={1}
            max={valeurs.note_maximale - 1}
            required
            value={valeurs.bareme_uea}
            onChange={(e) => definir('bareme_uea', e.target.value)}
            className="field w-24 py-2"
          />
        </label>
        <span className="pb-2 text-sm text-ink-500">
          + épreuve intégratrice <strong className="text-ink-700">{integratrice}</strong> = {valeurs.note_maximale}
        </span>
      </div>

      <div className="mb-5 flex flex-wrap items-end gap-4">
        <label className="text-sm">
          <span className="mb-1 block text-ink-700">Seuil de réussite</span>
          <input
            type="number"
            min={0}
            max={valeurs.note_maximale}
            step="0.1"
            required
            value={valeurs.seuil_reussite}
            onChange={(e) => definir('seuil_reussite', e.target.value)}
            className="field w-24 py-2"
          />
        </label>
        <label className="text-sm">
          <span className="mb-1 block text-ink-700">Nombre de trimestres</span>
          <input
            type="number"
            min={1}
            max={6}
            required
            value={valeurs.nombre_trimestres}
            onChange={(e) => definir('nombre_trimestres', e.target.value)}
            className="field w-24 py-2"
          />
        </label>
      </div>

      <fieldset className="mb-2">
        <legend className="mb-1 text-sm text-ink-700">Mentions</legend>
        <p className="mb-3 text-xs text-ink-500">
          Note minimale ouvrant droit à chaque mention. Les valeurs doivent décroître de A vers E ; sous le seuil de
          réussite, le bulletin n’imprime aucune mention.
        </p>
        <div className="flex flex-wrap gap-3">
          {LETTRES_MENTION.map((lettre) => (
            <label key={lettre} className="text-sm">
              <span className="mb-1 block text-ink-700">
                {lettre} · {valeurs.appreciations?.[lettre]}
              </span>
              <input
                type="number"
                min={0}
                max={valeurs.note_maximale}
                step="0.1"
                required
                value={valeurs.mentions[lettre]}
                onChange={(e) => definirMention(lettre, e.target.value)}
                className="field w-24 py-2"
              />
            </label>
          ))}
        </div>
      </fieldset>

      <button type="submit" disabled={saving} className="btn-primary mt-5">
        {saving ? 'Enregistrement…' : 'Enregistrer'}
      </button>
    </form>
  )
}

/* -------------------------------------------------------------------------- */
/* Matricule national — code de l'établissement au registre                   */
/* -------------------------------------------------------------------------- */

/**
 * Code de l'établissement au registre national des élèves.
 *
 * C'est lui qui restreint la recherche de matricule national (fiche élève) aux
 * élèves de l'établissement : sans lui, le registre répondrait pour tous les
 * homonymes du pays. Il est distinct du code de l'établissement sur la
 * plateforme — celui de l'en-tête `X-Tenant` — et se lit sur les documents du
 * ministère.
 *
 * Laissé vide, la recherche est simplement indisponible et le matricule se
 * saisit à la main, ce qui reste la seule voie pour un élève pas encore
 * référencé.
 */
function MatriculeNationalParametres() {
  const [code, setCode] = useState('')
  const [loading, setLoading] = useState(true)
  const [saving, setSaving] = useState(false)

  useEffect(() => {
    api.get('/matricule-national/parametres').then(({ data }) => {
      setCode(data.code_etablissement ?? '')
      setLoading(false)
    })
  }, [])

  async function save(e) {
    e.preventDefault()
    setSaving(true)
    try {
      const { data } = await api.put('/matricule-national/parametres', { code_etablissement: code.trim() })
      setCode(data.code_etablissement ?? '')
      notify('Code de l’établissement enregistré.', { icon: 'success' })
    } catch (error) {
      notify(messageErreur(error, "L'enregistrement a échoué."), { icon: 'error' })
    } finally {
      setSaving(false)
    }
  }

  if (loading) return <LoadingState />

  return (
    <form onSubmit={save} className={`max-w-2xl ${CARTE}`}>
      <h2 className="text-sm font-medium text-ink-900">Registre national des élèves</h2>
      <p className="mt-1 mb-4 text-sm text-ink-500">
        Le code de l’établissement au registre national. Renseigné, la fiche élève propose de
        rechercher le matricule national par le nom plutôt que de le recopier à la main. Vide, la
        recherche est désactivée et le matricule reste saisissable directement.
      </p>

      <label className="block text-sm">
        <span className="field-label">Code de l’établissement</span>
        <input
          type="text"
          value={code}
          onChange={(e) => setCode(e.target.value)}
          placeholder="ex. 0123456789"
          className="field w-full max-w-xs font-mono"
        />
      </label>

      <button type="submit" disabled={saving} className="btn-primary mt-5">
        {saving ? 'Enregistrement…' : 'Enregistrer'}
      </button>
    </form>
  )
}

/**
 * Ouverture / fermeture des trimestres à la saisie des notes.
 *
 * Un enseignant ne saisit que dans un trimestre ouvert ; la Direction décide
 * ici, par année. Par défaut, seul le premier trimestre est ouvert — les
 * suivants s'ouvrent le moment venu. Le verrou est appliqué côté serveur :
 * ce réglage ne fait que l'exposer et le piloter.
 */
function TrimestresSaisie() {
  const [annees, setAnnees] = useState([])
  const [annee, setAnnee] = useState('')
  const [nombre, setNombre] = useState(3)
  const [ouverts, setOuverts] = useState([1])
  const [loading, setLoading] = useState(true)
  const [saving, setSaving] = useState(false)

  useEffect(() => {
    api.get('/eleves/annees').then(({ data }) => setAnnees(data)).catch(() => {})
  }, [])

  useEffect(() => {
    setLoading(true)
    api
      .get('/parametres/trimestres', { params: annee ? { annee } : {} })
      .then(({ data }) => {
        setNombre(data.nombre_trimestres)
        setOuverts(data.ouverts)
      })
      .catch((error) => notify(messageErreur(error, 'Chargement impossible.'), { icon: 'error' }))
      .finally(() => setLoading(false))
  }, [annee])

  function bascule(trimestre) {
    setOuverts((actuels) =>
      actuels.includes(trimestre)
        ? actuels.filter((t) => t !== trimestre)
        : [...actuels, trimestre].sort((a, b) => a - b),
    )
  }

  async function enregistrer(e) {
    e.preventDefault()
    setSaving(true)
    try {
      const { data } = await api.put('/parametres/trimestres', {
        annee: annee || undefined,
        ouverts,
      })
      setOuverts(data.ouverts)
      notify('Trimestres enregistrés.', { icon: 'success' })
    } catch (error) {
      notify(messageErreur(error, "L'enregistrement a échoué."), { icon: 'error' })
    } finally {
      setSaving(false)
    }
  }

  if (loading) return <LoadingState />

  const trimestres = Array.from({ length: nombre }, (_, i) => i + 1)

  return (
    <form onSubmit={enregistrer} className={`max-w-2xl ${CARTE}`}>
      <h2 className="text-sm font-medium text-ink-900">Trimestres ouverts à la saisie</h2>
      <p className="mt-1 mb-4 text-sm text-ink-500">
        Un enseignant ne peut saisir ses notes que dans un trimestre ouvert. Fermez un trimestre
        une fois la saisie terminée pour la verrouiller. La Direction, elle, garde la main pour
        corriger après coup.
      </p>

      <label className="mb-4 block text-sm">
        <span className="field-label">Année scolaire</span>
        <SelectField value={annee} onChange={(e) => setAnnee(e.target.value)} className="field w-full max-w-xs">
          <option value="">En cours</option>
          {annees.map((a) => (
            <option key={a} value={a}>
              {a}
            </option>
          ))}
        </SelectField>
      </label>

      <div className="flex flex-wrap gap-3">
        {trimestres.map((t) => (
          <label
            key={t}
            className={`flex cursor-pointer items-center gap-2 rounded-xl border px-4 py-2.5 text-sm ${
              ouverts.includes(t) ? 'border-brand-300 bg-brand-50 text-brand-900' : 'border-ink-100 text-ink-600'
            }`}
          >
            <input
              type="checkbox"
              checked={ouverts.includes(t)}
              onChange={() => bascule(t)}
              className="h-4 w-4 rounded border-brand-200 accent-brand-700"
            />
            <span className="font-medium">
              Trimestre {t} — {ouverts.includes(t) ? 'ouvert' : 'fermé'}
            </span>
          </label>
        ))}
      </div>

      <button type="submit" disabled={saving} className="btn-primary mt-5">
        {saving ? 'Enregistrement…' : 'Enregistrer'}
      </button>
    </form>
  )
}

/* -------------------------------------------------------------------------- */

/* Barème du tableau d'honneur : seuils des distinctions + plafond de conduite. */
function Distinctions() {
  const [valeurs, setValeurs] = useState(null)
  const [saving, setSaving] = useState(false)

  useEffect(() => {
    api.get('/parametres/distinctions').then(({ data }) => setValeurs(data))
  }, [])

  function modifier(champ, valeur) {
    setValeurs((v) => ({ ...v, [champ]: valeur }))
  }

  async function enregistrer(e) {
    e.preventDefault()
    setSaving(true)
    try {
      const { data } = await api.put('/parametres/distinctions', {
        tableau_honneur: Number(valeurs.tableau_honneur),
        encouragements: Number(valeurs.encouragements),
        felicitations: Number(valeurs.felicitations),
        heures_nj_max: valeurs.heures_nj_max === '' || valeurs.heures_nj_max === null ? null : Number(valeurs.heures_nj_max),
      })
      setValeurs(data)
      notify('Barème du tableau d’honneur enregistré.', { icon: 'success' })
    } catch (error) {
      notify(messageErreur(error, 'L’enregistrement a échoué.'), { icon: 'error' })
    } finally {
      setSaving(false)
    }
  }

  if (!valeurs) return <LoadingState />

  const seuil = (champ, libelle) => (
    <label className="block text-sm">
      <span className="mb-1 block text-ink-700">{libelle} — moyenne minimale (/100)</span>
      <input
        type="number"
        min="0"
        max="100"
        step="0.1"
        value={valeurs[champ]}
        onChange={(e) => modifier(champ, e.target.value)}
        className="field w-40 py-1.5"
      />
    </label>
  )

  return (
    <form onSubmit={enregistrer} className="card max-w-2xl p-5">
      <h2 className="text-sm font-medium text-ink-900">Tableau d’honneur</h2>
      <p className="mt-1 mb-4 text-sm text-ink-500">
        Chaque élève classé reçoit la distinction la plus haute que sa moyenne atteint. Un plafond d’heures d’absences
        non justifiées peut exclure un élève (laisser vide = aucune condition de conduite).
      </p>

      <div className="space-y-3">
        {seuil('tableau_honneur', 'Tableau d’honneur')}
        {seuil('encouragements', 'Encouragements')}
        {seuil('felicitations', 'Félicitations')}
        <label className="block text-sm">
          <span className="mb-1 block text-ink-700">Heures d’absences non justifiées max (conduite)</span>
          <input
            type="number"
            min="0"
            max="999"
            value={valeurs.heures_nj_max ?? ''}
            onChange={(e) => modifier('heures_nj_max', e.target.value)}
            placeholder="Aucune limite"
            className="field w-40 py-1.5"
          />
        </label>
      </div>

      <button type="submit" disabled={saving} className="btn-primary mt-4">
        {saving ? 'Enregistrement…' : 'Enregistrer'}
      </button>
    </form>
  )
}

/**
 * Pointage requis ou facultatif pour accéder à l'appel et au cahier de texte.
 * Chaque choix s'enregistre au clic (pas de bouton séparé) — c'est un réglage
 * unique, binaire.
 */
function ReglagePointage() {
  const [requis, setRequis] = useState(true)
  const [loading, setLoading] = useState(true)
  const [saving, setSaving] = useState(false)

  useEffect(() => {
    api.get('/parametres/pointage').then(({ data }) => {
      setRequis(data.pointage_requis !== false)
      setLoading(false)
    })
  }, [])

  async function enregistrer(valeur) {
    if (valeur === requis) return
    setSaving(true)
    try {
      const { data } = await api.put('/parametres/pointage', { pointage_requis: valeur })
      setRequis(data.pointage_requis !== false)
      notify(
        valeur
          ? 'Pointage requis pour l’appel et le cahier de texte.'
          : 'Pointage facultatif : l’appel et le cahier de texte restent accessibles sans pointer.',
        { icon: 'success' },
      )
    } catch (error) {
      notify(messageErreur(error, "L'enregistrement a échoué."), { icon: 'error' })
    } finally {
      setSaving(false)
    }
  }

  if (loading) return <LoadingState />

  return (
    <div className={`max-w-2xl ${CARTE}`}>
      <h2 className="text-sm font-medium text-ink-900">Pointage des enseignants</h2>
      <p className="mt-1 text-sm text-ink-500">
        Faut-il qu’un enseignant ait pointé sa présence du jour pour accéder à l’appel des élèves et au cahier de texte ?
      </p>
      <div className="mt-4 space-y-3">
        <label className="flex cursor-pointer items-start gap-3">
          <input type="radio" name="pointage" checked={requis} disabled={saving} onChange={() => enregistrer(true)} className="mt-1" />
          <span className="text-sm">
            <span className="font-medium text-ink-900">Pointage requis</span>
            <span className="block text-ink-500">
              L’appel et le cahier de texte restent verrouillés tant que l’enseignant n’a pas pointé (comportement par défaut).
            </span>
          </span>
        </label>
        <label className="flex cursor-pointer items-start gap-3">
          <input type="radio" name="pointage" checked={!requis} disabled={saving} onChange={() => enregistrer(false)} className="mt-1" />
          <span className="text-sm">
            <span className="font-medium text-ink-900">Pointage facultatif</span>
            <span className="block text-ink-500">L’enseignant accède à l’appel et au cahier de texte même sans avoir pointé.</span>
          </span>
        </label>
      </div>
    </div>
  )
}

/* -------------------------------------------------------------------------- */
/* Examens officiels                                                           */
/* -------------------------------------------------------------------------- */

/**
 * Codes d'établissement aux examens officiels : OBC (Office du Baccalauréat) et
 * DECC (Direction des Examens, Concours et Certifications). Ils identifient
 * l'établissement comme centre et peuvent s'imprimer sur les documents/photos.
 */
const ORGANES_EXAMEN = ['GCE Board', 'OBC', 'DECC']

function ExamensOfficiels() {
  const [gce, setGce] = useState('')
  const [obc, setObc] = useState('')
  const [decc, setDecc] = useState('')
  const [loading, setLoading] = useState(true)
  const [saving, setSaving] = useState(false)

  useEffect(() => {
    api.get('/parametres/examens').then(({ data }) => {
      setGce(data.code_gce ?? '')
      setObc(data.code_obc ?? '')
      setDecc(data.code_decc ?? '')
      setLoading(false)
    })
  }, [])

  async function enregistrer(e) {
    e.preventDefault()
    setSaving(true)
    try {
      const { data } = await api.put('/parametres/examens', { code_gce: gce, code_obc: obc, code_decc: decc })
      setGce(data.code_gce ?? '')
      setObc(data.code_obc ?? '')
      setDecc(data.code_decc ?? '')
      notify('Codes d’examen enregistrés.', { icon: 'success' })
    } catch (error) {
      notify(messageErreur(error, "L'enregistrement a échoué."), { icon: 'error' })
    } finally {
      setSaving(false)
    }
  }

  if (loading) return <LoadingState />

  return (
    <div className="space-y-6">
      <form onSubmit={enregistrer} className={`max-w-2xl ${CARTE}`}>
        <h2 className="text-sm font-medium text-ink-900">Codes d’établissement aux examens</h2>
        <p className="mt-1 text-sm text-ink-500">
          Numéros qui identifient l’établissement comme centre, par organe. Le code de l’organe de l’examen choisi s’imprime à côté du code de l’examen sur les photos.
        </p>
        <div className="mt-4 space-y-3">
          <label className="block text-sm">
            <span className="mb-1 block font-medium text-ink-700">Code établissement examens GCE Board</span>
            <input type="text" value={gce} onChange={(e) => setGce(e.target.value)} className="field w-full" maxLength={50} />
          </label>
          <label className="block text-sm">
            <span className="mb-1 block font-medium text-ink-700">Code établissement examens OBC</span>
            <span className="mb-1 block text-xs text-ink-400">Office du Baccalauréat du Cameroun (Baccalauréat, Probatoire…).</span>
            <input type="text" value={obc} onChange={(e) => setObc(e.target.value)} className="field w-full" maxLength={50} />
          </label>
          <label className="block text-sm">
            <span className="mb-1 block font-medium text-ink-700">Code établissement examens DECC</span>
            <span className="mb-1 block text-xs text-ink-400">Direction des Examens, Concours et Certifications (BEPC, CAP…).</span>
            <input type="text" value={decc} onChange={(e) => setDecc(e.target.value)} className="field w-full" maxLength={50} />
          </label>
        </div>
        <div className="mt-4">
          <button type="submit" className="btn-primary" disabled={saving}>
            {saving ? 'Enregistrement…' : 'Enregistrer'}
          </button>
        </div>
      </form>

      <ResourceTable
        title="Catalogue des examens"
        subtitle="Les examens proposés aux classes d’examen (BEPC, CAP, Probatoire, BAC, GCE O/A Level…)."
        createLabel="Nouvel examen"
        resource="/examens"
        fields={[
          { key: 'nom', label: 'Nom', required: true },
          { key: 'code', label: 'Code' },
          { key: 'cycle', label: 'Cycle' },
          {
            key: 'organe',
            label: 'Organe',
            type: 'select',
            options: ORGANES_EXAMEN.map((o) => ({ value: o, label: o })),
          },
        ]}
        columns={[
          { key: 'nom', label: 'Nom' },
          { key: 'code', label: 'Code' },
          { key: 'cycle', label: 'Cycle', render: (row) => row.cycle || '—' },
          { key: 'organe', label: 'Organe', render: (row) => row.organe || '—' },
        ]}
      />
    </div>
  )
}

/* -------------------------------------------------------------------------- */
/* Système de notation par classe                                              */
/* -------------------------------------------------------------------------- */

const SYSTEMES_NOTATION = [
  ['apc', 'APC (modules et crédits)'],
  ['classique', 'Classique (matières et coefficients)'],
]

/**
 * Système de notation de chaque classe : APC réformé (modules + crédits, le
 * défaut) ou classique (matières + séquences + coefficients). Le choix décide,
 * classe par classe, de l'écran de maquette ou de l'écran Matières, et plus
 * tard du bulletin produit. Les classes sont groupées par niveau ; l'ensemble
 * s'enregistre en un envoi.
 */
function SystemesNotation() {
  const [classes, setClasses] = useState(null)
  const [modifie, setModifie] = useState(false)
  const [saving, setSaving] = useState(false)

  useEffect(() => {
    api
      .get('/classes/systemes-notation')
      .then(({ data }) => setClasses(data))
      .catch((error) => notify(messageErreur(error, 'Chargement impossible.'), { icon: 'error' }))
  }, [])

  function definir(id, valeur) {
    setClasses((actuelles) =>
      actuelles.map((c) => (c.id === id ? { ...c, systeme_notation: valeur } : c)),
    )
    setModifie(true)
  }

  async function enregistrer() {
    setSaving(true)
    try {
      await api.put('/classes/systemes-notation', {
        classes: classes.map((c) => ({ id: c.id, systeme_notation: c.systeme_notation })),
      })
      setModifie(false)
      notify('Systèmes de notation enregistrés.', { icon: 'success' })
    } catch (error) {
      notify(messageErreur(error, "L'enregistrement a échoué."), { icon: 'error' })
    } finally {
      setSaving(false)
    }
  }

  if (!classes) return <LoadingState />

  // Groupées par niveau, dans l'ordre déjà trié par l'API (niveau puis nom).
  const groupes = []
  for (const classe of classes) {
    const niveau = classe.niveau || 'Sans niveau'
    let groupe = groupes.find((g) => g.niveau === niveau)
    if (!groupe) {
      groupe = { niveau, classes: [] }
      groupes.push(groupe)
    }
    groupe.classes.push(classe)
  }

  return (
    <div className={`max-w-4xl ${CARTE}`}>
      <div className="mb-4 flex flex-wrap items-center justify-between gap-3">
        <h2 className="text-sm font-medium text-ink-900">Système de notation par classe</h2>
        <button type="button" disabled={saving || !modifie} onClick={enregistrer} className="btn-primary">
          {saving ? 'Enregistrement…' : 'Enregistrer'}
        </button>
      </div>
      <p className="mt-1 mb-4 text-sm text-ink-500">
        Chaque classe est notée selon le système <strong>APC réformé</strong> (modules et crédits, par
        défaut) ou le système <strong>classique</strong> (matières, séquences et coefficients). Le choix
        décide de l’écran de composition de la classe — Maquette pour l’APC, Matières pour le classique —
        et, par la suite, du bulletin produit. À passer en classique les seules classes concernées.
      </p>

      {classes.length === 0 ? (
        <p className="text-sm text-ink-500">Aucune classe.</p>
      ) : (
        <div className="space-y-5">
          {groupes.map((groupe) => (
            <div key={groupe.niveau}>
              <div className="mb-2 text-xs font-semibold uppercase tracking-wide text-brand-700">
                {groupe.niveau}
              </div>
              <div className="space-y-2">
                {groupe.classes.map((classe) => (
                  <div
                    key={classe.id}
                    className="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-ink-100 px-3 py-2"
                  >
                    <span className="text-sm text-ink-900">
                      <strong>{classe.code}</strong>
                      <span className="text-ink-500"> · {classe.nom}</span>
                    </span>
                    <SelectField
                      value={classe.systeme_notation}
                      onChange={(e) => definir(classe.id, e.target.value)}
                      className="field w-72 py-1"
                    >
                      {SYSTEMES_NOTATION.map(([valeur, label]) => (
                        <option key={valeur} value={valeur}>
                          {label}
                        </option>
                      ))}
                    </SelectField>
                  </div>
                ))}
              </div>
            </div>
          ))}
        </div>
      )}

      {modifie && <p className="mt-4 text-sm text-amber-700">Modifications non enregistrées</p>}
    </div>
  )
}

/* -------------------------------------------------------------------------- */
/* Barème de l'ancien système (classique)                                      */
/* -------------------------------------------------------------------------- */

/**
 * Barème des bulletins de l'ancien système (classique, /20) : seuil de
 * réussite, nombre de trimestres et de séquences par trimestre, bornes des
 * mentions. Pendant classique de BaremeApc.
 */
function BaremeClassique() {
  const [valeurs, setValeurs] = useState(null)
  const [saving, setSaving] = useState(false)

  useEffect(() => {
    api.get('/parametres/bareme-classique').then(({ data }) => setValeurs(data))
  }, [])

  function definir(champ, valeur) {
    setValeurs((v) => ({ ...v, [champ]: valeur }))
  }

  function definirMention(libelle, valeur) {
    setValeurs((v) => ({ ...v, mentions: { ...v.mentions, [libelle]: valeur } }))
  }

  async function enregistrer(e) {
    e.preventDefault()
    setSaving(true)
    try {
      const { data } = await api.put('/parametres/bareme-classique', {
        seuil_reussite: Number(valeurs.seuil_reussite),
        nombre_trimestres: Number(valeurs.nombre_trimestres),
        nombre_sequences: Number(valeurs.nombre_sequences),
        mentions: Object.fromEntries(
          Object.keys(valeurs.mentions).map((libelle) => [libelle, Number(valeurs.mentions[libelle])]),
        ),
      })
      setValeurs(data)
      notify('Barème classique enregistré.', { icon: 'success' })
    } catch (error) {
      notify(messageErreur(error, "L'enregistrement a échoué."), { icon: 'error' })
    } finally {
      setSaving(false)
    }
  }

  if (!valeurs) return <LoadingState />

  return (
    <form onSubmit={enregistrer} className={`max-w-2xl ${CARTE}`}>
      <h2 className="text-sm font-medium text-ink-900">Barème des bulletins — système classique</h2>
      <p className="mt-1 mb-4 text-sm text-ink-500">
        Pour les classes en système classique : la note est sur {valeurs.note_maximale}, chaque matière est
        évaluée par séquence, et la moyenne générale est pondérée par les coefficients. Le modifier ne retouche
        aucun bulletin déjà imprimé.
      </p>

      <div className="mb-5 flex flex-wrap items-end gap-4">
        <label className="text-sm">
          <span className="mb-1 block text-ink-700">Seuil de réussite</span>
          <input
            type="number"
            min={0}
            max={valeurs.note_maximale}
            step="0.5"
            required
            value={valeurs.seuil_reussite}
            onChange={(e) => definir('seuil_reussite', e.target.value)}
            className="field w-24 py-2"
          />
        </label>
        <label className="text-sm">
          <span className="mb-1 block text-ink-700">Nombre de trimestres</span>
          <input
            type="number"
            min={1}
            max={6}
            required
            value={valeurs.nombre_trimestres}
            onChange={(e) => definir('nombre_trimestres', e.target.value)}
            className="field w-24 py-2"
          />
        </label>
        <label className="text-sm">
          <span className="mb-1 block text-ink-700">Séquences par trimestre</span>
          <input
            type="number"
            min={1}
            max={6}
            required
            value={valeurs.nombre_sequences}
            onChange={(e) => definir('nombre_sequences', e.target.value)}
            className="field w-24 py-2"
          />
        </label>
      </div>

      <fieldset className="mb-2">
        <legend className="mb-1 text-sm text-ink-700">Mentions</legend>
        <p className="mb-3 text-xs text-ink-500">
          Note minimale ouvrant droit à chaque mention ; les valeurs doivent décroître. Sous la plus basse, le
          bulletin imprime « {valeurs.appreciation_insuffisante} ».
        </p>
        <div className="flex flex-wrap gap-3">
          {Object.keys(valeurs.mentions).map((libelle) => (
            <label key={libelle} className="text-sm">
              <span className="mb-1 block text-ink-700">{libelle}</span>
              <input
                type="number"
                min={0}
                max={valeurs.note_maximale}
                step="0.5"
                required
                value={valeurs.mentions[libelle]}
                onChange={(e) => definirMention(libelle, e.target.value)}
                className="field w-24 py-2"
              />
            </label>
          ))}
        </div>
      </fieldset>

      <button type="submit" disabled={saving} className="btn-primary mt-5">
        {saving ? 'Enregistrement…' : 'Enregistrer'}
      </button>
    </form>
  )
}

export default function ConfigurationPage() {
  const [params, setParams] = useSearchParams()
  const { user } = useAuth()

  // Le WiFi des bornes est un détail technique : réservé à l'accréditation
  // « Conception » (acces_technique). L'onglet disparaît pour les autres, et
  // l'API refuse `/parametres/reseaux-borne` sans ce droit de toute façon.
  const aAccesTechnique = user?.accreditation?.acces_technique === true

  const reglages = [
    ['periodes', 'Périodes de cours'],
    ['pauses', 'Pauses'],
    ['speciaux', 'Emplois du temps spéciaux'],
    ['administratif', 'Horaires administratifs'],
    ['fonctions', 'Fonctions du personnel'],
    ['pointage', 'Pointage'],
    ['examens', 'Examens officiels'],
    ['entete', 'En-tête de l’établissement'],
    ['bareme-apc', 'Barème des bulletins'],
    ['bareme-classique', 'Barème classique'],
    ['systemes-notation', 'Systèmes de notation'],
    ['distinctions', 'Tableau d’honneur'],
    ['trimestres', 'Trimestres'],
    ['matricule-national', 'Matricule national'],
    ...(aAccesTechnique ? [['wifi-borne', 'WiFi des bornes']] : []),
  ]

  // Anciennes entrées du menu « Direction », réservées à l'accès total.
  const administration = aAccesTotal(user)
    ? [
        ['accreditations', 'Accréditations'],
        ['cles-api', 'Clés API'],
        ['utilisateurs', 'Utilisateurs'],
        ['sanctions', 'Sanctions par absences'],
        ['feries', 'Jours fériés'],
        ['journal-audit', 'Journal d’audit'],
      ]
    : []

  // L'onglet vit dans l'URL : lien direct, rechargement et retour navigateur.
  // Un onglet inconnu ou interdit à ce rôle retombe sur le premier.
  const demande = params.get('onglet')
  const tab = [...reglages, ...administration].some(([cle]) => cle === demande) ? demande : 'periodes'

  const groupes = [
    ['Réglages', reglages],
    ['Administration', administration],
  ].filter(([, onglets]) => onglets.length > 0)

  return (
    <div>
      <h1 className="page-title mb-4">Configuration</h1>

      <div className="mb-6 space-y-3">
        {groupes.map(([titre, onglets]) => (
          <div key={titre}>
            <p className="section-title mb-1.5">{titre}</p>
            <div className="flex flex-wrap gap-2">
              {onglets.map(([cle, label]) => (
                <button
                  key={cle}
                  type="button"
                  onClick={() => setParams({ onglet: cle })}
                  className={tab === cle ? 'btn-primary' : 'btn-secondary'}
                >
                  {label}
                </button>
              ))}
            </div>
          </div>
        ))}
      </div>

      {tab === 'periodes' && <PeriodesCours />}
      {tab === 'pauses' && <Pauses />}
      {tab === 'speciaux' && <EmploisSpeciaux />}
      {tab === 'administratif' && <HorairesAdministratifs />}
      {tab === 'fonctions' && <FonctionsPersonnel />}
      {tab === 'pointage' && <ReglagePointage />}
      {tab === 'examens' && <ExamensOfficiels />}
      {tab === 'entete' && <EnteteEtablissement />}
      {tab === 'bareme-apc' && <BaremeApc />}
      {tab === 'bareme-classique' && <BaremeClassique />}
      {tab === 'systemes-notation' && <SystemesNotation />}
      {tab === 'distinctions' && <Distinctions />}
      {tab === 'trimestres' && <TrimestresSaisie />}
      {tab === 'matricule-national' && <MatriculeNationalParametres />}
      {tab === 'wifi-borne' && <ReseauxBorne />}
      {tab === 'accreditations' && <AccreditationsPage />}
      {tab === 'cles-api' && <ClesApiManager />}
      {tab === 'utilisateurs' && <UtilisateursPage />}
      {tab === 'sanctions' && <SanctionsPage />}
      {tab === 'feries' && <FeriesPage />}
      {tab === 'journal-audit' && <JournalAuditPage />}
    </div>
  )
}