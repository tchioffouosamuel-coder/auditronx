import { useCallback, useEffect, useMemo, useState } from 'react'
import ChoixAnnee from '../components/ChoixAnnee'
import ChoixEleve from '../components/ChoixEleve'
import BoutonsFormats, { FORMATS } from '../components/exports/BoutonsFormats'
import FiltresClasses, { useFiltresClasses } from '../components/FiltresClasses'
import LoadingState from '../components/LoadingState'
import Modal from '../components/Modal'
import SelectField from '../components/SelectField'
import TableScroll from '../components/TableScroll'
import { useTaches } from '../context/TachesContext'
import { useTenant } from '../context/TenantContext'
import api from '../lib/api'
import { formatDate } from '../lib/datetime'
import { chargerEntete } from '../lib/exports/entete'
import { nomFichierSafe, telechargerBlob } from '../lib/exports/telecharger'
import { confirmAction, notify } from '../lib/swal'
import { useInscrits } from '../lib/useInscrits'

const CATEGORIES = [
  {
    cle: 'handicap',
    label: 'Élèves en situation de handicap',
    titreFr: 'Liste des élèves en situation de handicap',
    titreEn: 'LIST OF STUDENTS WITH DISABILITIES',
  },
  {
    cle: 'oev',
    label: 'Orphelins et enfants vulnérables (OEV)',
    titreFr: 'Liste des orphelins et enfants vulnérables',
    titreEn: 'LIST OF ORPHANS AND VULNERABLE CHILDREN',
  },
  {
    cle: 'deplace',
    label: 'Déplacés internes / réfugiés',
    titreFr: 'Liste des déplacés internes et réfugiés',
    titreEn: 'LIST OF INTERNALLY DISPLACED STUDENTS AND REFUGEES',
  },
]

/** Colonnes des exports (format des générateurs de listes). */
const COLONNES = [
  { key: 'n', label: 'N°', largeur: 6, valeur: (_e, i) => String(i + 1) },
  { key: 'nom', label: 'Noms et prénoms', largeur: 34, valeur: (e) => e.nom_complet },
  { key: 'sexe', label: 'Sexe', largeur: 8, valeur: (e) => e.sexe || '' },
  { key: 'date', label: 'Date de naissance', largeur: 16, valeur: (e) => (e.date_naissance ? formatDate(e.date_naissance) : '') },
  { key: 'lieu', label: 'Lieu de naissance', largeur: 20, valeur: (e) => e.lieu_naissance || '' },
  { key: 'classe', label: 'Classe', largeur: 14, valeur: (e) => e.classe },
  { key: 'national', label: 'Matricule national', largeur: 20, valeur: (e) => e.matricule_national || '' },
  { key: 'matricule', label: 'Matricule interne', largeur: 18, valeur: (e) => e.matricule },
  { key: 'precision', label: 'Précision', largeur: 24, valeur: (e) => e.precision || '' },
]

const compter = (eleves) => ({
  filles: eleves.filter((e) => e.sexe === 'F').length,
  garcons: eleves.filter((e) => e.sexe === 'M').length,
  total: eleves.length,
})

function AjoutProfil({ donnees, onClose, onAjoute }) {
  const [form, setForm] = useState({ classe: '', eleve: '', categorie: CATEGORIES[0].cle, precision: '' })
  const [busy, setBusy] = useState(false)

  async function enregistrer(e) {
    e.preventDefault()
    setBusy(true)
    try {
      await api.post('/profils-eleves', {
        eleve_id: Number(form.eleve),
        categorie: form.categorie,
        precision: form.precision.trim() || null,
      })
      onAjoute()
    } catch (error) {
      notify(error.response?.data?.message ?? 'Le profil n’a pas pu être enregistré.', { icon: 'error' })
      setBusy(false)
    }
  }

  return (
    <Modal title="Ajouter un élève" onClose={busy ? () => {} : onClose}>
      <form onSubmit={enregistrer} className="space-y-4">
        <label className="block text-sm">
          <span className="mb-1 block text-ink-700">Catégorie</span>
          <SelectField value={form.categorie} onChange={(e) => setForm((f) => ({ ...f, categorie: e.target.value }))} className="w-full">
            {CATEGORIES.map((c) => (
              <option key={c.cle} value={c.cle}>{c.label}</option>
            ))}
          </SelectField>
        </label>
        <ChoixEleve
          classes={donnees.classes}
          eleves={donnees.eleves}
          classeId={form.classe}
          eleveId={form.eleve}
          onClasse={(classe) => setForm((f) => ({ ...f, classe, eleve: '' }))}
          onEleve={(eleve) => setForm((f) => ({ ...f, eleve }))}
        />
        <label className="block text-sm">
          <span className="mb-1 block text-ink-700">Précision (facultatif)</span>
          <input
            type="text"
            maxLength={255}
            placeholder="Type de handicap, région d’origine…"
            value={form.precision}
            onChange={(e) => setForm((f) => ({ ...f, precision: e.target.value }))}
            className="field w-full"
          />
        </label>
        <div className="flex justify-end gap-2">
          <button type="button" onClick={onClose} disabled={busy} className="btn-secondary">Annuler</button>
          <button type="submit" disabled={busy || !form.eleve} className="btn-primary">{busy ? 'Enregistrement…' : 'Ajouter'}</button>
        </div>
      </form>
    </Modal>
  )
}

