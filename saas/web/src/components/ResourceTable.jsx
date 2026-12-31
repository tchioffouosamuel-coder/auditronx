import SelectField from './SelectField'
import { useEffect, useMemo, useState } from 'react'
import Select from 'react-select'
import api from '../lib/api'
import { formatDate } from '../lib/datetime'
import { confirmAction, notify } from '../lib/swal'
import DataTable from './DataTable'
import Modal from './Modal'
import PasswordInput from './PasswordInput'

/** Styles react-select alignés sur l'utilitaire `.field` (cf. index.css). */
const SELECT_STYLES = {
  control: (base, state) => ({
    ...base,
    // Hauteur de `.field` (px-3 py-2.5 text-sm) : une liste déroulante plus
    // haute que les champs texte voisins désaligne toute la colonne.
    minHeight: '2.625rem',
    borderRadius: '0.75rem',
    borderColor: state.isFocused ? 'var(--color-brand-500)' : 'var(--color-brand-200)',
    boxShadow: 'none',
    '&:hover': { borderColor: 'var(--color-brand-300)' },
  }),
  option: (base, state) => ({
    ...base,
    backgroundColor: state.isSelected
      ? 'var(--color-brand-700)'
      : state.isFocused
        ? 'var(--color-brand-50)'
        : 'white',
    color: state.isSelected ? 'white' : 'var(--color-ink-900)',
  }),
  menu: (base) => ({
    ...base,
    zIndex: 50,
    borderRadius: '0.75rem',
    overflow: 'hidden',
    border: '1px solid var(--color-brand-200)',
  }),
  // Le menu est porté dans <body> (menuPortalTarget) : il sort du conteneur
  // scrollable de la modale, donc le défilement de la liste ne déclenche plus
  // le scroll de la modale (le « double scroll » qui bloquait la sélection).
  menuPortal: (base) => ({ ...base, zIndex: 9999 }),
  placeholder: (base) => ({ ...base, color: 'var(--color-ink-300)' }),
}

/** Garde-fou : plafonne le nombre d'allers-retours si l'API pagine à l'infini. */
const MAX_PAGES = 100

/**
 * Récupère l'intégralité d'une ressource en suivant la pagination Laravel.
 *
 * La recherche, le tri et la pagination de `DataTable` travaillent sur le
 * tableau déjà en mémoire : ne lire que la première page revenait à chercher
 * dans les 25 (ou 50) premières lignes seulement — un enseignant classé après
 * la lettre B ressortait en « 0 résultat » alors qu'il existe bien en base.
 * Les listes déroulantes souffraient du même tronquage. On agrège donc toutes
 * les pages avant d'afficher.
 */
async function fetchAllPages(url) {
  const all = []
  let page = 1
  let lastPage = 1

  do {
    const { data } = await api.get(url, { params: { page } })

    if (Array.isArray(data)) {
      all.push(...data)
      break
    }

    all.push(...(data.data ?? []))
    lastPage = Number(data.last_page ?? 1)
    page += 1
  } while (page <= lastPage && page <= MAX_PAGES)

  return all
}

function Icone({ nom, className = '' }) {
  return (
    <span aria-hidden="true" className={`material-symbols-rounded text-[18px] ${className}`}>
      {nom}
    </span>
  )
}

/** Choix « aucune valeur » d'un filtre ; ne peut pas être un identifiant. */
const AUCUN = '__aucun__'

/** Valeurs distinctes d'un filtre parmi les lignes chargées, triées par libellé. */
function optionsDeFiltre(filtre, rows) {
  const libelles = new Map()
  for (const row of rows) for (const v of filtre.valeurs(row)) libelles.set(String(v.valeur), v.libelle)
  return [...libelles]
    .map(([valeur, libelle]) => ({ valeur, libelle }))
    .sort((a, b) => a.libelle.localeCompare(b.libelle, 'fr', { numeric: true }))
}

