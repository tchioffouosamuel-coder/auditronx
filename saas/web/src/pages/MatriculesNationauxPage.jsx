import { useEffect, useMemo, useRef, useState } from 'react'
import ChoixAnnee from '../components/ChoixAnnee'
import DataTable from '../components/DataTable'
import LoadingState from '../components/LoadingState'
import Modal from '../components/Modal'
import SelectField from '../components/SelectField'
import TuileChiffre from '../components/TuileChiffre'
import { useTaches } from '../context/TachesContext'
import { useTenant } from '../context/TenantContext'
import api from '../lib/api'
import { formatDate } from '../lib/datetime'
import { nomFichierSafe, telechargerBlob } from '../lib/exports/telecharger'
import { bilan, formaterTaux, lireClasseur, matriculesEnDouble, national, palier, PALIERS } from '../lib/matricules'
import { notify, toast } from '../lib/swal'
import { useInscrits } from '../lib/useInscrits'

// « Réf. » désigne la fiche de l'élève : l'import la relit.
const COLONNES_EXPORT = [
  { key: 'ref', label: 'Réf.', largeur: 10, valeur: (e) => String(e.eleve_id) },
  { key: 'classe', label: 'Classe', largeur: 16, valeur: (e) => e.classe },
  { key: 'nom', label: 'Noms et prénoms', largeur: 36, valeur: (e) => e.nom_complet },
  { key: 'national', label: 'Matricule national', largeur: 22, valeur: (e) => national(e) },
]

const COLONNES_ELEVES = [
  { key: 'nom_complet', label: 'Nom et prénoms' },
  { key: 'classe', label: 'Classe' },
  { key: 'matricule_national', label: 'Matricule national', render: (e) => national(e) || '—' },
]

function BarreTaux({ taux, epaisse = false }) {
  return (
    <div className="flex items-center gap-2">
      <div className={`min-w-24 flex-1 overflow-hidden rounded bg-ink-100 ${epaisse ? 'h-4' : 'h-2.5'}`}>
        <div className={`h-full rounded ${palier(taux).classe}`} style={{ width: `${taux}%` }} />
      </div>
      <span className="w-16 text-right text-sm font-semibold tabular-nums text-ink-900">{formaterTaux(taux)}</span>
    </div>
  )
}

/** Bilan de la simulation d'import : rien n'est écrit avant « Appliquer ». */
function ConfirmationImport({ apercu, busy, onAppliquer, onClose }) {
  const { changements, refus, inchanges } = apercu
  return (
    <Modal title="Importer les matricules" size="3xl" onClose={busy ? () => {} : onClose}>
      <p className="mb-3 text-sm text-ink-700">
        <strong>{changements.length}</strong> matricule(s) à enregistrer, {inchanges} déjà à jour, {refus.length} refusé(s).
      </p>
      <div className="max-h-[50vh] space-y-4 overflow-y-auto text-sm">
        {changements.length > 0 && (
          <ul className="divide-y divide-ink-100">
            {changements.map((c) => (
              <li key={c.eleve_id} className="flex flex-wrap justify-between gap-x-4 py-1.5">
                <span className="font-medium text-ink-900">{c.nom_complet}</span>
                <span className="tabular-nums text-ink-600">
                  {c.ancien ? `${c.ancien} → ` : ''}<strong className="text-ink-900">{c.nouveau}</strong>
                </span>
              </li>
            ))}
          </ul>
        )}
        {refus.length > 0 && (
          <div>
            <h3 className="mb-1 font-semibold text-red-700">Lignes refusées</h3>
            <ul className="divide-y divide-ink-100">
              {refus.map((r, i) => (
                <li key={`${r.eleve_id}-${i}`} className="flex flex-wrap justify-between gap-x-4 py-1.5">
                  <span className="text-ink-900">{r.nom_complet || `Réf. ${r.eleve_id}`} · {r.nouveau}</span>
                  <span className="text-ink-600">{r.motif}</span>
                </li>
              ))}
            </ul>
          </div>
        )}
      </div>
      <div className="mt-4 flex justify-end gap-2">
        <button type="button" onClick={onClose} disabled={busy} className="btn-secondary">Annuler</button>
        <button type="button" onClick={onAppliquer} disabled={busy || changements.length === 0} className="btn-primary">
          {busy ? 'Enregistrement…' : 'Appliquer'}
        </button>
      </div>
    </Modal>
  )
}