/**
 * Inclusion et profils spécifiques : effectifs par catégorie et listes
 * nominatives. Données sensibles, servies à la seule administration.
 */
export default function ProfilsElevesPage() {
  const { lancerTache } = useTaches()
  const { code, branding } = useTenant()
  const [annee, setAnnee] = useState('')
  const { donnees, erreur } = useInscrits(annee)
  const [profils, setProfils] = useState(null)
  const [erreurProfils, setErreurProfils] = useState(false)
  const [ajout, setAjout] = useState(false)
  const { ids, perimetre, reinitialiser, props } = useFiltresClasses(donnees?.classes)

  const chargerProfils = useCallback(() => {
    api
      .get('/profils-eleves')
      .then(({ data }) => setProfils(data))
      .catch(() => setErreurProfils(true))
  }, [])

  useEffect(chargerProfils, [chargerProfils])

  const listes = useMemo(() => {
    const classes = new Map((donnees?.classes ?? []).map((c) => [c.id, c.nom]))
    const parEleve = Map.groupBy
      ? Map.groupBy(profils ?? [], (p) => p.eleve_id)
      : (profils ?? []).reduce((m, p) => m.set(p.eleve_id, [...(m.get(p.eleve_id) ?? []), p]), new Map())
    const lignes = (donnees?.eleves ?? [])
      .filter((e) => ids.has(e.classe_id))
      .flatMap((e) =>
        (parEleve.get(e.eleve_id) ?? []).map((p) => ({
          ...e,
          classe: classes.get(e.classe_id),
          profil_id: p.id,
          categorie: p.categorie,
          precision: p.precision,
        })),
      )
    return CATEGORIES.map((c) => {
      const eleves = lignes.filter((l) => l.categorie === c.cle)
      return { ...c, eleves, effectif: compter(eleves) }
    })
  }, [donnees, profils, ids])

  async function retirer(eleve, categorie) {
    const ok = await confirmAction(`Retirer ${eleve.nom_complet} de la liste « ${categorie.label} » ?`, { confirmText: 'Retirer' })
    if (!ok) return
    try {
      await api.delete(`/profils-eleves/${eleve.profil_id}`)
      chargerProfils()
    } catch (error) {
      notify(error.response?.data?.message ?? 'Le retrait a échoué.', { icon: 'error' })
    }
  }

  function exporter(format) {
    const { label, ext } = FORMATS[format]
    const remplies = listes.filter((l) => l.eleves.length > 0)
    lancerTache({
      titre: `${label} — Profils spécifiques`,
      sousTitre: perimetre,
      executer: async (maj) => {
        maj(0.2, 'Préparation…')
        const g = await import('../lib/exports/generateurs')
        const titre = `Inclusion et profils spécifiques — ${donnees.annee}`
        let blob
        if (format === 'excel') {
          blob = g.genererExcel({
            etablissement: branding?.nom || branding?.nom_court || '',
            titre,
            sousTitre: perimetre,
            groupes: remplies.map((l) => ({ titre: l.label, lignes: l.eleves })),
            colonnes: COLONNES,
            options: { feuilleParGroupe: true },
          })
        } else {
          const { codeBarres, referenceDocument } = await import('../lib/exports/codebarres')
          const image = codeBarres(referenceDocument(code, 'PROFILS', donnees.annee))
          const options = {
            entete: await chargerEntete(),
            colonnes: COLONNES,
            orientation: 'paysage',
            documents: remplies.map((l) => ({
              groupe: { titre: l.label, lignes: l.eleves },
              titreFr: `${l.titreFr} — ${donnees.annee}`,
              titreEn: l.titreEn,
              effectif: l.effectif,
              codeBarres: image,
            })),
          }
          blob = format === 'pdf' ? g.genererPdf(options) : await g.genererWord(options)
        }
        telechargerBlob(blob, `profils-specifiques-${nomFichierSafe(donnees.annee)}.${ext}`)
        maj(1, 'Terminé')
      },
    })
  }

  const pret = donnees && profils

  return (
    <div>
      <div className="mb-4 flex flex-wrap items-start justify-between gap-3">
        <div>
          <h1 className="page-title mb-1">Inclusion et profils spécifiques</h1>
          <p className="page-subtitle">
            Effectifs et listes des élèves à besoins ou profils spécifiques. Réservé à l’administration.
          </p>
        </div>
        <div className="flex flex-wrap gap-2">
          <button type="button" onClick={() => setAjout(true)} disabled={!pret} className="btn-primary">
            <span className="material-symbols-rounded text-[18px]" aria-hidden="true">add</span>
            Ajouter un élève
          </button>
          <BoutonsFormats onExport={exporter} disabled={!pret || listes.every((l) => l.eleves.length === 0)} />
        </div>
      </div>

      <FiltresClasses {...props}>
        <ChoixAnnee
          value={annee}
          onChange={(a) => {
            setAnnee(a)
            reinitialiser()
          }}
        />
      </FiltresClasses>

      {erreur || erreurProfils ? (
        <p className="card p-6 text-center text-sm text-red-700">Les profils n’ont pas pu être chargés. Rechargez la page.</p>
      ) : !pret ? (
        <LoadingState />
      ) : (
        <>
          <section className="card mb-4 overflow-hidden">
            <div className="flex items-center justify-between gap-3 border-b border-ink-100 px-4 py-3">
              <h2 className="font-semibold text-ink-900">Effectifs par catégorie</h2>
              <span className="text-xs font-medium text-ink-500">{perimetre}</span>
            </div>
            <TableScroll>
              <table className="min-w-full text-sm text-ink-700">
                <thead className="border-b border-ink-100 text-xs font-bold tracking-wide text-ink-500 uppercase">
                  <tr>
                    <th scope="col" className="px-4 py-2.5 text-left">Catégorie</th>
                    {['Filles', 'Garçons', 'Total'].map((t) => (
                      <th key={t} scope="col" className="px-4 py-2.5 text-right">{t}</th>
                    ))}
                  </tr>
                </thead>
                <tbody className="divide-y divide-ink-100">
                  {listes.map((l) => (
                    <tr key={l.cle}>
                      <td className="px-4 py-2.5 font-medium text-ink-900">{l.label}</td>
                      <td className="px-4 py-2.5 text-right tabular-nums">{l.effectif.filles}</td>
                      <td className="px-4 py-2.5 text-right tabular-nums">{l.effectif.garcons}</td>
                      <td className="px-4 py-2.5 text-right font-bold tabular-nums text-ink-900">{l.effectif.total}</td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </TableScroll>
          </section>

          {listes.map((l) => (
            <section key={l.cle} className="card mb-4 overflow-hidden">
              <div className="flex items-center justify-between gap-3 border-b border-ink-100 px-4 py-3">
                <h2 className="font-semibold text-ink-900">{l.titreFr}</h2>
                <span className="text-xs font-medium text-ink-500">
                  {l.eleves.length} élève{l.eleves.length > 1 ? 's' : ''}
                </span>
              </div>
              {l.eleves.length === 0 ? (
                <p className="px-4 py-6 text-center text-sm text-ink-500">Aucun élève dans cette catégorie.</p>
              ) : (
                <TableScroll>
                  <table className="min-w-full text-sm text-ink-700">
                    <thead className="border-b border-ink-100 text-left text-xs font-bold tracking-wide text-ink-500 uppercase">
                      <tr>
                        {['N°', 'Élève', 'Sexe', 'Naissance', 'Classe', 'Matricule national', 'Matricule interne', 'Précision', ''].map((t) => (
                          <th key={t} scope="col" className="px-4 py-2.5 whitespace-nowrap">{t}</th>
                        ))}
                      </tr>
                    </thead>
                    <tbody className="divide-y divide-ink-100">
                      {l.eleves.map((e, i) => (
                        <tr key={e.profil_id} className="hover:bg-ink-50">
                          <td className="px-4 py-2.5 tabular-nums">{i + 1}</td>
                          <td className="px-4 py-2.5 font-medium text-ink-900">{e.nom_complet}</td>
                          <td className="px-4 py-2.5">{e.sexe || '—'}</td>
                          <td className="px-4 py-2.5">
                            <span className="block">{formatDate(e.date_naissance)}</span>
                            <span className="block text-xs text-ink-500">{e.lieu_naissance}</span>
                          </td>
                          <td className="px-4 py-2.5 whitespace-nowrap">{e.classe}</td>
                          <td className="px-4 py-2.5 tabular-nums">{e.matricule_national || '—'}</td>
                          <td className="px-4 py-2.5">{e.matricule}</td>
                          <td className="px-4 py-2.5">{e.precision || '—'}</td>
                          <td className="px-4 py-2.5 text-right">
                            <button type="button" onClick={() => retirer(e, l)} className="btn-ghost text-sm text-red-700">Retirer</button>
                          </td>
                        </tr>
                      ))}
                    </tbody>
                  </table>
                </TableScroll>
              )}
            </section>
          ))}
        </>
      )}

      {ajout && (
        <AjoutProfil
          donnees={donnees}
          onClose={() => setAjout(false)}
          onAjoute={() => {
            setAjout(false)
            chargerProfils()
          }}
        />
      )}
    </div>
  )
}
