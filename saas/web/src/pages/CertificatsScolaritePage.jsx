import { useCallback, useEffect, useMemo, useState } from 'react'
import DataTable from '../components/DataTable'
import SelectField from '../components/SelectField'
import { useTaches } from '../context/TachesContext'
import api from '../lib/api'
import { formatDate, todayIso } from '../lib/datetime'
import { chargerEntete } from '../lib/exports/entete'
import { nomFichierSafe, telechargerBlob } from '../lib/exports/telecharger'
import fetchAllPages from '../lib/fetchAllPages'
import { notify } from '../lib/swal'

const MANQUANT = <span className="text-xs font-medium text-amber-700">Non renseigné</span>

const COLONNES = [
  { key: 'nom_complet', label: 'Nom et prénoms' },
  { key: 'matricule', label: 'Matricule', searchValue: (e) => `${e.matricule_national ?? ''} ${e.matricule ?? ''}`, render: (e) => e.matricule_national || e.matricule || '—' },
  { key: 'classe', label: 'Classe' },
  { key: 'date_naissance', label: 'Né(e) le', sortValue: (e) => e.date_naissance ?? '', render: (e) => (e.date_naissance ? formatDate(e.date_naissance) : MANQUANT) },
  { key: 'lieu_naissance', label: 'À', searchValue: (e) => e.lieu_naissance ?? '', render: (e) => e.lieu_naissance || MANQUANT },
]

const COLONNES_REGISTRE = [
  { key: 'reference', label: 'N°', sortValue: (c) => c.numero },
  { key: 'nom_complet', label: 'Nom et prénoms' },
  { key: 'matricule', label: 'Matricule' },
  { key: 'classe', label: 'Classe' },
  { key: 'delivre_le', label: 'Délivré le', sortValue: (c) => c.delivre_le, render: (c) => formatDate(c.delivre_le) },
  { key: 'delivre_par', label: 'Par' },
  { key: 'impressions', label: 'Impressions', align: 'right' },
]

/**
 * Certificats de scolarité : on choisit une classe, ou on cherche un élève dans
 * tout l'établissement, puis on imprime un certificat ou un lot (une page par
 * élève). Seules les inscriptions actives de l'année donnent droit au document.
 * Le serveur attribue les numéros et tient le registre ; une réimpression
 * reprend le numéro d'origine.
 */
