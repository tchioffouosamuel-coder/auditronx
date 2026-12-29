import TableScroll from '../components/TableScroll'
import SelectField from '../components/SelectField'
import { useEffect, useMemo, useState } from 'react'
import { useNavigate, useParams } from 'react-router-dom'
import ElevePhotoButton from '../components/ElevePhotoButton'
import MatriculeNationalField from '../components/MatriculeNationalField'
import Modal from '../components/Modal'
import ResourceTable from '../components/ResourceTable'
import SpreadsheetActions from '../components/SpreadsheetActions'
import MenusExport from '../components/exports/MenusExport'
import {
  collecterClasses,
  collecterElevesParClasse,
  collecterTousEleves,
} from '../lib/exports/collecte'
import api from '../lib/api'
import fetchAllPages from '../lib/fetchAllPages'
import { formatDate } from '../lib/datetime'
import { confirmAction, notify } from '../lib/swal'

/**
 * Étape de l'import des élèves : on désigne la classe cible plutôt que de la
 * laisser deviner au titre des onglets. Toutes les lignes du fichier, tous
 * onglets confondus, iront dans la classe choisie (mode « forcer » côté API).
 */
function ImportElevesModal({ fichier, classes, busy, onConfirm, onCancel }) {
  const [classeId, setClasseId] = useState('')

  return (
    <Modal title="Importer dans quelle classe ?" onClose={busy ? () => {} : onCancel}>
      <div className="space-y-4">
        <p className="text-sm text-ink-600">
          Fichier : <span className="font-medium text-ink-900">{fichier?.name}</span>
        </p>
        <p className="text-sm text-ink-600">
          Toutes les lignes du fichier seront inscrites dans la classe choisie, sans tenir
          compte du titre des onglets.
        </p>
        <label className="block text-sm">
          <span className="mb-1 block text-ink-700">Classe</span>
          <SelectField
            value={classeId}
            onChange={(e) => setClasseId(e.target.value)}
            disabled={busy}
            className="field w-full"
          >
            <option value="">Choisir une classe…</option>
            {classes.map((classe) => (
              <option key={classe.id} value={classe.id}>
                {classe.nom || classe.code}
              </option>
            ))}
          </SelectField>
        </label>
        <div className="flex justify-end gap-2">
          <button type="button" onClick={onCancel} disabled={busy} className="btn-secondary">
            Annuler
          </button>
          <button
            type="button"
            onClick={() => onConfirm({ classe_id: classeId })}
            disabled={busy || !classeId}
            className="btn-primary disabled:cursor-not-allowed disabled:opacity-50"
          >
            {busy ? 'Import…' : 'Importer dans cette classe'}
          </button>
        </div>
      </div>
    </Modal>
  )
}

/**
 * Élèves et inscriptions (§bulletins APC).
 *
 * Deux onglets parce que ce sont deux choses : l'**identité** d'un élève ne
 * change pas d'une année à l'autre, son **inscription** change chaque année —
 * classe, statut régulier ou redoublant. C'est l'inscription que désigneront
 * les notes et les bulletins, et c'est elle qui permet à un redoublant de
 * garder son année précédente intacte.
 *
 * La voie normale reste l'import : les listes de classe arrivent en classeur,
 * et une seule feuille y porte l'identité et l'inscription ensemble.
 */
/**
 * Transfert d'un ou plusieurs élèves vers une classe : on inscrit la sélection
 * dans la classe choisie pour l'année affichée. Un seul élève ou tout un lot,
 * c'est le même geste.
 */
