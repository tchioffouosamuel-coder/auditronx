import SelectField from '../components/SelectField'
import { useCallback, useEffect, useState } from 'react'
import { useNavigate } from 'react-router-dom'
import LoadingState from '../components/LoadingState'
import GrilleNotes from '../components/notes/GrilleNotes'
import { messageErreur, telechargerReleve } from '../lib/notes'
import { useAuth } from '../context/AuthContext'
import api from '../lib/api'

/**
 * Les notes de l'enseignant : ses modules, classe par classe, et pour chacun
 * la grille de saisie et les relevés.
 *
 * L'enseignant ne voit que les modules qui lui sont attribués (écran
 * « Attribution des modules » de l'administration) ; c'est l'API qui fait le
 * tri, l'écran n'a rien à cacher.
 *
 * Pleine largeur, hors du cadre mobile du portail : la grille et ses
 * colonnes de notes ne tiennent pas sur la largeur d'un téléphone.
 */
export default function EnseignantNotesPage() {
  const navigate = useNavigate()
  const { user } = useAuth()
  const [trimestre, setTrimestre] = useState(1)
  const [annee, setAnnee] = useState('')
  const [annees, setAnnees] = useState([])
  const [donnees, setDonnees] = useState(null)
  const [erreur, setErreur] = useState('')
  const [courant, setCourant] = useState(null) // { classe, module }
  const [busy, setBusy] = useState(false)

  const charger = useCallback(() => {
    setErreur('')
    api
      .get('/mes-modules', { params: { trimestre, ...(annee ? { annee } : {}) } })
      .then(({ data }) => setDonnees(data))
      .catch((error) => setErreur(messageErreur(error, 'Impossible de charger vos modules.')))
  }, [trimestre, annee])

  useEffect(() => {
    setDonnees(null)
    setCourant(null)
    charger()
  }, [charger])

  useEffect(() => {
    api
      .get('/eleves/annees')
      .then(({ data }) => setAnnees(data))
      .catch(() => setAnnees([]))
  }, [])

  const contexte = (classe) => ({ classe_id: classe.id, trimestre, annee })

  async function releve(classe, module, vierge) {
    setBusy(true)
    try {
      await telechargerReleve(contexte(classe), { classeModuleId: module.classe_module_id, code: module.code, vierge })
    } finally {
      setBusy(false)
    }
  }

  async function releveModele(classe) {
    setBusy(true)
    try {
      await telechargerReleve(contexte(classe), { sansModule: true })
    } finally {
      setBusy(false)
    }
  }

  const nombreTrimestres = donnees?.nombre_trimestres ?? 3

  return (
    <div className="min-h-screen bg-ink-50">
      <header className="sticky top-0 z-20 flex h-16 items-center gap-2 bg-brand-950 px-2 text-white">
        <button
          type="button"
          onClick={() => (courant ? setCourant(null) : navigate('/enseignant'))}
          aria-label="Retour"
          className="grid h-11 w-11 place-items-center rounded-full transition hover:bg-white/10"
        >
          <span aria-hidden="true" className="material-symbols-rounded">
            arrow_back
          </span>
        </button>
        <div className="min-w-0 flex-1">
          <h1 className="truncate text-lg font-semibold">Mes notes</h1>
          <p className="truncate text-xs text-white/70">{user?.nom}</p>
        </div>
      </header>

      <main className="mx-auto max-w-6xl p-4">
        <div className="mb-4 flex flex-wrap items-end gap-3">
          <label className="text-sm">
            <span className="mb-1 block text-ink-700">Trimestre</span>
            <SelectField value={trimestre} onChange={(e) => setTrimestre(Number(e.target.value))} className="field w-36 py-2">
              {Array.from({ length: nombreTrimestres }, (_, i) => i + 1).map((t) => (
                <option key={t} value={t}>
                  Trimestre {t}
                </option>
              ))}
            </SelectField>
          </label>
          <label className="text-sm">
            <span className="mb-1 block text-ink-700">Année</span>
            <SelectField value={annee} onChange={(e) => setAnnee(e.target.value)} className="field w-40 py-2">
              <option value="">En cours</option>
              {annees.map((a) => (
                <option key={a} value={a}>
                  {a}
                </option>
              ))}
            </SelectField>
          </label>
        </div>

        {erreur && <div className="card mb-4 p-4 text-sm text-red-700">{erreur}</div>}
        {!erreur && !donnees && <LoadingState />}

        {courant && (
          <GrilleNotes
            contexte={contexte(courant.classe)}
            module={courant.module}
            onRetour={() => setCourant(null)}
            onEnregistre={charger}
          />
        )}

        {donnees && !courant && donnees.classes.length === 0 && (
          <div className="card p-6 text-sm text-ink-600">
            Aucun module ne vous est attribué pour le moment. L’administration attribue les modules aux enseignants
            classe par classe ; vous verrez ici ceux qui vous reviennent.
          </div>
        )}

        {donnees && !courant && (
          <div className="space-y-4">
            {donnees.classes.map(({ classe, effectif, modules }) => (
              <section key={classe.id} className="card overflow-hidden p-0">
                <div className="flex flex-wrap items-baseline justify-between gap-2 border-b border-ink-100 bg-white px-4 py-3">
                  <h2 className="font-semibold text-ink-900">
                    {classe.code} · {classe.nom}
                  </h2>
                  <div className="flex flex-wrap items-center gap-3">
                    <span className="text-xs text-ink-500">
                      {[classe.niveau, classe.specialite?.code, `${effectif} élève(s)`].filter(Boolean).join(' · ')}
                    </span>
                    <button
                      type="button"
                      disabled={busy}
                      onClick={() => releveModele(classe)}
                      className="btn-ghost"
                      title="Page vierge : matière et enseignant à remplir au stylo, avec la liste des élèves"
                    >
                      Relevé modèle vierge
                    </button>
                  </div>
                </div>
                <ul>
                  {modules.map((module) => {
                    const complet = module.attendus > 0 && module.saisies >= module.attendus
                    return (
                      <li
                        key={module.classe_module_id}
                        className="flex flex-wrap items-center gap-3 border-t border-ink-100 px-4 py-3 first:border-t-0"
                      >
                        <div className="min-w-0 flex-1">
                          <p className="font-medium text-ink-900">
                            {module.code} · {module.intitule}
                          </p>
                          <p className="text-xs text-ink-500">
                            {module.programme ? (
                              <span className={complet ? 'text-brand-700' : 'text-amber-700'}>
                                {module.saisies} / {module.attendus} note(s) trimestrielle(s)
                              </span>
                            ) : (
                              <span>Non programmé au trimestre {trimestre}</span>
                            )}
                            {module.credit != null && ` · ${module.credit} crédit(s)`}
                          </p>
                        </div>
                        {module.programme && (
                          <div className="flex flex-wrap gap-2">
                            <button type="button" disabled={busy} onClick={() => releve(classe, module, true)} className="btn-ghost">
                              Relevé annuel vierge
                            </button>
                            <button type="button" disabled={busy} onClick={() => releve(classe, module, false)} className="btn-ghost">
                              Relevé annuel rempli
                            </button>
                            <button type="button" onClick={() => setCourant({ classe, module })} className="btn-primary">
                              Saisir
                            </button>
                          </div>
                        )}
                      </li>
                    )
                  })}
                </ul>
              </section>
            ))}
          </div>
        )}
      </main>
    </div>
  )
}