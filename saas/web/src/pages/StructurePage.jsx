import { useEffect, useState } from 'react'
import { useNavigate } from 'react-router-dom'
import Modal from '../components/Modal'
import ResourceTable from '../components/ResourceTable'
import { useAuth } from '../context/AuthContext'
import { useTenant } from '../context/TenantContext'
import api from '../lib/api'
import { confirmAction, notify } from '../lib/swal'

function Icone({ nom, className = '' }) {
  return (
    <span aria-hidden="true" className={`material-symbols-rounded text-[18px] ${className}`}>
      {nom}
    </span>
  )
}

/**
 * Copier les modules d'une spécialité vers d'autres établissements. Réservé au
 * tenant LTM et à l'accréditation 1 — l'API l'exige, l'écran se contente de ne
 * pas proposer l'action aux autres. Fusion : la cible garde ce qu'elle a en
 * plus, les modules de même code/niveau sont mis à jour.
 */
function CopierModulesModal({ specialite, onClose }) {
  const [cibles, setCibles] = useState([])
  const [choisis, setChoisis] = useState([])
  const [resultats, setResultats] = useState(null)
  const [busy, setBusy] = useState(false)

  useEffect(() => {
    api
      .get('/specialites/etablissements-cibles')
      .then(({ data }) => setCibles(data))
      .catch((error) => notify(error.response?.data?.message ?? 'Chargement impossible.', { icon: 'error' }))
  }, [])

  function bascule(code) {
    setChoisis((actuels) => (actuels.includes(code) ? actuels.filter((c) => c !== code) : [...actuels, code]))
  }

  async function copier() {
    setBusy(true)
    try {
      const { data } = await api.post(`/specialites/${specialite.id}/copier-modules`, { etablissements: choisis })
      setResultats(data.resultats)
    } catch (error) {
      notify(error.response?.data?.message ?? 'Copie impossible.', { icon: 'error' })
    } finally {
      setBusy(false)
    }
  }

  return (
    <Modal title={`Copier « ${specialite.code} » vers d'autres établissements`} onClose={onClose}>
      {resultats ? (
        <div className="space-y-2">
          <p className="text-sm text-ink-600">Résultat de la copie :</p>
          <ul className="space-y-1 text-sm">
            {resultats.map((r) => (
              <li key={r.code} className="rounded-lg border border-ink-100 px-3 py-2">
                <span className="font-medium text-ink-900">{r.nom ?? r.code}</span>{' '}
                {r.erreur ? (
                  <span className="text-red-700">— {r.erreur}</span>
                ) : (
                  <span className="text-brand-800">
                    — {r.crees} créé(s), {r.mis_a_jour} mis à jour
                  </span>
                )}
              </li>
            ))}
          </ul>
          <button type="button" onClick={onClose} className="btn-primary mt-2 w-full">
            Fermer
          </button>
        </div>
      ) : (
        <div className="space-y-3">
          <p className="text-sm text-ink-600">
            Les modules de cette spécialité seront créés ou mis à jour dans les établissements cochés. Rien n'est
            supprimé chez eux.
          </p>
          {cibles.length === 0 ? (
            <p className="text-sm text-ink-500">Aucun autre établissement actif.</p>
          ) : (
            <div className="max-h-64 space-y-1 overflow-y-auto">
              {cibles.map((e) => (
                <label key={e.code} className="flex cursor-pointer items-center gap-2 rounded-lg border border-ink-100 px-3 py-2 text-sm">
                  <input
                    type="checkbox"
                    checked={choisis.includes(e.code)}
                    onChange={() => bascule(e.code)}
                    className="h-4 w-4 rounded border-brand-200 accent-brand-700"
                  />
                  <span className="font-medium text-ink-800">{e.nom}</span>
                  <span className="text-ink-400">({e.code})</span>
                </label>
              ))}
            </div>
          )}
          <div className="flex gap-2 pt-2">
            <button type="button" onClick={onClose} className="btn-secondary flex-1">
              Annuler
            </button>
            <button
              type="button"
              onClick={copier}
              disabled={busy || choisis.length === 0}
              className="btn-primary flex-1 disabled:cursor-not-allowed disabled:opacity-50"
            >
              {busy ? 'Copie…' : `Copier (${choisis.length})`}
            </button>
          </div>
        </div>
      )}
    </Modal>
  )
}