function TransfertModal({ classes, count, busy, onConfirm, onCancel }) {
  const [classeId, setClasseId] = useState('')

  return (
    <Modal
      title={count > 1 ? `Transférer ${count} élève(s)` : 'Transférer vers une classe'}
      onClose={busy ? () => {} : onCancel}
    >
      <div className="space-y-4">
        <p className="text-sm text-ink-600">
          {count} élève(s) seront inscrit(s) dans la classe choisie pour l’année affichée.
          Leur statut (régulier / redoublant) est conservé.
        </p>
        <label className="block text-sm">
          <span className="mb-1 block text-ink-700">Classe de destination</span>
          <SelectField
            value={classeId}
            onChange={(e) => setClasseId(e.target.value)}
            disabled={busy}
            className="field w-full"
          >
            <option value="">Choisir une classe…</option>
            {classes.map((classe) => (
              <option key={classe.id} value={classe.id}>
                {classe.nom || classe.code}
              </option>
            ))}
          </SelectField>
        </label>
        <div className="flex justify-end gap-2">
          <button type="button" onClick={onCancel} disabled={busy} className="btn-secondary">
            Annuler
          </button>
          <button
            type="button"
            onClick={() => onConfirm(classeId)}
            disabled={busy || !classeId}
            className="btn-primary disabled:cursor-not-allowed disabled:opacity-50"
          >
            {busy ? 'Transfert…' : 'Transférer'}
          </button>
        </div>
      </div>
    </Modal>
  )
}

const FILTRES_CLASSES_VIDES = { section: '', specialite: '', cycle: '', niveau: '' }

/** Rang des niveaux du second cycle, que l'ordre alphabétique mélangerait. */
function rangNiveau(niveau) {
  const n = String(niveau).trim()
  // « 1ère année » du technique n'est pas la Première.
  if (/ann[eé]e/i.test(n)) return 0
  if (/^(2 ?(nde|nd|de)\b|seconde)/i.test(n)) return 1
  if (/^(1 ?([eè]re|i[eè]re|re)\b|premi[eè]re|probatoire)/i.test(n)) return 2
  if (/^(tle|terminale)/i.test(n)) return 3
  return 0
}

/**
 * Vue d'entrée de la section Élèves : une tuile par classe avec son effectif
 * (filles, garçons, total). On clique une classe pour voir ses élèves ; la
 * liste complète ne s'affiche plus d'emblée — elle n'aide personne à 1 800
 * lignes.
 */
function ClassesTiles({ classes, loading, onPick }) {
  if (loading && classes === null) {
    return <p className="py-10 text-center text-sm text-ink-400">Chargement des classes…</p>
  }

  classes = classes ?? []

  const totaux = classes.reduce(
    (acc, c) => ({ filles: acc.filles + c.filles, garcons: acc.garcons + c.garcons, total: acc.total + c.total }),
    { filles: 0, garcons: 0, total: 0 },
  )

  return (
    <div>
      <p className="mb-3 text-sm text-ink-500">
        {classes.length} classe(s) · <strong className="text-ink-900">{totaux.total}</strong> inscrit(s)
        {' '}({totaux.filles} F / {totaux.garcons} G)
      </p>
      {classes.length === 0 ? (
        <p className="py-8 text-center text-sm text-ink-500">Aucune classe ne correspond aux filtres.</p>
      ) : (
        <TableScroll className="card">
          <table className="w-full text-sm">
            <thead className="bg-brand-50/80 text-xs font-bold tracking-wide text-ink-500 uppercase">
              <tr>
                <th className="px-4 py-2.5 text-left">Classe</th>
                <th className="px-4 py-2.5 text-left">Nom</th>
                <th className="px-4 py-2.5 text-right">Filles</th>
                <th className="px-4 py-2.5 text-right">Garçons</th>
                <th className="px-4 py-2.5 text-right">Total</th>
              </tr>
            </thead>
            <tbody className="divide-y divide-ink-100">
              {classes.map((c) => (
                <tr
                  key={c.id}
                  onClick={() => onPick(c.id)}
                  className="cursor-pointer transition-colors hover:bg-brand-50/60"
                >
                  <td className="px-4 py-2.5 font-semibold whitespace-nowrap text-ink-900">{c.code}</td>
                  <td className="px-4 py-2.5 text-ink-600">{c.nom}{c.niveau ? ` · ${c.niveau}` : ''}</td>
                  <td className="px-4 py-2.5 text-right font-semibold text-pink-700 tabular-nums">{c.filles}</td>
                  <td className="px-4 py-2.5 text-right font-semibold text-blue-700 tabular-nums">{c.garcons}</td>
                  <td className="px-4 py-2.5 text-right font-bold text-brand-800 tabular-nums">{c.total}</td>
                </tr>
              ))}
            </tbody>
          </table>
        </TableScroll>
      )}
    </div>
  )
}

