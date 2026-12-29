import { useCallback, useEffect, useState } from 'react'
import ChoixAnnee from '../components/ChoixAnnee'
import ChoixEleve from '../components/ChoixEleve'
import DataTable from '../components/DataTable'
import Modal from '../components/Modal'
import { useTaches } from '../context/TachesContext'
import api from '../lib/api'
import { formatDate, todayIso } from '../lib/datetime'
import { chargerEntete } from '../lib/exports/entete'
import { nomFichierSafe, telechargerBlob } from '../lib/exports/telecharger'
import { confirmAction, notify } from '../lib/swal'
import { useInscrits } from '../lib/useInscrits'

const surDeuxLignes = (principal, secondaire) => (
  <>
    <span className="block">{principal}</span>
    {secondaire && <span className="block text-xs text-ink-500">{secondaire}</span>}
  </>
)

const COLONNES = [
  { key: 'reference', label: 'N°', sortValue: (t) => t.numero },
  {
    key: 'nom_complet',
    label: 'Élève',
    searchValue: (t) => `${t.nom_complet} ${t.matricule ?? ''}`,
    render: (t) => surDeuxLignes(t.nom_complet, t.matricule),
  },
  { key: 'classe', label: 'Classe' },
  {
    key: 'etablissement_destination',
    label: 'Destination',
    searchValue: (t) => `${t.etablissement_destination} ${t.motif ?? ''}`,
    render: (t) => surDeuxLignes(t.etablissement_destination, t.motif),
  },
  { key: 'date_depart', label: 'Départ le', sortValue: (t) => t.date_depart, render: (t) => formatDate(t.date_depart) },
  { key: 'etat', label: 'État', searchValue: (t) => (t.annule ? 'Annulé' : 'Parti'), render: (t) => (t.annule ? 'Annulé' : 'Parti') },
]

function NouveauTransfert({ onClose, onEnregistre }) {
  const { donnees, erreur } = useInscrits('')
  const [form, setForm] = useState({ classe: '', eleve: '', destination: '', date: todayIso(), motif: '' })
  const [busy, setBusy] = useState(false)
  const champ = (cle) => ({ value: form[cle], onChange: (e) => setForm((f) => ({ ...f, [cle]: e.target.value })) })

  async function enregistrer(e) {
    e.preventDefault()
    const eleve = donnees.eleves.find((x) => String(x.eleve_id) === String(form.eleve))
    if (!eleve) return
    setBusy(true)
    try {
      const { data } = await api.post('/transferts', {
        inscription_id: eleve.inscription_id,
        etablissement_destination: form.destination.trim(),
        date_depart: form.date,
        motif: form.motif.trim() || null,
      })
      onEnregistre(data)
    } catch (error) {
      notify(error.response?.data?.message ?? 'Le transfert n’a pas pu être enregistré.', { icon: 'error' })
      setBusy(false)
    }
  }

  return (
    <Modal title="Transférer un élève" onClose={busy ? () => {} : onClose}>
      {erreur ? (
        <p className="text-sm text-red-700">La liste des élèves n’a pas pu être chargée.</p>
      ) : (
        <form onSubmit={enregistrer} className="space-y-4">
          <p className="text-sm text-ink-600">
            L’élève sort des listes et des effectifs. Ses notes et ses bulletins sont conservés.
          </p>
          <ChoixEleve
            classes={donnees?.classes ?? []}
            eleves={donnees?.eleves ?? []}
            classeId={form.classe}
            eleveId={form.eleve}
            onClasse={(classe) => setForm((f) => ({ ...f, classe, eleve: '' }))}
            onEleve={(eleve) => setForm((f) => ({ ...f, eleve }))}
          />
          <label className="block text-sm">
            <span className="mb-1 block text-ink-700">Établissement de destination</span>
            <input type="text" required maxLength={255} className="field w-full" {...champ('destination')} />
          </label>
          <label className="block text-sm">
            <span className="mb-1 block text-ink-700">Date de départ</span>
            <input type="date" required className="field w-full" {...champ('date')} />
          </label>
          <label className="block text-sm">
            <span className="mb-1 block text-ink-700">Motif (facultatif)</span>
            <input type="text" maxLength={255} className="field w-full" {...champ('motif')} />
          </label>
          <div className="flex justify-end gap-2">
            <button type="button" onClick={onClose} disabled={busy} className="btn-secondary">Annuler</button>
            <button type="submit" disabled={busy || !form.eleve || !form.destination.trim()} className="btn-primary">
              {busy ? 'Enregistrement…' : 'Enregistrer et imprimer'}
            </button>
          </div>
        </form>
      )}
    </Modal>
  )
}