/** Carte d'un système d'enseignement : activation + accès à ses éléments. */
function SystemeCard({ systeme, onToggle, onGerer }) {
  const actif = systeme.actif
  return (
    <div className={`card p-5 ${actif ? 'border-2 border-brand-500' : 'border-2 border-red-200'}`}>
      <div className="flex items-start gap-4">
        <span
          className={`inline-flex h-12 w-12 shrink-0 items-center justify-center rounded-xl text-sm font-bold text-white ${
            actif ? 'bg-brand-700' : 'bg-red-700'
          }`}
        >
          {systeme.abbreviation}
        </span>
        <div className="min-w-0 flex-1">
          <h3 className={`text-lg font-bold ${actif ? 'text-ink-900' : 'text-red-800'}`}>{systeme.nom}</h3>
          <p className="text-sm text-ink-500">
            {systeme.code} · {systeme.nb_cycles} Cycles · {systeme.nb_niveaux} Niveaux
          </p>
        </div>
        <button
          type="button"
          onClick={() => onToggle(systeme)}
          className={`shrink-0 rounded-full px-3 py-1 text-xs font-semibold ${
            actif ? 'bg-green-100 text-green-700 hover:bg-green-200' : 'bg-red-100 text-red-700 hover:bg-red-200'
          }`}
          title={actif ? 'Désactiver ce système' : 'Activer ce système'}
        >
          {actif ? 'Actif' : 'Inactif'}
        </button>
      </div>

      {actif ? (
        <div className="mt-4 flex flex-wrap gap-2">
          <button type="button" onClick={() => onGerer(systeme, 'sections')} className="btn-secondary">
            <Icone nom="folder" /> Sections
          </button>
          <button type="button" onClick={() => onGerer(systeme, 'specialites')} className="btn-secondary">
            <Icone nom="sell" /> Séries / Spécialités
          </button>
          <button type="button" onClick={() => onGerer(systeme, 'departements')} className="btn-secondary">
            <Icone nom="account_tree" /> Départements
          </button>
          <button type="button" onClick={() => onGerer(systeme, 'classes')} className="btn-secondary">
            <Icone nom="home" /> Classes
          </button>
        </div>
      ) : (
        <p className="mt-4 flex items-center gap-2 text-sm font-semibold text-red-700">
          <Icone nom="lock" className="!text-[16px]" />
          Système inactif — activez-le avant de gérer ses éléments.
        </p>
      )}
    </div>
  )
}

/** Gestion des sections d'un système. */
function SectionsManager({ systeme }) {
  return (
    <ResourceTable
      title={`Sections — ${systeme.abbreviation}`}
      subtitle="Les sections regroupent les séries / spécialités d'un système."
      resource={`/sections?systeme_id=${systeme.id}`}
      createDefaults={{ systeme_id: systeme.id }}
      // Le nom suffit : l'API en déduit le code et range la section à la suite.
      fields={[{ key: 'nom', label: 'Nom', required: true }]}
      columns={[
        { key: 'nom', label: 'Nom' },
        { key: 'specialites_count', label: 'Spécialités' },
      ]}
    />
  )
}

/** Valeur d'onglet (et de filtre API) des spécialités rattachées à aucune section. */
const SANS_SECTION = 'aucune'

/**
 * Gestion des séries / spécialités d'un système, section par section. Celles qui
 * n'ont pas de section (nées d'un import) ont leur propre onglet, ouvert
 * d'office : sans lui elles existent partout ailleurs mais restent introuvables ici.
 */