export default function ElevesPage() {
  const [tab, setTab] = useState('eleves')
  const [classes, setClasses] = useState([])
  const [annees, setAnnees] = useState([])
  const { classeId: classeParam } = useParams()
  const navigate = useNavigate()
  const [filtres, setFiltres] = useState({ classe_id: classeParam ?? '', annee: '' })

  // La classe sélectionnée vient de l'URL (/eleves/classe/:id) : une classe =
  // une page à part entière, titrée et partageable.
  useEffect(() => {
    setFiltres((f) => ({ ...f, classe_id: classeParam ?? '' }))
  }, [classeParam])
  const [effectif, setEffectif] = useState(null)
  // Tuiles de classes (vue d'entrée quand aucune classe n'est choisie).
  const [effectifs, setEffectifs] = useState(null)
  const [effectifsLoading, setEffectifsLoading] = useState(false)
  const [refreshKey, setRefreshKey] = useState(0)
  const [matriculeEnCours, setMatriculeEnCours] = useState(null)
  // Transfert de classe : { ids, apres? } ; `apres` vide la sélection en lot.
  const [transfert, setTransfert] = useState(null)
  const [transfertBusy, setTransfertBusy] = useState(false)
  // Recherche de classe, remontée dans la barre d'import (même ligne).
  const [rechercheClasse, setRechercheClasse] = useState('')
  // Filtres des tuiles de classes : par section, spécialité, cycle et niveau.
  const [filtresClasses, setFiltresClasses] = useState(FILTRES_CLASSES_VIDES)

  useEffect(() => {
    fetchAllPages('/classes').then(setClasses)
    api.get('/eleves/annees').then(({ data }) => setAnnees(data))
  }, [refreshKey])

  // L'effectif affiché est celui des inscriptions actives, pas la valeur
  // saisie sur la fiche de classe : c'est lui qu'imprimera le bulletin.
  useEffect(() => {
    if (!filtres.classe_id) {
      setEffectif(null)
      return
    }
    const params = filtres.annee ? `?annee=${encodeURIComponent(filtres.annee)}` : ''
    api
      .get(`/classes/${filtres.classe_id}/eleves${params}`)
      .then(({ data }) => setEffectif(data.effectif))
  }, [filtres, refreshKey])

  // Les tuiles ne se chargent que lorsqu'elles sont visibles : onglet Élèves,
  // aucune classe sélectionnée. Rechargées après un import ou une création.
  useEffect(() => {
    if (tab !== 'eleves' || filtres.classe_id) return
    setEffectifsLoading(true)
    api
      .get('/classes/effectifs', { params: filtres.annee ? { annee: filtres.annee } : {} })
      .then(({ data }) => setEffectifs(data))
      .catch(() => {})
      .finally(() => setEffectifsLoading(false))
  }, [tab, filtres.classe_id, filtres.annee, refreshKey])

  const resource = useMemo(() => {
    const params = Object.entries(filtres).filter(([, v]) => v !== '')
    return params.length ? `/eleves?${new URLSearchParams(params)}` : '/eleves'
  }, [filtres])

  function definir(champ, valeur) {
    setFiltres((actuels) => ({ ...actuels, [champ]: valeur }))
  }

  // Valeurs distinctes pour les listes déroulantes des filtres de classes.
  const optionsFiltres = useMemo(() => {
    const classes = effectifs?.classes ?? []
    const uniques = (cle, source = classes) => [...new Set(source.map((c) => c[cle]).filter((v) => v != null && v !== ''))]
    // Une section choisie ne laisse que ses propres spécialités.
    const deLaSection = filtresClasses.section
      ? classes.filter((c) => c.section === filtresClasses.section)
      : classes
    // Niveaux dans l'ordre de la scolarité : premier cycle, puis second.
    const cycleDuNiveau = new Map(classes.map((c) => [c.niveau, c.cycle ?? 3]))
    return {
      sections: uniques('section').sort((a, b) => String(a).localeCompare(String(b))),
      specialites: uniques('specialite', deLaSection).sort((a, b) => String(a).localeCompare(String(b))),
      cycles: uniques('cycle').sort((a, b) => a - b),
      niveaux: uniques('niveau').sort(
        (a, b) =>
          cycleDuNiveau.get(a) - cycleDuNiveau.get(b) ||
          rangNiveau(a) - rangNiveau(b) ||
          String(a).localeCompare(String(b), 'fr', { numeric: true })
      ),
    }
  }, [effectifs, filtresClasses.section])

  // Classes affichées : effectifs filtrés par recherche texte + section +
  // spécialité + cycle + niveau. Sert aussi de source aux exports « classes » et
  // « par classe » (mêmes filtres à l'écran et à l'export).
  const classesFiltrees = useMemo(() => {
    const classes = effectifs?.classes ?? null
    if (classes === null) return null
    const q = rechercheClasse.trim().toLowerCase()
    return classes.filter((c) => {
      if (q && !`${c.code} ${c.nom} ${c.niveau ?? ''}`.toLowerCase().includes(q)) return false
      if (filtresClasses.section && c.section !== filtresClasses.section) return false
      if (filtresClasses.specialite && c.specialite !== filtresClasses.specialite) return false
      if (filtresClasses.cycle && String(c.cycle) !== String(filtresClasses.cycle)) return false
      if (filtresClasses.niveau && c.niveau !== filtresClasses.niveau) return false
      return true
    })
  }, [effectifs, rechercheClasse, filtresClasses])

  const classeOuverteRef = classes.find((c) => String(c.id) === String(filtres.classe_id))
  const suffixeAnnee = filtres.annee ? `-${filtres.annee}` : ''

  // Portées d'export proposées par chaque bouton de format. En vue « toutes les
  // classes » : la liste des classes, les élèves par classe, ou tous les élèves.
  // Sur une classe ouverte : cette classe, ou tous les élèves.
  const scopesExport = useMemo(() => {
    const annee = filtres.annee || undefined
    const anneeLabel = filtres.annee || ''
    const tous = {
      key: 'tous',
      label: 'Liste de tous les élèves',
      icon: 'groups',
      contexte: 'eleves',
      annee: anneeLabel,
      titreDoc: 'Liste de tous les élèves',
      titreFichier: `tous-les-eleves${suffixeAnnee}`,
      collecter: (maj) => collecterTousEleves({ annee, maj }),
    }

    if (filtres.classe_id) {
      const row = classeOuverteRef
        ? [{ id: classeOuverteRef.id, code: classeOuverteRef.code, nom: classeOuverteRef.nom }]
        : []
      return [
        {
          key: 'cette-classe',
          label: 'Cette classe',
          icon: 'list_alt',
          contexte: 'eleves',
          annee: anneeLabel,
          titreDoc: `Liste des élèves — ${classeOuverteRef?.nom || classeOuverteRef?.code || ''}`,
          titreFichier: `eleves-${classeOuverteRef?.code || 'classe'}${suffixeAnnee}`,
          collecter: (maj) => collecterElevesParClasse({ classes: row, annee, maj }),
        },
        tous,
      ]
    }

    return [
      {
        key: 'classes',
        label: 'Liste des classes',
        icon: 'meeting_room',
        contexte: 'classes',
        annee: anneeLabel,
        titreDoc: 'Liste des classes',
        titreFichier: `classes${suffixeAnnee}`,
        collecter: (maj) => collecterClasses({ classes: classesFiltrees ?? [], maj }),
      },
      {
        key: 'par-classe',
        label: 'Liste des élèves par classe',
        icon: 'view_list',
        contexte: 'eleves',
        annee: anneeLabel,
        titreDoc: 'Liste des élèves par classe',
        titreFichier: `eleves-par-classe${suffixeAnnee}`,
        collecter: (maj) => collecterElevesParClasse({ classes: classesFiltrees ?? [], annee, maj }),
      },
      tous,
    ]
  }, [filtres.classe_id, filtres.annee, suffixeAnnee, classeOuverteRef, classesFiltrees])

  async function enregistrerMatriculeNational(row, matriculeNational) {
    await api.put(`/eleves/${row.id}`, {
      matricule: row.matricule,
      matricule_national: matriculeNational,
      nom: row.nom,
      prenoms: row.prenoms,
      sexe: row.sexe,
      date_naissance: row.date_naissance ? String(row.date_naissance).slice(0, 10) : null,
      lieu_naissance: row.lieu_naissance,
      telephone: row.telephone,
    })
    setRefreshKey((k) => k + 1)
  }

  async function retirerMatriculeNational(row) {
    if (
      !(await confirmAction(`Retirer le matricule national de ${row.nom_complet || row.nom} ? La fiche élève sera conservée.`, {
        confirmText: 'Retirer',
      }))
    ) {
      return
    }

    setMatriculeEnCours(row.id)
    try {
      await enregistrerMatriculeNational(row, null)
      notify('Matricule national retiré.', { icon: 'success' })
    } catch (error) {
      notify(error.response?.data?.message ?? 'Impossible de retirer le matricule national.', { icon: 'error' })
    } finally {
      setMatriculeEnCours(null)
    }
  }

  async function transfererVersClasse(classeId) {
    setTransfertBusy(true)
    try {
      const { data } = await api.post('/eleves/transferer', {
        ids: transfert.ids,
        classe_id: classeId,
        // La classe suit l'année affichée ; vide = l'API prend l'année en cours.
        annee_scolaire: filtres.annee || undefined,
      })
      transfert.apres?.()
      setTransfert(null)
      notify(`${data.transferes} élève(s) transféré(s).`, { icon: 'success' })
      setRefreshKey((k) => k + 1)
    } catch (error) {
      notify(error.response?.data?.message ?? 'Transfert impossible.', { icon: 'error' })
    } finally {
      setTransfertBusy(false)
    }
  }

  const onglets = [
    ['eleves', 'Élèves'],
    ['inscriptions', 'Inscriptions'],
  ]

  const classeOuverte = classeOuverteRef

  return (
    <div>
      {filtres.classe_id ? (
        <>
          <button
            type="button"
            onClick={() => navigate('/eleves')}
            className="btn-ghost mb-2 inline-flex items-center gap-1 text-sm"
          >
            ← Toutes les classes
          </button>
          <h1 className="page-title mb-4">
            Liste des élèves de {classeOuverte ? (classeOuverte.nom || classeOuverte.code) : '…'}
          </h1>
        </>
      ) : (
        <>
          <h1 className="page-title mb-4">Élèves</h1>

          <div className="mb-4 flex flex-wrap gap-2">
            {onglets.map(([cle, label]) => (
              <button key={cle} onClick={() => setTab(cle)} className={tab === cle ? 'btn-primary' : 'btn-secondary'}>
                {label}
              </button>
            ))}
          </div>
        </>
      )}

      {tab === 'eleves' && (
        <>
          <SpreadsheetActions
            entity="eleves"
            label="élèves"
            hint="Choisissez la classe au moment de l’import : toutes les lignes du fichier y seront inscrites. Un élève par ligne à partir de la ligne 4, en-têtes en ligne 3. Statut N (nouveau) ou R (redoublant)."
            onImported={() => setRefreshKey((k) => k + 1)}
            renderImportModal={(props) => (
              <ImportElevesModal {...props} classes={classes} />
            )}
            renderExport={<MenusExport scopes={scopesExport} />}
            trailing={
              !filtres.classe_id ? (
                <div className="relative w-full sm:w-72">
                  <span
                    aria-hidden="true"
                    className="material-symbols-rounded absolute top-1/2 left-3 -translate-y-1/2 text-[18px] text-ink-300"
                  >
                    search
                  </span>
                  <input
                    type="search"
                    value={rechercheClasse}
                    onChange={(e) => setRechercheClasse(e.target.value)}
                    placeholder="Rechercher une classe…"
                    aria-label="Rechercher une classe"
                    className="field w-full py-2 pl-9"
                  />
                </div>
              ) : undefined
            }
          />

          {filtres.classe_id && effectif !== null && (
            <p className="mb-4 text-sm text-ink-500">
              Effectif inscrit : <strong className="text-ink-900">{effectif}</strong>
            </p>
          )}

          {/* Filtres des classes par section, spécialité, cycle et niveau. Visibles
              en vue « toutes les classes » et seulement si des valeurs existent.
              Largeurs fixes : la valeur choisie ne déplace pas les voisins. */}
          {!filtres.classe_id &&
            (optionsFiltres.sections.length > 0 ||
              optionsFiltres.specialites.length > 0 ||
              optionsFiltres.cycles.length > 0 ||
              optionsFiltres.niveaux.length > 0) && (
              <div className="mb-4 flex flex-wrap items-center gap-2">
                <span className="material-symbols-rounded text-[18px] text-ink-400" aria-hidden="true">
                  filter_alt
                </span>
                {optionsFiltres.sections.length > 0 && (
                  <SelectField
                    value={filtresClasses.section}
                    onChange={(e) => setFiltresClasses((f) => ({ ...f, section: e.target.value }))}
                    disabled={Boolean(filtresClasses.specialite)}
                    aria-label="Filtrer par section"
                    className="w-60 max-w-full"
                  >
                    <option value="">Toutes les sections</option>
                    {optionsFiltres.sections.map((s) => (
                      <option key={s} value={s}>{s}</option>
                    ))}
                  </SelectField>
                )}
                {optionsFiltres.specialites.length > 0 && (
                  <SelectField
                    value={filtresClasses.specialite}
                    onChange={(e) => setFiltresClasses((f) => ({ ...f, specialite: e.target.value }))}
                    aria-label="Filtrer par spécialité"
                    className="w-72 max-w-full"
                  >
                    <option value="">Toutes les spécialités</option>
                    {optionsFiltres.specialites.map((s) => (
                      <option key={s} value={s}>{s}</option>
                    ))}
                  </SelectField>
                )}
                {optionsFiltres.cycles.length > 0 && (
                  <SelectField
                    value={filtresClasses.cycle}
                    onChange={(e) => setFiltresClasses((f) => ({ ...f, cycle: e.target.value }))}
                    aria-label="Filtrer par cycle"
                    className="w-48 max-w-full"
                  >
                    <option value="">Tous les cycles</option>
                    {optionsFiltres.cycles.map((c) => (
                      <option key={c} value={c}>Cycle {c}</option>
                    ))}
                  </SelectField>
                )}
                {optionsFiltres.niveaux.length > 0 && (
                  <SelectField
                    value={filtresClasses.niveau}
                    onChange={(e) => setFiltresClasses((f) => ({ ...f, niveau: e.target.value }))}
                    aria-label="Filtrer par niveau"
                    className="w-52 max-w-full"
                  >
                    <option value="">Tous les niveaux</option>
                    {optionsFiltres.niveaux.map((n) => (
                      <option key={n} value={n}>{n}</option>
                    ))}
                  </SelectField>
                )}
                {Object.values(filtresClasses).some(Boolean) && (
                  <button
                    type="button"
                    onClick={() => setFiltresClasses(FILTRES_CLASSES_VIDES)}
                    className="btn-ghost text-sm text-ink-500"
                  >
                    Réinitialiser
                  </button>
                )}
              </div>
            )}

          {!filtres.classe_id ? (
            <ClassesTiles
              classes={classesFiltrees}
              loading={effectifsLoading}
              onPick={(id) => navigate(`/eleves/classe/${id}`)}
            />
          ) : (
          <ResourceTable
            key={`${resource}|${refreshKey}`}
            title="Fiches élèves"
            createLabel="Nouvel élève"
            resource={resource}
            bulkConfig={{
              deleteEndpoint: '/eleves/bulk-delete',
              updateEndpoint: '/eleves/bulk-update',
              // Pas l'identité (matricule, nom, matricule national) : seulement
              // les champs qu'une sélection peut légitimement partager.
              champs: ['sexe', 'lieu_naissance', 'telephone'],
              customActions: [
                {
                  label: 'Transférer vers une classe',
                  onClick: (ids, { clearSelection }) =>
                    setTransfert({ ids, apres: clearSelection }),
                },
              ],
            }}
            extraRowActions={(row) => (
              <button
                type="button"
                onClick={() => setTransfert({ ids: [row.id] })}
                className="btn-ghost px-2 py-1 text-xs text-brand-800"
              >
                Transférer
              </button>
            )}
            fields={[
              { key: 'nom', label: 'Nom', required: true },
              { key: 'prenoms', label: 'Prénoms' },
              {
                // Inscription immédiate dans une classe (année en cours),
                // proposée seulement à la création — après, c'est l'action
                // « Transférer » ou l'onglet Inscriptions.
                key: 'classe_id',
                label: 'Classe (inscription à la création)',
                type: 'select',
                createOnly: true,
                options: classes.map((c) => ({ value: c.id, label: c.nom || c.code })),
              },
              {
                key: 'matricule_national',
                label: 'Matricule national',
                // Attribué par le ministère : on le cherche au registre
                // national à partir du nom plutôt que de le recopier à la
                // main depuis la liste officielle (cf. MatriculeNationalField).
                renderInput: (props) => <MatriculeNationalField {...props} />,
              },
              {
                key: 'sexe',
                label: 'Sexe',
                type: 'select',
                options: [
                  { value: 'F', label: 'Féminin' },
                  { value: 'M', label: 'Masculin' },
                ],
              },
              { key: 'date_naissance', label: 'Date de naissance', type: 'date', toForm: (v) => (v ? String(v).slice(0, 10) : '') },
              { key: 'lieu_naissance', label: 'Lieu de naissance' },
              { key: 'telephone', label: 'Téléphone' },
            ]}
            columns={[
              {
                // Photo de la fiche : la vignette sert de bouton (ajout /
                // remplacement / retrait), sans recharger toute la table.
                key: 'photo_url',
                label: 'Photo',
                sortable: false,
                render: (row) => <ElevePhotoButton eleve={row} />,
              },
              {
                key: 'matricule_national',
                label: 'Matricule national',
                searchValue: (row) => row.matricule_national || row.matricule,
                sortValue: (row) => row.matricule_national || row.matricule,
                render: (row) =>
                  row.matricule_national ? (
                    // Matricule + Retirer réunis dans un badge coloré.
                    <span className="inline-flex items-center gap-1.5 rounded-full border border-brand-200 bg-brand-50 py-1 pr-1 pl-2.5 text-xs font-semibold text-brand-800">
                      <span className="font-mono tracking-wide">{row.matricule_national}</span>
                      <button
                        type="button"
                        disabled={matriculeEnCours === row.id}
                        onClick={() => retirerMatriculeNational(row)}
                        aria-label="Retirer le matricule national"
                        title="Retirer le matricule national"
                        className="inline-flex items-center rounded-full bg-white/70 px-1.5 py-0.5 text-[11px] font-semibold text-red-600 transition hover:bg-red-50 disabled:opacity-50"
                      >
                        {matriculeEnCours === row.id ? 'Retrait…' : 'Retirer'}
                      </button>
                    </span>
                  ) : (
                    <MatriculeNationalField
                      value={row.matricule_national}
                      displayOnly
                      values={{ nom: row.nom, prenoms: row.prenoms }}
                      setValue={(matricule_national) => enregistrerMatriculeNational(row, matricule_national)}
                    />
                  ),
              },
              { key: 'nom_complet', label: 'Nom' },
              { key: 'sexe', label: 'Sexe' },
              {
                key: 'date_naissance',
                label: 'Né(e) le',
                render: (row) => formatDate(row.date_naissance),
              },
              { key: 'lieu_naissance', label: 'À' },
              { key: 'telephone', label: 'Téléphone', render: (row) => row.telephone || '—' },
              {
                key: 'inscriptions',
                label: 'Classe',
                render: (row) => row.inscriptions?.[0]?.classe?.code ?? '—',
              },
              {
                key: 'statut',
                label: 'Statut',
                render: (row) =>
                  row.inscriptions?.[0]?.statut === 'redoublant' ? 'Redoublant' : row.inscriptions?.[0] ? 'Régulier' : '—',
              },
            ]}
          />
          )}
        </>
      )}

      {tab === 'inscriptions' && (
        <ResourceTable
          key={refreshKey}
          title="Inscriptions"
          subtitle="Un élève n’a qu’une inscription par année : changer de classe en cours d’année modifie celle-ci, il n’y en a pas deux."
          createLabel="Nouvelle inscription"
          resource="/inscriptions"
          bulkConfig={{
            deleteEndpoint: '/inscriptions/bulk-delete',
            updateEndpoint: '/inscriptions/bulk-update',
            // Déplacer une sélection vers une classe, ou poser un statut. Ni
            // l'élève ni l'année (ils forment la clé de l'inscription).
            champs: ['classe_id', 'statut'],
          }}
          fields={[
            {
              key: 'eleve_id',
              label: 'Élève',
              type: 'select',
              optionsUrl: '/eleves',
              optionLabel: 'nom_complet',
              required: true,
            },
            {
              key: 'classe_id',
              label: 'Classe',
              type: 'select',
              optionsUrl: '/classes',
              optionLabel: 'nom',
              required: true,
            },
            { key: 'annee_scolaire', label: 'Année scolaire (vide = en cours)' },
            {
              key: 'statut',
              label: 'Statut',
              type: 'select',
              options: [
                { value: 'regulier', label: 'Régulier' },
                { value: 'redoublant', label: 'Redoublant' },
              ],
            },
          ]}
          columns={[
            { key: 'eleve', label: 'Élève', render: (row) => row.eleve?.nom_complet ?? '—' },
            { key: 'matricule_national', label: 'Matricule national', render: (row) => row.eleve?.matricule_national ?? '—' },
            { key: 'classe', label: 'Classe', render: (row) => row.classe?.code ?? '—' },
            { key: 'annee_scolaire', label: 'Année' },
            { key: 'statut', label: 'Statut', render: (row) => (row.statut === 'redoublant' ? 'Redoublant' : 'Régulier') },
            { key: 'actif', label: 'Actif', render: (row) => (row.actif ? 'Oui' : 'Non') },
          ]}
        />
      )}

      {transfert && (
        <TransfertModal
          classes={classes}
          count={transfert.ids.length}
          busy={transfertBusy}
          onConfirm={transfererVersClasse}
          onCancel={() => setTransfert(null)}
        />
      )}
    </div>
  )
}