const ETATS = {
  attente: { label: 'En attente', classe: 'text-ink-400' },
  concordant: { label: 'Concordant', classe: 'text-green-700' },
  different: { label: 'Différent', classe: 'text-red-700' },
  completer: { label: 'À compléter', classe: 'text-amber-700' },
  introuvable: { label: 'Introuvable', classe: 'text-ink-600' },
}

/**
 * Comparaison d'une classe avec Cartescolaire, élève par élève. Le registre se
 * cherche par nom : les écarts sont proposés, l'utilisateur choisit toujours.
 */
function Comparaison({ classes, eleves, onClose, onModifie }) {
  const [classeId, setClasseId] = useState('')
  const [resultats, setResultats] = useState({})
  const [enCours, setEnCours] = useState(false)
  const arret = useRef(false)
  const liste = eleves.filter((e) => String(e.classe_id) === String(classeId))

  useEffect(() => () => {
    arret.current = true
  }, [])

  async function comparer() {
    arret.current = false
    setResultats({})
    setEnCours(true)
    // Un élève à la fois : le registre est un service tiers, lent et partagé.
    for (const eleve of liste) {
      if (arret.current) break
      try {
        const { data } = await api.get('/matricule-national/recherche', { params: { nom: eleve.nom_complet } })
        if (arret.current) break
        const candidats = data.resultats ?? []
        const etat = !candidats.length
          ? 'introuvable'
          : candidats.some((c) => c.matricule_national === national(eleve))
            ? 'concordant'
            : national(eleve)
              ? 'different'
              : 'completer'
        setResultats((r) => ({ ...r, [eleve.eleve_id]: { etat, candidats } }))
      } catch (error) {
        if (!arret.current) notify(error.response?.data?.message ?? 'Cartescolaire est injoignable. Réessayez plus tard.', { icon: 'error' })
        break
      }
    }
    if (!arret.current) setEnCours(false)
  }

  async function choisir(eleve, matricule) {
    try {
      const { data } = await api.post('/matricule-national/import', {
        lignes: [{ eleve_id: eleve.eleve_id, matricule_national: matricule }],
        appliquer: true,
      })
      if (data.refus.length) {
        notify(data.refus[0].motif, { icon: 'error' })
        return
      }
      setResultats((r) => ({ ...r, [eleve.eleve_id]: { etat: 'concordant', candidats: [] } }))
      onModifie()
    } catch (error) {
      notify(error.response?.data?.message ?? 'Le matricule n’a pas pu être enregistré.', { icon: 'error' })
    }
  }

  const faits = Object.keys(resultats).length

  return (
    <Modal title="Comparer avec Cartescolaire" size="4xl" onClose={onClose}>
      <div className="mb-3 flex flex-wrap items-end gap-3">
        <label className="text-sm">
          <span className="mb-1 block text-ink-700">Classe</span>
          <SelectField
            value={classeId}
            disabled={enCours}
            onChange={(e) => {
              setClasseId(e.target.value)
              setResultats({})
            }}
            className="w-60 max-w-full"
          >
            <option value="">Choisir une classe…</option>
            {classes.map((c) => (
              <option key={c.id} value={c.id}>{c.nom}</option>
            ))}
          </SelectField>
        </label>
        {enCours ? (
          <button
            type="button"
            onClick={() => {
              arret.current = true
              setEnCours(false)
            }}
            className="btn-secondary"
          >
            Arrêter ({faits} / {liste.length})
          </button>
        ) : (
          <button type="button" onClick={comparer} disabled={!liste.length} className="btn-primary">Comparer</button>
        )}
      </div>
      <p className="mb-3 text-xs text-ink-500">
        Le nom de chaque élève est envoyé à Cartescolaire. Vérifiez la date de naissance avant de choisir : les homonymes sont
        fréquents.
      </p>
      <ul className="max-h-[50vh] divide-y divide-ink-100 overflow-y-auto text-sm">
        {liste.map((e) => {
          const { etat = 'attente', candidats = [] } = resultats[e.eleve_id] ?? {}
          return (
            <li key={e.eleve_id} className="py-2">
              <div className="flex flex-wrap justify-between gap-x-4">
                <span className="font-medium text-ink-900">
                  {e.nom_complet} <span className="font-normal text-ink-500">· {[national(e) || 'sans matricule', e.date_naissance && formatDate(e.date_naissance), e.sexe].filter(Boolean).join(' · ')}</span>
                </span>
                <span className={`font-semibold ${ETATS[etat].classe}`}>{ETATS[etat].label}</span>
              </div>
              {(etat === 'different' || etat === 'completer') && (
                <div className="mt-1.5 flex flex-wrap gap-2">
                  {candidats.map((c, i) => (
                    <button
                      key={`${c.matricule_national}-${i}`}
                      type="button"
                      onClick={() => choisir(e, c.matricule_national)}
                      className="rounded-lg border border-brand-200 px-2.5 py-1.5 text-left text-xs text-ink-600 hover:bg-brand-50"
                    >
                      <span className="block font-semibold text-ink-900">{c.matricule_national}</span>
                      {[c.nom_complet, c.classe, c.date_naissance, c.sexe].filter(Boolean).join(' · ')}
                    </button>
                  ))}
                </div>
              )}
            </li>
          )
        })}
      </ul>
    </Modal>
  )
}