function SpecialitesManager({ systeme }) {
  const [sections, setSections] = useState([])
  const [sectionId, setSectionId] = useState(null)
  const [nbSansSection, setNbSansSection] = useState(0)
  const [copie, setCopie] = useState(null)
  const [rafraichir, setRafraichir] = useState(0)
  const { code } = useTenant()
  const { user } = useAuth()
  const peutCopier = code === 'LTM' && Number(user?.accreditation?.id) === 1

  // Convertir une spécialité entière en département (matières transversales).
  // L'API refuse (422) si la spécialité porte des classes ou un référentiel.
  async function transformerEnDepartement(specialite) {
    if (
      !(await confirmAction(
        `Transformer la spécialité « ${specialite.nom} » en département ? Ses matières y seront déplacées. ` +
          'Un département n’a ni classe ni référentiel.',
        { confirmText: 'Transformer' },
      ))
    ) {
      return
    }
    try {
      await api.post(`/specialites/${specialite.id}/transformer-en-departement`)
      notify('Spécialité transformée en département.', { icon: 'success' })
      setRafraichir((n) => n + 1)
    } catch (error) {
      notify(error.response?.data?.message ?? 'Transformation impossible.', { icon: 'error' })
    }
  }

  useEffect(() => {
    Promise.all([
      api.get(`/sections?systeme_id=${systeme.id}`),
      api.get(`/specialites?section_id=${SANS_SECTION}`),
    ])
      .then(([{ data }, { data: orphelines }]) => {
        const liste = Array.isArray(data) ? data : (data.data ?? [])
        const nb = orphelines.total ?? 0
        setSections(liste)
        setNbSansSection(nb)
        if (liste.length > 0) setSectionId((actuel) => actuel ?? (nb > 0 ? SANS_SECTION : liste[0].id))
      })
      .catch(() => notify('Chargement des sections impossible.', { icon: 'error' }))
  }, [systeme.id])

  if (sections.length === 0) {
    return (
      <p className="rounded-xl border border-ink-100 bg-ink-50 px-4 py-6 text-center text-sm text-ink-500">
        Aucune section pour ce système. Créez d'abord une section (bouton « Sections ») avant d'y
        rattacher des spécialités.
      </p>
    )
  }

  return (
    <div className="space-y-4">
      <div className="flex flex-wrap items-center gap-2">
        <span className="text-sm font-medium text-ink-600">Section :</span>
        {sections.map((s) => (
          <button
            key={s.id}
            type="button"
            onClick={() => setSectionId(s.id)}
            className={sectionId === s.id ? 'btn-primary' : 'btn-secondary'}
          >
            {s.nom}
          </button>
        ))}
        {nbSansSection > 0 && (
          <button
            type="button"
            onClick={() => setSectionId(SANS_SECTION)}
            className={sectionId === SANS_SECTION ? 'btn-primary' : 'btn-secondary'}
          >
            Sans section
          </button>
        )}
      </div>

      {sectionId === SANS_SECTION && (
        <p className="rounded-xl border border-ink-100 bg-ink-50 px-4 py-3 text-sm text-ink-600">
          Ces spécialités ne sont rattachées à aucune section. Cochez-les, puis « Définir une valeur… » →
          Section pour les ranger au bon endroit.
        </p>
      )}

      {sectionId && (
        <ResourceTable
          key={`${sectionId}-${rafraichir}`}
          title={`Séries / Spécialités — ${sections.find((s) => s.id === sectionId)?.nom ?? 'Sans section'}`}
          resource={`/specialites?section_id=${sectionId}`}
          createDefaults={sectionId === SANS_SECTION ? {} : { section_id: sectionId }}
          bulkConfig={{
            deleteEndpoint: '/specialites/bulk-delete',
            updateEndpoint: '/specialites/bulk-update',
            champs: ['section_id'],
          }}
          fields={[
            { key: 'code', label: 'Code', required: true },
            { key: 'nom', label: 'Nom', required: true },
            {
              key: 'section_id',
              label: 'Section',
              type: 'select',
              optionsUrl: `/sections?systeme_id=${systeme.id}`,
              optionLabel: 'nom',
            },
          ]}
          columns={[
            { key: 'code', label: 'Code' },
            { key: 'nom', label: 'Nom' },
            { key: 'modules_count', label: 'Modules' },
          ]}
          extraRowActions={(row) => (
            <>
              <button
                type="button"
                onClick={() => transformerEnDepartement(row)}
                className="btn-ghost"
                title="Transformer cette spécialité en département"
              >
                → Département
              </button>
              {peutCopier && (
                <button
                  type="button"
                  onClick={() => setCopie(row)}
                  className="btn-ghost"
                  title="Copier les modules vers d'autres établissements"
                >
                  Copier
                </button>
              )}
            </>
          )}
        />
      )}

      {copie && <CopierModulesModal specialite={copie} onClose={() => setCopie(null)} />}
    </div>
  )
}