/**
 * Table CRUD générique pilotée par un schéma de champs — évite de réécrire le
 * même boilerplate (liste, création, édition, suppression) pour chaque module
 * de gestion simple (classes, disciplines, féries, accréditations, ...).
 *
 * `fields`: [{ key, label, type: 'text'|'number'|'select', options?, optionsUrl?,
 *              optionLabel?, required?, toForm?(value),
 *              renderInput?({ value, setValue, values, erreur }) }]
 * `columns`: [{ key, label, render?(row) }] — par défaut dérivées de `fields`.
 *
 * `toForm` normalise la valeur lue sur la ligne avant de pré-remplir le
 * formulaire d'édition : une colonne SQL `time` revient en « 08:10:00 » alors
 * que l'API n'accepte que « 08:10 », et une liste déroulante ne retrouvait
 * donc pas son option.
 */
export default function ResourceTable({
  title,
  subtitle,
  createLabel = 'Nouveau',
  resource,
  fields,
  columns,
  idKey = 'id',
  extraRowActions,
  pollIntervalMs = 0,
  /*
    Actions groupées, optionnelles. Fourni, une colonne de sélection et une
    barre d'actions apparaissent (supprimer en lot, poser une même valeur de
    colonne sur toute la sélection).
    { deleteEndpoint, updateEndpoint, champs: [clés de `fields` modifiables en lot] }
  */
  bulkConfig,
  // Filtre d'affichage optionnel : masque certaines lignes chargées (ex. une
  // accréditation système qu'on ne gère pas comme les autres).
  filterRows,
  /*
    Listes déroulantes de filtrage au-dessus du tableau, cumulables. Leurs
    choix viennent des lignes chargées ; `aucun` nomme celles sans valeur.
    [{ cle, label, tous, aucun, valeurs(row) → [{ valeur, libelle }] }]
  */
  filtres = [],
  // Clic sur une ligne (hors actions) : à la charge de l'appelant (ex. ouvrir
  // la liste des élèves d'une classe).
  onRowClick,
  // Autorise la suppression ligne par ligne. Rendant `false`, le bouton
  // Supprimer de la ligne n'est pas affiché (ex. un compte administrateur).
  canDelete,
  // Valeurs posées d'office sur chaque création (ex. { systeme_id: 5 }) : un
  // rattachement imposé par le contexte, qui n'a pas de champ dans le
  // formulaire. En édition, la valeur de la ligne prime.
  createDefaults,
  // Appelé avec les lignes à chaque chargement (ex. un résumé au-dessus du tableau).
  onLoaded,
  // Ce qu'une suppression emporte avec elle, rappelé dans la confirmation.
  avertissementSuppression,
}) {
  const [rows, setRows] = useState([])
  const [choix, setChoix] = useState({}) // filtre → valeur retenue
  const [loading, setLoading] = useState(true)
  const [error, setError] = useState(null)
  const [editing, setEditing] = useState(null) // null = fermé, {} = création, {...} = édition
  const [formValues, setFormValues] = useState({})
  const [formErrors, setFormErrors] = useState({})
  const [enregistrement, setEnregistrement] = useState(false)
  const [optionsByField, setOptionsByField] = useState({})
  // Sélection multiple (ids), et l'état de la modale « définir une valeur ».
  const [selectedIds, setSelectedIds] = useState(() => new Set())
  const [bulkEdition, setBulkEdition] = useState(null) // null = fermé, { champ, valeur }
  const [bulkBusy, setBulkBusy] = useState(false)

  const optionsFiltres = useMemo(
    () => Object.fromEntries(filtres.map((f) => [f.cle, optionsDeFiltre(f, rows)])),
    // eslint-disable-next-line react-hooks/exhaustive-deps
    [rows],
  )
  const lignesAffichees = rows.filter(
    (row) =>
      (!filterRows || filterRows(row)) &&
      filtres.every((f) => {
        const voulu = choix[f.cle]
        if (!voulu) return true
        const valeurs = f.valeurs(row)
        return voulu === AUCUN ? valeurs.length === 0 : valeurs.some((v) => String(v.valeur) === voulu)
      }),
  )

  // Les colonnes d'un champ `type: 'date'` s'affichent en JJ-MM-AAAA (sauf si
  // la page fournit déjà son propre `render`).
  const displayColumns = (columns ?? fields.map((f) => ({ key: f.key, label: f.label }))).map((c) => {
    if (c.render) return c
    const champ = fields.find((f) => f.key === c.key)
    if (champ?.type === 'date') return { ...c, render: (row) => formatDate(row[c.key]) }
    return c
  })

  // `resource` peut porter une query string de filtre (ex. « /eleves?classe_id=5 »)
  // pour la liste. Les URL par ligne (créer, éditer, supprimer) doivent partir
  // du chemin seul : « /eleves?classe_id=5/123 » viserait « /eleves » sans id.
  const baseResource = resource.split('?')[0]

  async function load(silent = false) {
    if (!silent) setLoading(true)
    setError(null)
    try {
      const lignes = await fetchAllPages(resource)
      setRows(lignes)
      onLoaded?.(lignes)
    } catch {
      setError("Impossible de charger les données.")
    } finally {
      setLoading(false)
    }
  }

  useEffect(() => {
    load()
    if (!pollIntervalMs) return undefined
    const timer = setInterval(() => load(true), pollIntervalMs)
    return () => clearInterval(timer)
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [resource, pollIntervalMs])

  // Les lignes rechargées (après suppression, filtre, création) peuvent ne
  // plus contenir des ids cochés : on purge la sélection de ce qui a disparu,
  // sinon un bulk porterait sur des ids fantômes.
  useEffect(() => {
    setSelectedIds((prev) => {
      if (prev.size === 0) return prev
      const presents = new Set(rows.map((r) => r[idKey]))
      const next = new Set([...prev].filter((id) => presents.has(id)))
      return next.size === prev.size ? prev : next
    })
  }, [rows, idKey])

  useEffect(() => {
    fields
      .filter((f) => f.type === 'select' && f.optionsUrl)
      .forEach((f) => {
        fetchAllPages(f.optionsUrl).then((list) => {
          setOptionsByField((prev) => ({ ...prev, [f.key]: list }))
        })
      })
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [])

  function openCreate() {
    setFormValues({ ...(createDefaults ?? {}) })
    setFormErrors({})
    setEditing({})
  }

  function openEdit(row) {
    setFormValues(
      fields.reduce(
        (acc, f) => (f.toForm ? { ...acc, [f.key]: f.toForm(row[f.key]) } : acc),
        { ...row },
      ),
    )
    setFormErrors({})
    setEditing(row)
  }

  async function handleDelete(row) {
    if (!(await confirmAction([`Supprimer ${row.nom_complet ?? row.nom ?? 'cette ligne'} ?`, avertissementSuppression].filter(Boolean).join(' '), { confirmText: 'Supprimer' }))) return

    /*
      La suppression partait sans `catch` : un refus de l'API (contrainte de
      clé étrangère, droits insuffisants) ne laissait aucune trace à l'écran,
      la ligne restait là et on recliquait sans comprendre.
    */
    try {
      await api.delete(`${baseResource}/${row[idKey]}`)
    } catch (err) {
      notify(
        err.response?.data?.message ?? 'Suppression impossible. La ligne est peut-être utilisée ailleurs.',
        { title: 'Échec de la suppression', icon: 'error' },
      )
      return
    }

    load()
  }

  /* -------- Sélection multiple et actions groupées -------- */

  function toggleRow(id) {
    setSelectedIds((prev) => {
      const next = new Set(prev)
      if (next.has(id)) next.delete(id)
      else next.add(id)
      return next
    })
  }

  function toggleFiltered(ids, coche) {
    setSelectedIds((prev) => {
      const next = new Set(prev)
      ids.forEach((id) => (coche ? next.add(id) : next.delete(id)))
      return next
    })
  }

  function clearSelection() {
    setSelectedIds(new Set())
  }

  async function bulkDelete() {
    const ids = [...selectedIds]
    if (
      !(await confirmAction([`Supprimer ${ids.length} ligne(s) ?`, avertissementSuppression].filter(Boolean).join(' '), {
        confirmText: 'Supprimer',
      }))
    )
      return

    setBulkBusy(true)
    try {
      await api.post(bulkConfig.deleteEndpoint, { ids })
      clearSelection()
      notify(`${ids.length} ligne(s) supprimée(s).`, { icon: 'success' })
      load()
    } catch (err) {
      notify(err.response?.data?.message ?? 'Suppression groupée impossible.', {
        title: 'Échec',
        icon: 'error',
      })
    } finally {
      setBulkBusy(false)
    }
  }

  async function bulkUpdateSubmit(e) {
    e.preventDefault()
    const ids = [...selectedIds]
    setBulkBusy(true)
    try {
      await api.post(bulkConfig.updateEndpoint, {
        ids,
        champ: bulkEdition.champ,
        valeur: bulkEdition.valeur === '' ? null : bulkEdition.valeur,
      })
      setBulkEdition(null)
      clearSelection()
      notify(`${ids.length} ligne(s) mise(s) à jour.`, { icon: 'success' })
      load()
    } catch (err) {
      notify(err.response?.data?.message ?? 'Mise à jour groupée impossible.', {
        title: 'Échec',
        icon: 'error',
      })
    } finally {
      setBulkBusy(false)
    }
  }

  async function handleSubmit(e) {
    e.preventDefault()
    setFormErrors({})
    setEnregistrement(true)
    try {
      if (editing[idKey]) {
        await api.put(`${baseResource}/${editing[idKey]}`, formValues)
      } else {
        await api.post(baseResource, formValues)
      }
      setEditing(null)
      load()
    } catch (err) {
      const erreurs = err.response?.data?.errors ?? {}
      setFormErrors(erreurs)

      // Une erreur sans détail par champ (409, 500, réseau) n'affichait rien :
      // le formulaire semblait simplement ne pas réagir au clic.
      if (Object.keys(erreurs).length === 0) {
        notify(err.response?.data?.message ?? "L'enregistrement a échoué.", {
          title: 'Échec',
          icon: 'error',
        })
      }
    } finally {
      setEnregistrement(false)
    }
  }

  return (
    <div>
      <div className="mb-4 flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
        {title && (
          <div>
            <h1 className="page-title">{title}</h1>
            {subtitle && <p className="page-subtitle">{subtitle}</p>}
          </div>
        )}
        <button onClick={openCreate} className="btn-primary sm:ml-auto">
          <Icone nom="add" />
          {createLabel}
        </button>
      </div>

      {error && (
        <div
          role="alert"
          className="mb-4 flex items-center justify-between gap-3 rounded-2xl border border-red-200 bg-red-50 px-4 py-3 text-sm font-medium text-red-700"
        >
          <span className="flex items-center gap-2">
            <Icone nom="cloud_off" />
            {error}
          </span>
          {/* Un rechargement à portée de clic : sinon la seule issue est de
              recharger la page entière et de reperdre le contexte. */}
          <button type="button" onClick={load} className="btn-secondary px-2.5 py-1 text-xs">
            Réessayer
          </button>
        </div>
      )}

      {filtres.length > 0 && (
        <div className="mb-4 flex flex-wrap items-end gap-3">
          {filtres.map((f) => (
            <label key={f.cle} className="text-sm">
              <span className="mb-1 block text-ink-700">{f.label}</span>
              <SelectField
                value={choix[f.cle] ?? ''}
                onChange={(e) => {
                  setChoix((c) => ({ ...c, [f.cle]: e.target.value }))
                  // Une ligne cochée puis masquée subirait l'action groupée à l'insu de tous.
                  clearSelection()
                }}
                className="w-72 max-w-full"
              >
                <option value="">{f.tous}</option>
                <option value={AUCUN}>{f.aucun}</option>
                {optionsFiltres[f.cle].map((o) => (
                  <option key={o.valeur} value={o.valeur}>{o.libelle}</option>
                ))}
              </SelectField>
            </label>
          ))}
          {filtres.some((f) => choix[f.cle]) && (
            <button
              type="button"
              onClick={() => {
                setChoix({})
                clearSelection()
              }}
              className="btn-ghost"
            >
              Effacer les filtres
            </button>
          )}
        </div>
      )}

      {bulkConfig && selectedIds.size > 0 && (
        <div className="mb-3 flex flex-wrap items-center gap-2 rounded-2xl border border-brand-200 bg-brand-50 px-4 py-2.5 text-sm">
          <span className="font-semibold text-brand-900">
            {selectedIds.size} sélectionné{selectedIds.size > 1 ? 's' : ''}
          </span>
          <span className="mx-1 h-4 w-px bg-brand-200" aria-hidden="true" />
          {bulkConfig.champs?.length > 0 && (
            <button
              type="button"
              disabled={bulkBusy}
              onClick={() => setBulkEdition({ champ: bulkConfig.champs[0], valeur: '' })}
              className="btn-secondary px-3 py-1.5 text-xs disabled:opacity-50"
            >
              Définir une valeur…
            </button>
          )}
          {/*
            Actions groupées propres à la page (ex. « Transférer vers une
            classe ») : la page gère sa propre modale, on lui passe la
            sélection et de quoi la vider / recharger après coup.
          */}
          {(bulkConfig.customActions ?? []).map((action) => (
            <button
              key={action.label}
              type="button"
              disabled={bulkBusy}
              onClick={() =>
                action.onClick([...selectedIds], { clearSelection, reload: load })
              }
              className="btn-secondary px-3 py-1.5 text-xs disabled:opacity-50"
            >
              {action.label}
            </button>
          ))}
          {bulkConfig.deleteEndpoint && (
            <button
              type="button"
              disabled={bulkBusy}
              onClick={bulkDelete}
              className="rounded-lg border border-red-200 px-3 py-1.5 text-xs font-medium text-red-700 hover:bg-red-50 disabled:opacity-50"
            >
              Supprimer
            </button>
          )}
          <button
            type="button"
            onClick={clearSelection}
            className="ml-auto text-xs text-ink-500 hover:underline"
          >
            Tout désélectionner
          </button>
        </div>
      )}

      <DataTable
        columns={displayColumns}
        rows={lignesAffichees}
        onRowClick={onRowClick}
        idKey={idKey}
        loading={loading}
        selection={
          bulkConfig
            ? {
                selectedIds,
                onToggleRow: toggleRow,
                onToggleFiltered: toggleFiltered,
              }
            : undefined
        }
        renderActions={(row) => (
          <span className="inline-flex items-center gap-1">
            {extraRowActions?.(row)}
            {/*
              « Éditer » / « Suppr. » étaient deux libellés texte collés l'un à
              l'autre : cible tactile étroite et risque de cliquer la
              suppression en visant l'édition. Boutons icônes espacés, avec
              libellé accessible et couleur distincte pour l'action destructive.
            */}
            <button
              onClick={() => openEdit(row)}
              aria-label="Éditer"
              title="Éditer"
              className="rounded-lg p-1.5 text-ink-400 transition hover:bg-brand-50 hover:text-brand-700"
            >
              <Icone nom="edit" />
            </button>
            {(canDelete ? canDelete(row) : true) && (
              <button
                onClick={() => handleDelete(row)}
                aria-label="Supprimer"
                title="Supprimer"
                className="rounded-lg p-1.5 text-ink-400 transition hover:bg-red-50 hover:text-red-600"
              >
                <Icone nom="delete" />
              </button>
            )}
          </span>
        )}
      />

      {editing && (
        <Modal
          title={editing[idKey] ? 'Modifier' : 'Créer'}
          onClose={() => setEditing(null)}
        >
          <form onSubmit={handleSubmit}>
            {/* `createOnly` : champ visible à la seule création (ex. la classe
                d'inscription d'un nouvel élève). `editOnly` : l'inverse, visible
                à la seule édition. */}
            {fields
              .filter(
                (f) =>
                  (!f.createOnly || !editing[idKey]) &&
                  (!f.editOnly || editing[idKey]),
              )
              .map((f) =>
              f.type === 'checkbox' ? (
                <label
                  key={f.key}
                  className="mb-3 flex cursor-pointer items-center gap-2 text-sm"
                >
                  <input
                    type="checkbox"
                    checked={!!formValues[f.key]}
                    onChange={(e) => setFormValues((v) => ({ ...v, [f.key]: e.target.checked }))}
                    className="h-4 w-4 rounded border-brand-200 text-brand-700 accent-brand-700"
                  />
                  <span className="font-medium text-ink-700">{f.label}</span>
                </label>
              ) : (
                <label key={f.key} className="mb-3 block text-sm">
                  <span className="field-label">
                    {f.label}
                    {f.required && (
                      <span aria-hidden="true" className="ml-0.5 text-gold-600">
                        *
                      </span>
                    )}
                  </span>
                  {f.renderInput ? (
                    /*
                      Échappatoire pour un champ qui ne se résume pas à une
                      saisie libre — le matricule national, par exemple, se
                      cherche dans un registre externe avant d'être recopié.
                      Le schéma reste déclaratif pour tous les autres.
                    */
                    f.renderInput({
                      value: formValues[f.key] ?? '',
                      setValue: (valeur) => setFormValues((v) => ({ ...v, [f.key]: valeur })),
                      values: formValues,
                      erreur: !!formErrors[f.key],
                    })
                  ) : f.type === 'select' ? (
                    (() => {
                      const rawOptions = f.options ?? optionsByField[f.key] ?? []
                      const selectOptions = rawOptions.map((opt) => ({
                        value: opt.id ?? opt.value,
                        label: opt.label ?? (f.optionLabel ? opt[f.optionLabel] : opt.nom ?? opt.label),
                      }))
                      const current = formValues[f.key] ?? ''
                      const selected = selectOptions.find((o) => String(o.value) === String(current)) ?? null

                      return (
                        <Select
                          inputId={`field-${f.key}`}
                          styles={SELECT_STYLES}
                          menuPortalTarget={typeof document !== 'undefined' ? document.body : undefined}
                          menuPosition="fixed"
                          isClearable={!f.required}
                          placeholder="Rechercher…"
                          noOptionsMessage={() => 'Aucun résultat'}
                          options={selectOptions}
                          value={selected}
                          onChange={(opt) => setFormValues((v) => ({ ...v, [f.key]: opt?.value ?? '' }))}
                        />
                      )
                    })()
                  ) : f.type === 'password' ? (
                    <PasswordInput
                      required={f.required}
                      placeholder={f.placeholder}
                      aria-invalid={formErrors[f.key] ? true : undefined}
                      value={formValues[f.key] ?? ''}
                      onChange={(e) => setFormValues((v) => ({ ...v, [f.key]: e.target.value }))}
                      className="field w-full"
                    />
                  ) : (
                    <input
                      type={f.type ?? 'text'}
                      required={f.required}
                      placeholder={f.placeholder}
                      aria-invalid={formErrors[f.key] ? true : undefined}
                      value={formValues[f.key] ?? ''}
                      onChange={(e) => setFormValues((v) => ({ ...v, [f.key]: e.target.value }))}
                      /* `field` ne porte pas `w-full` (il sert aussi aux
                         filtres compacts) : sans lui les champs texte de la
                         modale s'affichaient à la largeur par défaut du
                         navigateur, deux fois plus étroits que les listes
                         déroulantes juste au-dessus. */
                      className={`field w-full ${formErrors[f.key] ? 'border-red-300' : ''}`}
                    />
                  )}
                  {formErrors[f.key] && (
                    <span className="mt-1 flex items-center gap-1 text-xs font-medium text-red-600">
                      <Icone nom="error" className="text-[14px]" />
                      {formErrors[f.key][0]}
                    </span>
                  )}
                </label>
              ),
            )}

            <div className="mt-5 flex gap-2 border-t border-ink-100 pt-4">
              <button
                type="button"
                onClick={() => setEditing(null)}
                className="btn-secondary flex-1"
              >
                Annuler
              </button>
              {/*
                Le bouton n'avait aucun état d'envoi : sur une connexion lente
                rien ne bougeait après le clic, et un second clic créait un
                doublon.
              */}
              <button type="submit" disabled={enregistrement} className="btn-primary flex-1">
                {enregistrement && (
                  <span
                    aria-hidden="true"
                    className="h-4 w-4 animate-spin rounded-full border-2 border-white/40 border-t-white"
                  />
                )}
                {enregistrement ? 'Enregistrement…' : 'Enregistrer'}
              </button>
            </div>
          </form>
        </Modal>
      )}

      {bulkEdition &&
        (() => {
          const champ = fields.find((f) => f.key === bulkEdition.champ)
          const rawOptions = champ?.options ?? optionsByField[bulkEdition.champ] ?? []
          const selectOptions = rawOptions.map((opt) => ({
            value: opt.id ?? opt.value,
            label: opt.label ?? (champ?.optionLabel ? opt[champ.optionLabel] : (opt.nom ?? opt.label)),
          }))
          const selected =
            selectOptions.find((o) => String(o.value) === String(bulkEdition.valeur)) ?? null
          const setValeur = (valeur) => setBulkEdition((b) => ({ ...b, valeur }))

          return (
            <Modal title={`Définir une valeur · ${selectedIds.size} ligne(s)`} onClose={() => setBulkEdition(null)}>
              <form onSubmit={bulkUpdateSubmit}>
                <label className="mb-3 block text-sm">
                  <span className="field-label">Colonne</span>
                  <SelectField
                    value={bulkEdition.champ}
                    onChange={(e) => setBulkEdition({ champ: e.target.value, valeur: '' })}
                    className="field w-full"
                  >
                    {bulkConfig.champs.map((cle) => (
                      <option key={cle} value={cle}>
                        {fields.find((f) => f.key === cle)?.label ?? cle}
                      </option>
                    ))}
                  </SelectField>
                </label>

                <label className="mb-3 block text-sm">
                  <span className="field-label">Nouvelle valeur</span>
                  {champ?.renderInput ? (
                    champ.renderInput({
                      value: bulkEdition.valeur,
                      setValue: setValeur,
                      values: {},
                      erreur: false,
                    })
                  ) : champ?.type === 'checkbox' ? (
                    <SelectField
                      required
                      value={bulkEdition.valeur}
                      onChange={(e) => setValeur(e.target.value)}
                      className="field w-full"
                    >
                      <option value="">Choisir…</option>
                      <option value="1">Oui</option>
                      <option value="0">Non</option>
                    </SelectField>
                  ) : champ?.type === 'select' ? (
                    <Select
                      inputId="bulk-valeur"
                      styles={SELECT_STYLES}
                      menuPortalTarget={typeof document !== 'undefined' ? document.body : undefined}
                      menuPosition="fixed"
                      isClearable
                      placeholder="Rechercher…"
                      noOptionsMessage={() => 'Aucun résultat'}
                      options={selectOptions}
                      value={selected}
                      onChange={(opt) => setValeur(opt?.value ?? '')}
                    />
                  ) : (
                    <input
                      type={champ?.type ?? 'text'}
                      value={bulkEdition.valeur}
                      onChange={(e) => setValeur(e.target.value)}
                      placeholder="laisser vide = effacer la valeur"
                      className="field w-full"
                    />
                  )}
                  <span className="mt-1 block text-xs text-ink-400">
                    Appliquée telle quelle aux {selectedIds.size} ligne(s) sélectionnée(s)
                    {champ?.renderInput ? ' : elle remplace la liste actuelle, une liste vide retire tout.' : '.'}
                  </span>
                </label>

                <div className="mt-5 flex gap-2 border-t border-ink-100 pt-4">
                  <button
                    type="button"
                    onClick={() => setBulkEdition(null)}
                    className="btn-secondary flex-1"
                  >
                    Annuler
                  </button>
                  <button type="submit" disabled={bulkBusy} className="btn-primary flex-1">
                    {bulkBusy ? 'Application…' : 'Appliquer'}
                  </button>
                </div>
              </form>
            </Modal>
          )
        })()}
    </div>
  )
}