/** Départs vers un autre établissement, avec leur certificat de transfert. */
export default function TransfertsPage() {
  const { lancerTache } = useTaches()
  const [annee, setAnnee] = useState('')
  const [transferts, setTransferts] = useState(null)
  const [nouveau, setNouveau] = useState(false)

  const charger = useCallback(() => {
    api
      .get('/transferts', { params: annee ? { annee } : {} })
      .then(({ data }) => setTransferts(data))
      .catch(() => {
        setTransferts([])
        notify('Les transferts n’ont pas pu être chargés.', { icon: 'error' })
      })
  }, [annee])

  useEffect(() => {
    setTransferts(null)
    charger()
  }, [charger])

  function imprimer(transfert) {
    lancerTache({
      titre: 'Certificat de transfert',
      sousTitre: transfert.nom_complet,
      executer: async (maj) => {
        maj(0.3, 'Préparation…')
        const [entete, g, { codeBarres }] = await Promise.all([
          chargerEntete(),
          import('../lib/exports/scolarite'),
          import('../lib/exports/codebarres'),
        ])
        const blob = g.genererCertificatTransfertPdf({
          entete,
          transfert,
          date: formatDate(todayIso()),
          codeBarres: codeBarres(transfert.reference),
        })
        telechargerBlob(blob, `certificat-transfert-${nomFichierSafe(transfert.nom_complet)}-${nomFichierSafe(transfert.annee)}.pdf`)
        maj(1, 'Terminé')
      },
    })
  }

  async function annuler(transfert) {
    const ok = await confirmAction(
      `Annuler le départ de ${transfert.nom_complet} ? L’élève sera réinscrit en ${transfert.classe}. Le certificat ${transfert.reference} ne sera plus valable.`,
      { confirmText: 'Annuler le transfert' },
    )
    if (!ok) return
    try {
      await api.delete(`/transferts/${transfert.id}`)
      charger()
    } catch (error) {
      notify(error.response?.data?.message ?? 'L’annulation a échoué.', { icon: 'error' })
    }
  }

  return (
    <div>
      <div className="mb-4 flex flex-wrap items-start justify-between gap-3">
        <div>
          <h1 className="page-title mb-1">Transferts</h1>
          <p className="page-subtitle">Départs vers un autre établissement et certificats de transfert.</p>
        </div>
        <button type="button" onClick={() => setNouveau(true)} className="btn-primary">
          <span className="material-symbols-rounded text-[18px]" aria-hidden="true">add</span>
          Transférer un élève
        </button>
      </div>

      <div className="mb-4 flex flex-wrap items-end gap-3">
        <ChoixAnnee value={annee} onChange={setAnnee} />
      </div>

      <DataTable
        columns={COLONNES}
        rows={transferts ?? []}
        loading={transferts === null}
        pageSize={25}
        emptyMessage="Aucun transfert pour cette année."
        searchPlaceholder="N°, nom, destination…"
        renderActions={(t) =>
          !t.annule && (
            <div className="flex justify-end gap-2">
              {t.eleve && (
                <button type="button" onClick={() => imprimer(t)} className="btn-secondary text-sm">
                  <span className="material-symbols-rounded text-[18px]" aria-hidden="true">print</span>
                  Certificat
                </button>
              )}
              <button type="button" onClick={() => annuler(t)} className="btn-ghost text-sm text-red-700">Annuler</button>
            </div>
          )
        }
      />

      {nouveau && (
        <NouveauTransfert
          onClose={() => setNouveau(false)}
          onEnregistre={(transfert) => {
            setNouveau(false)
            charger()
            imprimer(transfert)
          }}
        />
      )}
    </div>
  )
}