/**
 * Gestion des départements d'un système, section par section. Un département est
 * un groupe de matières transversales (parallèle à la spécialité) : il n'a ni
 * classe ni référentiel. Les matières se rattachent depuis l'écran « Matières ».
 */
function DepartementsManager({ systeme }) {
  const [sections, setSections] = useState([])
  const [sectionId, setSectionId] = useState(null)
  const [nbSansSection, setNbSansSection] = useState(0)
  const [rafraichir, setRafraichir] = useState(0)

  useEffect(() => {
    Promise.all([
      api.get(`/sections?systeme_id=${systeme.id}`),
      api.get(`/departements?section_id=${SANS_SECTION}`),
    ])
      .then(([{ data }, { data: orphelins }]) => {
        const liste = Array.isArray(data) ? data : (data.data ?? [])
        const nb = orphelins.total ?? 0
        setSections(liste)
        setNbSansSection(nb)
        if (liste.length > 0) setSectionId((actuel) => actuel ?? (nb > 0 ? SANS_SECTION : liste[0].id))
      })
      .catch(() => notify('Chargement des sections impossible.', { icon: 'error' }))
  }, [systeme.id])

  // Convertir un département entier en spécialité (sans perte : un département
  // n'a ni classe ni référentiel).
  async function transformerEnSpecialite(departement) {
    if (
      !(await confirmAction(
        `Transformer le département « ${departement.nom} » en spécialité ? Ses matières y seront déplacées.`,
        { confirmText: 'Transformer' },
      ))
    ) {
      return
    }
    try {
      await api.post(`/departements/${departement.id}/transformer-en-specialite`)
      notify('Département transformé en spécialité.', { icon: 'success' })
      setRafraichir((n) => n + 1)
    } catch (error) {
      notify(error.response?.data?.message ?? 'Transformation impossible.', { icon: 'error' })
    }
  }

  if (sections.length === 0) {
    return (
      <p className="rounded-xl border border-ink-100 bg-ink-50 px-4 py-6 text-center text-sm text-ink-500">
        Aucune section pour ce système. Créez d'abord une section (bouton « Sections ») avant d'y
        rattacher des départements.
      </p>
    )
  }

  return (
    <div className="space-y-4">
      <div className="flex flex-wrap items-center gap-2">
        <span className="text-sm font-medium text-ink-600">Section :</span>
        {sections.map((s) => (
          <button
            key={s.id}
            type="button"
            onClick={() => setSectionId(s.id)}
            className={sectionId === s.id ? 'btn-primary' : 'btn-secondary'}
          >
            {s.nom}
          </button>
        ))}
        {nbSansSection > 0 && (
          <button
            type="button"
            onClick={() => setSectionId(SANS_SECTION)}
            className={sectionId === SANS_SECTION ? 'btn-primary' : 'btn-secondary'}
          >
            Sans section
          </button>
        )}
      </div>

      {sectionId && (
        <ResourceTable
          key={`${sectionId}-${rafraichir}`}
          title={`Départements — ${sections.find((s) => s.id === sectionId)?.nom ?? 'Sans section'}`}
          subtitle="Un département regroupe des matières transversales. Il n'a ni classe ni référentiel ; rattachez ses matières depuis l'écran « Matières »."
          resource={`/departements?section_id=${sectionId}`}
          createDefaults={sectionId === SANS_SECTION ? {} : { section_id: sectionId }}
          bulkConfig={{
            deleteEndpoint: '/departements/bulk-delete',
            updateEndpoint: '/departements/bulk-update',
            champs: ['section_id'],
          }}
          fields={[
            { key: 'code', label: 'Code', required: true },
            { key: 'nom', label: 'Nom', required: true },
            {
              key: 'section_id',
              label: 'Section',
              type: 'select',
              optionsUrl: `/sections?systeme_id=${systeme.id}`,
              optionLabel: 'nom',
            },
          ]}
          columns={[
            { key: 'code', label: 'Code' },
            { key: 'nom', label: 'Nom' },
            { key: 'disciplines_count', label: 'Matières' },
          ]}
          extraRowActions={(row) => (
            <button
              type="button"
              onClick={() => transformerEnSpecialite(row)}
              className="btn-ghost"
              title="Transformer ce département en spécialité"
            >
              → Spécialité
            </button>
          )}
        />
      )}
    </div>
  )
}