const VUES = { classes: 'Par classe', sans: 'Élèves sans matricule', doubles: 'Matricules en double' }

/** Suivi des matricules nationaux : complétude, doublons, import et comparaison. */
export default function MatriculesNationauxPage() {
  const { lancerTache } = useTaches()
  const { branding } = useTenant()
  const [annee, setAnnee] = useState('')
  const { donnees, erreur, recharger } = useInscrits(annee)
  const [vue, setVue] = useState('classes')
  const [comparaison, setComparaison] = useState(false)
  const [importation, setImportation] = useState(null)
  const [busy, setBusy] = useState(false)
  const champFichier = useRef(null)

  const { eleves, doubles, global, parClasse } = useMemo(() => {
    const noms = new Map((donnees?.classes ?? []).map((c) => [c.id, c.nom]))
    const eleves = (donnees?.eleves ?? []).map((e) => ({ ...e, classe: noms.get(e.classe_id) }))
    const doubles = matriculesEnDouble(eleves)
    return {
      eleves,
      doubles,
      global: bilan(eleves, doubles),
      parClasse: (donnees?.classes ?? [])
        .map((c) => ({ id: c.id, nom: c.nom, ...bilan(eleves.filter((e) => e.classe_id === c.id), doubles) }))
        .filter((c) => c.effectif > 0),
    }
  }, [donnees])

  const colonnesClasses = [
    { key: 'nom', label: 'Classe' },
    { key: 'effectif', label: 'Effectif', align: 'right' },
    { key: 'avec', label: 'Avec matricule', align: 'right' },
    { key: 'sans', label: 'Sans matricule', align: 'right' },
    { key: 'doublons', label: 'Doublons concernés', align: 'right' },
    { key: 'taux', label: 'Taux de complétude', sortValue: (c) => c.taux, render: (c) => <BarreTaux taux={c.taux} /> },
  ]

  const listeEleves =
    vue === 'sans'
      ? eleves.filter((e) => !national(e))
      : eleves.filter((e) => doubles.has(national(e))).sort((a, b) => national(a).localeCompare(national(b)))

  function exporter() {
    lancerTache({
      titre: 'Excel — Matricules nationaux',
      sousTitre: donnees.annee,
      executer: async (maj) => {
        maj(0.3, 'Préparation…')
        const g = await import('../lib/exports/generateurs')
        const lignes = [...eleves].sort((a, b) => String(a.classe).localeCompare(String(b.classe), 'fr', { numeric: true }))
        const blob = g.genererExcel({
          etablissement: branding?.nom || branding?.nom_court || '',
          titre: `Matricules nationaux — ${donnees.annee}`,
          groupes: [{ titre: 'Matricules', lignes }],
          colonnes: COLONNES_EXPORT,
        })
        telechargerBlob(blob, `matricules-nationaux-${nomFichierSafe(donnees.annee)}.xlsx`)
        maj(1, 'Terminé')
      },
    })
  }

  async function choisirFichier(e) {
    const fichier = e.target.files?.[0]
    e.target.value = ''
    if (!fichier) return
    setBusy(true)
    try {
      const lignes = await lireClasseur(fichier)
      const { data } = await api.post('/matricule-national/import', { lignes })
      setImportation({ lignes, apercu: data })
    } catch (error) {
      notify(error.response?.data?.message ?? error.message, { icon: 'error' })
    } finally {
      setBusy(false)
    }
  }

  async function appliquer() {
    setBusy(true)
    try {
      const { data } = await api.post('/matricule-national/import', { lignes: importation.lignes, appliquer: true })
      setImportation(null)
      toast(`${data.changements.length} matricule(s) enregistré(s).`)
      await recharger()
    } catch (error) {
      notify(error.response?.data?.message ?? 'L’import a échoué.', { icon: 'error' })
    } finally {
      setBusy(false)
    }
  }

  return (
    <div>
      <div className="mb-4 flex flex-wrap items-start justify-between gap-3">
        <div>
          <h1 className="page-title mb-1">Matricules nationaux</h1>
          <p className="page-subtitle">Suivi des matricules nationaux{donnees ? ` pour l’année ${donnees.annee}` : ''}.</p>
        </div>
        <div className="flex flex-wrap gap-2">
          <button type="button" onClick={() => setComparaison(true)} disabled={!donnees} className="btn-secondary">
            <span className="material-symbols-rounded text-[18px]" aria-hidden="true">compare_arrows</span>
            Comparer avec Cartescolaire
          </button>
          <button type="button" onClick={exporter} disabled={!eleves.length} className="btn-secondary">
            <span className="material-symbols-rounded text-[18px]" aria-hidden="true">download</span>
            Exporter
          </button>
          <button type="button" onClick={() => champFichier.current?.click()} disabled={busy} className="btn-primary">
            <span className="material-symbols-rounded text-[18px]" aria-hidden="true">upload</span>
            {busy ? 'Lecture…' : 'Importer'}
          </button>
          <input ref={champFichier} type="file" accept=".xlsx,.xls,.csv" onChange={choisirFichier} className="hidden" aria-label="Fichier de matricules" />
        </div>
      </div>

      <div className="mb-4 flex flex-wrap items-end gap-3">
        <ChoixAnnee value={annee} onChange={setAnnee} />
      </div>

      {erreur ? (
        <p className="card p-6 text-center text-sm text-red-700">Les matricules n’ont pas pu être chargés. Rechargez la page.</p>
      ) : !donnees ? (
        <LoadingState />
      ) : (
        <>
          <div className="mb-4 grid grid-cols-2 gap-3 xl:grid-cols-4">
            <TuileChiffre label="Élèves actifs" valeur={global.effectif} bordure="border-l-blue-600" />
            <TuileChiffre label="Avec matricule" valeur={global.avec} bordure="border-l-green-600" />
            <TuileChiffre label="Sans matricule" valeur={global.sans} bordure="border-l-amber-500" />
            <TuileChiffre label="Matricules en double" valeur={doubles.size} bordure="border-l-red-600" />
          </div>

          <section className="card mb-4 p-4">
            <h2 className="mb-1 font-semibold text-ink-900">Taux global de complétude</h2>
            <p className="mb-2 text-sm text-ink-600">
              {global.avec} élève(s) sur {global.effectif} ont un matricule national.
            </p>
            <BarreTaux taux={global.taux} epaisse />
          </section>

          <div className="mb-4 flex flex-wrap items-center gap-2">
            {Object.entries(VUES).map(([cle, label]) => (
              <button key={cle} type="button" onClick={() => setVue(cle)} className={vue === cle ? 'btn-primary' : 'btn-secondary'}>
                {label}
              </button>
            ))}
            {vue === 'classes' && (
              <div className="ml-auto flex flex-wrap gap-x-4 gap-y-1 text-xs text-ink-600">
                {PALIERS.map((p) => (
                  <span key={p.min} className="inline-flex items-center gap-1.5">
                    <span className={`h-2.5 w-2.5 rounded-sm ${p.classe}`} aria-hidden="true" />
                    {p.label}
                  </span>
                ))}
              </div>
            )}
          </div>

          {vue === 'classes' ? (
            <DataTable key="classes" columns={colonnesClasses} rows={parClasse} pageSize={25} searchPlaceholder="Rechercher une classe…" />
          ) : (
            <DataTable
              key={vue}
              columns={COLONNES_ELEVES}
              rows={listeEleves}
              idKey="inscription_id"
              pageSize={25}
              emptyMessage={vue === 'sans' ? 'Tous les élèves ont un matricule national.' : 'Aucun matricule en double.'}
              searchPlaceholder="Nom, classe, matricule…"
            />
          )}
        </>
      )}

      {comparaison && donnees && (
        <Comparaison classes={donnees.classes} eleves={donnees.eleves} onClose={() => setComparaison(false)} onModifie={recharger} />
      )}
      {importation && (
        <ConfirmationImport apercu={importation.apercu} busy={busy} onAppliquer={appliquer} onClose={() => setImportation(null)} />
      )}
    </div>
  )
}