export default function CertificatsScolaritePage() {
  const { lancerTache } = useTaches()
  const [onglet, setOnglet] = useState('delivrer')
  const [registre, setRegistre] = useState(null)
  const [annees, setAnnees] = useState([])
  const [classes, setClasses] = useState([])
  const [annee, setAnnee] = useState('')
  const [classeId, setClasseId] = useState('')
  const [recherche, setRecherche] = useState('')
  const [date, setDate] = useState(todayIso())
  const [eleves, setEleves] = useState([])
  const [loading, setLoading] = useState(false)
  const [erreur, setErreur] = useState(false)
  const [selection, setSelection] = useState(() => new Set())

  useEffect(() => {
    api.get('/eleves/annees').then(({ data }) => setAnnees(data)).catch(() => {})
    fetchAllPages('/classes').then(setClasses).catch(() => {})
  }, [])

  const terme = recherche.trim()
  const pret = Boolean(classeId) || terme.length >= 2

  useEffect(() => {
    setSelection(new Set())
    setEleves([])
    setErreur(false)
    if (!pret) {
      setLoading(false)
      return
    }

    let actif = true
    setLoading(true)
    const params = annee ? { annee } : {}
    async function charger() {
      try {
        let liste
        if (classeId) {
          const { data } = await api.get(`/classes/${classeId}/eleves`, { params })
          liste = data.eleves.map((e) => ({
            ...e,
            id: e.inscription_id,
            classe: data.classe.nom || data.classe.code,
          }))
        } else {
          const { data } = await api.get('/eleves', { params: { ...params, q: terme } })
          liste = data.data
            .filter((e) => e.inscriptions?.[0]?.actif)
            .map((e) => ({
              ...e,
              id: e.inscriptions[0].id,
              classe: e.inscriptions[0].classe?.nom || e.inscriptions[0].classe?.code || '',
              inscription_id: e.inscriptions[0].id,
            }))
        }
        if (actif) setEleves(liste)
      } catch {
        if (actif) setErreur(true)
      } finally {
        if (actif) setLoading(false)
      }
    }
    // La recherche attend une pause de frappe ; le choix d'une classe, non.
    const minuterie = setTimeout(charger, classeId ? 0 : 350)
    return () => {
      actif = false
      clearTimeout(minuterie)
    }
  }, [classeId, terme, annee, pret])

  const choisis = useMemo(() => eleves.filter((e) => selection.has(e.id)), [eleves, selection])

  function basculer(id) {
    setSelection((s) => {
      const suivant = new Set(s)
      if (!suivant.delete(id)) suivant.add(id)
      return suivant
    })
  }

  function basculerTous(ids, coche) {
    setSelection((s) => {
      const suivant = new Set(s)
      ids.forEach((id) => (coche ? suivant.add(id) : suivant.delete(id)))
      return suivant
    })
  }

  const chargerRegistre = useCallback(() => {
    setRegistre(null)
    api
      .get('/certificats-scolarite', { params: annee ? { annee } : {} })
      .then(({ data }) => setRegistre(data))
      .catch(() => {
        setRegistre([])
        notify('Le registre n’a pas pu être chargé.', { icon: 'error' })
      })
  }, [annee])

  useEffect(() => {
    if (onglet === 'registre') chargerRegistre()
  }, [onglet, chargerRegistre])

  /** `liste` : lignes à imprimer, chacune avec `inscription_id`, `nom_complet` et `classe`. */
  function imprimer(liste) {
    const seul = liste.length === 1
    lancerTache({
      titre: seul ? 'Certificat de scolarité' : `Certificats de scolarité (${liste.length})`,
      sousTitre: seul ? liste[0].nom_complet : classes.find((c) => String(c.id) === String(classeId))?.nom ?? '',
      executer: async (maj) => {
        maj(0.1, 'Préparation de l’en-tête…')
        const [entete, g, { codeBarres }] = await Promise.all([
          chargerEntete(),
          import('../lib/exports/scolarite'),
          import('../lib/exports/codebarres'),
        ])
        maj(0.3, 'Numérotation…')
        let numerotes
        try {
          const { data } = await api.post('/certificats-scolarite', {
            inscription_ids: liste.map((e) => e.inscription_id),
            delivre_le: date || null,
          })
          numerotes = data.certificats
        } catch (error) {
          throw new Error(error.response?.data?.message || 'La numérotation des certificats a échoué.')
        }
        maj(0.6, 'Génération des certificats…')
        const certificats = numerotes.map((c) => ({ ...c, codeBarres: codeBarres(c.reference) }))
        const blob = g.genererCertificatsPdf({ entete, certificats, date: date ? formatDate(date) : '' })
        const nom = seul ? liste[0].nom_complet : liste.every((e) => e.classe === liste[0].classe) ? liste[0].classe : 'lot'
        telechargerBlob(blob, `certificat-scolarite-${nomFichierSafe(nom)}-${nomFichierSafe(numerotes[0].annee)}.pdf`)
        if (onglet === 'registre') chargerRegistre()
        maj(1, 'Terminé')
      },
    })
  }

  return (
    <div>
      <h1 className="page-title mb-1">Certificat de scolarité</h1>
      <p className="page-subtitle mb-4">
        Choisissez une classe ou cherchez un élève, puis imprimez son certificat. Une sélection donne un seul PDF, une page
        par élève. Chaque certificat reçoit un numéro, conservé en cas de réimpression.
      </p>

      <div className="mb-4 flex flex-wrap gap-2">
        {[['delivrer', 'Délivrer'], ['registre', 'Registre']].map(([cle, label]) => (
          <button key={cle} type="button" onClick={() => setOnglet(cle)} className={onglet === cle ? 'btn-primary' : 'btn-secondary'}>
            {label}
          </button>
        ))}
      </div>

      <div className="mb-4 flex flex-wrap items-end gap-3">
        <label className="text-sm">
          <span className="mb-1 block text-ink-700">Année scolaire</span>
          <SelectField value={annee} onChange={(e) => setAnnee(e.target.value)} className="w-40 max-w-full">
            <option value="">En cours</option>
            {annees.map((a) => (
              <option key={a} value={a}>{a}</option>
            ))}
          </SelectField>
        </label>
        {onglet === 'delivrer' && (
          <label className="text-sm">
            <span className="mb-1 block text-ink-700">Classe</span>
            <SelectField value={classeId} onChange={(e) => setClasseId(e.target.value)} className="w-60 max-w-full">
              <option value="">Toutes les classes</option>
              {classes.map((c) => (
                <option key={c.id} value={c.id}>{c.nom || c.code}</option>
              ))}
            </SelectField>
          </label>
        )}
        {onglet === 'delivrer' && !classeId && (
          <label className="text-sm">
            <span className="mb-1 block text-ink-700">Élève</span>
            <input
              type="search"
              value={recherche}
              onChange={(e) => setRecherche(e.target.value)}
              placeholder="Nom, prénom ou matricule…"
              className="field w-72 max-w-full"
            />
          </label>
        )}
        <label className="text-sm">
          <span className="mb-1 block text-ink-700">Date de délivrance</span>
          <input type="date" value={date} onChange={(e) => setDate(e.target.value)} className="field w-44" />
        </label>
        {onglet === 'delivrer' && (
          <button type="button" onClick={() => imprimer(choisis)} disabled={choisis.length === 0} className="btn-primary">
            <span className="material-symbols-rounded text-[18px]" aria-hidden="true">print</span>
            Imprimer la sélection ({choisis.length})
          </button>
        )}
      </div>

      {onglet === 'registre' ? (
        <DataTable
          key="registre"
          columns={COLONNES_REGISTRE}
          rows={registre ?? []}
          loading={registre === null}
          pageSize={25}
          emptyMessage="Aucun certificat délivré pour cette année."
          searchPlaceholder="N°, nom, matricule…"
          renderActions={(c) =>
            c.inscription_id && (
              <button type="button" onClick={() => imprimer([c])} className="btn-secondary text-sm">
                <span className="material-symbols-rounded text-[18px]" aria-hidden="true">print</span>
                Réimprimer
              </button>
            )
          }
        />
      ) : erreur ? (
        <p className="card p-6 text-center text-sm text-red-700">La liste des élèves n’a pas pu être chargée. Réessayez.</p>
      ) : !pret ? (
        <p className="card p-8 text-center text-sm text-ink-500">
          Choisissez une classe, ou tapez au moins deux lettres du nom d’un élève.
        </p>
      ) : (
        <DataTable
          key={classeId || 'recherche'}
          columns={COLONNES}
          rows={eleves}
          loading={loading}
          pageSize={25}
          emptyMessage="Aucun élève inscrit ne correspond."
          searchPlaceholder="Filtrer la liste…"
          selection={{ selectedIds: selection, onToggleRow: basculer, onToggleFiltered: basculerTous }}
          renderActions={(eleve) => (
            <button type="button" onClick={() => imprimer([eleve])} className="btn-secondary text-sm">
              <span className="material-symbols-rounded text-[18px]" aria-hidden="true">print</span>
              Certificat
            </button>
          )}
        />
      )}
    </div>
  )
}