/**
 * Structure de l'établissement : Système → Section → Spécialité → Classe.
 *
 * L'écran liste les systèmes d'enseignement (catalogue commun : EGF, ETF, EGA,
 * ETA). Chaque établissement n'active que ceux qu'il utilise ; un système actif
 * donne accès à ses sections, ses séries / spécialités et ses classes.
 */
export default function StructurePage() {
  const navigate = useNavigate()
  const [systemes, setSystemes] = useState([])
  const [loading, setLoading] = useState(true)
  const [erreur, setErreur] = useState(null)
  // null = grille ; { systeme, type } = gestionnaire ouvert.
  const [gestion, setGestion] = useState(null)

  async function charger() {
    setLoading(true)
    setErreur(null)
    try {
      const { data } = await api.get('/systemes')
      setSystemes(Array.isArray(data) ? data : (data.data ?? []))
    } catch {
      setErreur('Impossible de charger les systèmes.')
    } finally {
      setLoading(false)
    }
  }

  useEffect(() => {
    charger()
  }, [])

  async function basculer(systeme) {
    const action = systeme.actif ? 'desactiver' : 'activer'
    if (
      systeme.actif &&
      !(await confirmAction(
        `Désactiver « ${systeme.nom} » ? Ses sections et spécialités ne seront plus gérables tant qu'il n'est pas réactivé.`,
        { confirmText: 'Désactiver' },
      ))
    ) {
      return
    }
    try {
      await api.patch(`/systemes/${systeme.id}/${action}`)
      await charger()
    } catch (error) {
      notify(error.response?.data?.message ?? 'Action impossible.', { icon: 'error' })
    }
  }

  function gerer(systeme, type) {
    if (type === 'classes') {
      navigate('/classes')
      return
    }
    setGestion({ systeme, type })
  }

  // Vue gestionnaire (sections ou spécialités d'un système).
  if (gestion) {
    const { systeme, type } = gestion
    return (
      <div>
        <div className="mb-4 flex items-center justify-between gap-3">
          <button type="button" onClick={() => setGestion(null)} className="btn-secondary">
            <Icone nom="arrow_back" /> Structure
          </button>
          <span className="rounded-full bg-brand-50 px-3 py-1 text-sm font-semibold text-brand-800">
            {systeme.abbreviation} · {systeme.nom}
          </span>
        </div>
        {type === 'sections' ? (
          <SectionsManager systeme={systeme} />
        ) : type === 'departements' ? (
          <DepartementsManager systeme={systeme} />
        ) : (
          <SpecialitesManager systeme={systeme} />
        )}
      </div>
    )
  }

  // Grille des systèmes.
  return (
    <div>
      <div className="mb-4 flex items-center justify-between gap-3">
        <h1 className="page-title">Structure de l'établissement</h1>
        <button type="button" onClick={() => navigate('/configuration')} className="btn-secondary">
          <Icone nom="arrow_back" /> Centre de paramétrage
        </button>
      </div>

      {loading ? (
        <p className="text-sm text-ink-500">Chargement…</p>
      ) : erreur ? (
        <div
          role="alert"
          className="flex items-center justify-between gap-3 rounded-2xl border border-red-200 bg-red-50 px-4 py-3 text-sm font-medium text-red-700"
        >
          <span>{erreur}</span>
          <button type="button" onClick={charger} className="btn-secondary px-2.5 py-1 text-xs">
            Réessayer
          </button>
        </div>
      ) : (
        <div className="space-y-4">
          {systemes.map((systeme) => (
            <SystemeCard key={systeme.id} systeme={systeme} onToggle={basculer} onGerer={gerer} />
          ))}
        </div>
      )}
    </div>
  )
}
