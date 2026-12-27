import TableScroll from '../components/TableScroll'
import { Fragment, useCallback, useEffect, useMemo, useState } from 'react'
import { useNavigate, useSearchParams } from 'react-router-dom'
import LoadingState from '../components/LoadingState'
import SearchSelect from '../components/SearchSelect'
import { messageErreur } from '../lib/notes'
import api from '../lib/api'
import fetchAllPages from '../lib/fetchAllPages'
import { notify } from '../lib/swal'

/**
 * Attribution des modules aux enseignants, classe par classe.
 *
 * L'attribution fait deux choses : elle met les initiales de l'enseignant
 * dans la colonne « SIGN » du bulletin, et elle ouvre à cet enseignant la
 * saisie des notes du module — il ne voit que les modules qui lui sont
 * attribués.
 *
 * Deux lectures du même tableau : par classe, pour attribuer ; par
 * enseignant, pour vérifier la charge de chacun.
 */
export default function AttributionsPage() {
  const [params, setParams] = useSearchParams()
  const [vue, setVue] = useState(params.get('vue') === 'enseignants' ? 'enseignants' : 'classes')

  function changerVue(nouvelle) {
    setVue(nouvelle)
    setParams((p) => {
      const suivants = new URLSearchParams(p)
      suivants.set('vue', nouvelle)
      return suivants
    })
  }

  return (
    <div>
      <div className="mb-4">
        <h1 className="page-title">Attribution des enseignements</h1>
        <p className="page-subtitle">
          Qui enseigne quoi dans quelle classe — modules pour l’APC, matières pour l’ancien système. Un enseignant ne
          saisit que les notes des enseignements qui lui sont attribués ici.
        </p>
      </div>

      <div className="mb-4 inline-flex rounded-xl border border-ink-100 bg-white p-1 text-sm">
        {[
          ['classes', 'Par classe'],
          ['enseignants', 'Par enseignant'],
        ].map(([id, libelle]) => (
          <button
            key={id}
            type="button"
            onClick={() => changerVue(id)}
            className={`rounded-lg px-4 py-1.5 font-medium transition ${vue === id ? 'bg-brand-700 text-white' : 'text-ink-600 hover:bg-ink-50'}`}
          >
            {libelle}
          </button>
        ))}
      </div>

      {vue === 'classes' ? <ParClasse /> : <ParEnseignant />}
    </div>
  )
}

function ParClasse() {
  const navigate = useNavigate()
  const [params, setParams] = useSearchParams()
  const classeId = params.get('classe') ?? ''

  const [resume, setResume] = useState(null)
  const [enseignants, setEnseignants] = useState([])
  const [detail, setDetail] = useState(null)
  const [lignes, setLignes] = useState([])
  const [busy, setBusy] = useState(false)

  const chargerResume = useCallback(() => {
    api.get('/attributions').then(({ data }) => setResume(data.classes))
  }, [])

  useEffect(() => {
    chargerResume()
    fetchAllPages('/personnel').then(setEnseignants)
  }, [chargerResume])

  const classeResume = resume?.find((c) => String(c.id) === String(classeId))
  const estClassique = classeResume?.systeme_notation === 'classique'

  useEffect(() => {
    // Les classes classiques passent par l'attribution des matières (plus bas) :
    // inutile d'aller chercher une maquette de modules qu'elles n'ont pas.
    if (!classeId || estClassique) {
      setDetail(null)
      return
    }
    let actif = true
    setDetail(null)
    api.get('/attributions', { params: { classe_id: classeId } }).then(({ data }) => {
      if (!actif) return
      setDetail(data)
      setLignes(data.lignes)
    })
    return () => {
      actif = false
    }
  }, [classeId, estClassique])

  const options = useMemo(
    () =>
      enseignants.map((e) => ({
        value: e.id,
        label: [e.nom, e.matricule, e.fonction].filter(Boolean).join(' · '),
      })),
    [enseignants],
  )

  const modifiees = lignes.filter((l) => {
    const origine = detail?.lignes.find((o) => o.classe_module_id === l.classe_module_id)
    return origine && (origine.enseignant_id ?? null) !== (l.enseignant_id ?? null)
  })

  function choisirClasse(id) {
    setParams((p) => {
      const suivants = new URLSearchParams(p)
      if (id) suivants.set('classe', id)
      else suivants.delete('classe')
      return suivants
    })
  }

  function definir(classeModuleId, enseignantId) {
    setLignes((actuelles) =>
      actuelles.map((l) =>
        l.classe_module_id === classeModuleId ? { ...l, enseignant_id: enseignantId === '' ? null : Number(enseignantId) } : l,
      ),
    )
  }

  /** Un même enseignant pour tous les modules encore sans titulaire — le cas d'un professeur principal. */
  function completerAvec(enseignantId) {
    if (!enseignantId) return
    setLignes((actuelles) =>
      actuelles.map((l) => (l.enseignant_id ? l : { ...l, enseignant_id: Number(enseignantId) })),
    )
  }

  async function enregistrer() {
    setBusy(true)
    try {
      const { data } = await api.put('/attributions', {
        attributions: modifiees.map((l) => ({ classe_module_id: l.classe_module_id, enseignant_id: l.enseignant_id })),
      })
      setDetail(data)
      setLignes(data.lignes)
      chargerResume()
      notify(`${data.modifiees} attribution(s) enregistrée(s).`, { icon: 'success' })
    } catch (error) {
      notify(messageErreur(error, 'L’enregistrement a échoué.'), { icon: 'error' })
    } finally {
      setBusy(false)
    }
  }

  if (!resume) return <LoadingState />

  // Vue liste : la grille des classes, comme dans smapp (et le conseil de
  // classe). On entre dans une classe en cliquant sa carte ; l'écran
  // d'attribution s'ouvre alors seul, avec un fil d'Ariane de retour.
  if (!classeId) {
    return <GrilleClasses resume={resume} onPick={(id) => choisirClasse(String(id))} />
  }

  // Classe à l'ancien système : on attribue les matières, pas des modules.
  if (estClassique) {
    return (
      <AttributionMatieres
        classeId={classeId}
        options={options}
        onRetour={() => choisirClasse('')}
        onEnregistre={chargerResume}
        navigate={navigate}
      />
    )
  }

  // Vue d'une classe : plein écran, précédée du retour à la liste.
  return (
    <div>
      <button type="button" onClick={() => choisirClasse('')} className="btn-ghost mb-3">
        ← Toutes les classes
      </button>

      {!detail && <LoadingState />}

      {detail && (
        <>
          <div className="mb-3 flex flex-wrap items-center justify-between gap-3">
              <div>
                <h2 className="text-base font-medium text-ink-900">
                  {detail.classe.nom || detail.classe.code}
                </h2>
                <p className="text-sm text-ink-500">
                  {[detail.classe.niveau, detail.classe.specialite && `${detail.classe.specialite.code} — ${detail.classe.specialite.nom}`]
                    .filter(Boolean)
                    .join(' · ') || 'Niveau et spécialité à renseigner'}
                </p>
              </div>
              <div className="flex flex-wrap items-center gap-2">
                <button type="button" onClick={() => navigate(`/classes/${detail.classe.id}/maquette`)} className="btn-ghost">
                  Maquette
                </button>
                <button type="button" disabled={busy || modifiees.length === 0} onClick={enregistrer} className="btn-primary">
                  {busy ? 'Enregistrement…' : `Enregistrer${modifiees.length ? ` (${modifiees.length})` : ''}`}
                </button>
              </div>
            </div>

            {lignes.length === 0 ? (
              <div className="card border-amber-200 bg-amber-50 p-4 text-sm text-amber-800">
                Aucun module dans la maquette de cette classe
                {detail.obstacle ? ` : ${detail.obstacle}.` : '.'} Les modules d’une classe viennent du référentiel de sa
                spécialité, pour son niveau.
              </div>
            ) : (
              <>
                <div className="card mb-3 flex flex-wrap items-center gap-3 p-3 text-sm">
                  <span className="text-ink-600">Compléter les modules sans enseignant avec :</span>
                  <div className="w-full sm:w-72">
                    <SearchSelect options={options} value="" onChange={completerAvec} placeholder="Choisir un enseignant…" />
                  </div>
                </div>

                {/* Mobile : une carte par module, sélecteur pleine largeur —
                    plus de tableau à faire défiler horizontalement. */}
                <div className="space-y-2 lg:hidden">
                  {lignes.map((ligne, index) => (
                    <Fragment key={ligne.classe_module_id}>
                      {ligne.bloc !== lignes[index - 1]?.bloc && (
                        <p className="pt-2 text-xs font-semibold uppercase tracking-wide text-brand-800">
                          {ligne.bloc_libelle ?? 'Autres modules'}
                        </p>
                      )}
                      <div className="card p-3">
                        <p className="font-medium text-ink-900">
                          <span className="text-ink-500">{ligne.code}</span> · {ligne.intitule}
                        </p>
                        <p className="mb-2 text-xs text-ink-500">
                          {ligne.credit != null ? `${ligne.credit} crédit(s)` : 'crédit —'}
                          {' · '}
                          {ligne.trimestres.length ? ligne.trimestres.map((t) => `T${t}`).join(' ') : 'non programmé'}
                        </p>
                        <SearchSelect
                          id={`m-enseignant-${ligne.classe_module_id}`}
                          options={options}
                          value={ligne.enseignant_id ?? ''}
                          onChange={(valeur) => definir(ligne.classe_module_id, valeur)}
                          placeholder="Non attribué"
                        />
                      </div>
                    </Fragment>
                  ))}
                </div>

                {/* Desktop : le tableau dense. */}
                <TableScroll className="card hidden p-0 lg:block">
                  <table className="w-full min-w-[44rem] text-sm">
                    <thead className="bg-ink-50 text-left text-xs uppercase tracking-wide text-ink-500">
                      <tr>
                        <th className="px-3 py-2">Code</th>
                        <th className="px-3 py-2">Module</th>
                        <th className="px-3 py-2">Crédit</th>
                        <th className="px-3 py-2">Trim.</th>
                        <th className="w-80 px-3 py-2">Enseignant</th>
                      </tr>
                    </thead>
                    <tbody>
                      {lignes.map((ligne, index) => (
                        <Fragment key={ligne.classe_module_id}>
                          {ligne.bloc !== lignes[index - 1]?.bloc && (
                            <tr>
                              <th
                                colSpan={5}
                                className="bg-brand-50 px-3 py-1 text-left text-xs font-semibold uppercase tracking-wide text-brand-800"
                              >
                                {ligne.bloc_libelle ?? 'Autres modules'}
                              </th>
                            </tr>
                          )}
                          <tr className="border-t border-ink-100">
                            <td className="px-3 py-2 font-medium">{ligne.code}</td>
                            <td className="px-3 py-2">{ligne.intitule}</td>
                            <td className="px-3 py-2">{ligne.credit ?? '—'}</td>
                            <td className="px-3 py-2 text-xs text-ink-500">
                              {ligne.trimestres.length ? ligne.trimestres.map((t) => `T${t}`).join(' ') : 'non programmé'}
                            </td>
                            <td className="px-3 py-2">
                              <SearchSelect
                                id={`enseignant-${ligne.classe_module_id}`}
                                options={options}
                                value={ligne.enseignant_id ?? ''}
                                onChange={(valeur) => definir(ligne.classe_module_id, valeur)}
                                placeholder="Non attribué"
                              />
                            </td>
                          </tr>
                        </Fragment>
                      ))}
                    </tbody>
                  </table>
                </TableScroll>
              </>
            )}
        </>
      )}
    </div>
  )
}

/**
 * Attribution des matières d'une classe à l'ancien système (classique) : chaque
 * matière de la classe reçoit son enseignant. Le coefficient se règle ailleurs
 * (page « Matières & coefficients ») ; ici on ne touche qu'à l'enseignant, à
 * l'image de l'attribution des modules pour l'APC.
 */
function AttributionMatieres({ classeId, options, onRetour, onEnregistre, navigate }) {
  const [detail, setDetail] = useState(null)
  const [lignes, setLignes] = useState([])
  const [busy, setBusy] = useState(false)

  const charger = useCallback(() => {
    api.get(`/classes/${classeId}/matieres`).then(({ data }) => {
      setDetail(data)
      setLignes(data.lignes)
    })
  }, [classeId])

  useEffect(() => {
    charger()
  }, [charger])

  const modifiees = lignes.filter((l) => {
    const origine = detail?.lignes.find((o) => o.discipline_id === l.discipline_id)
    return origine && (origine.enseignant_id ?? null) !== (l.enseignant_id ?? null)
  })

  function definir(disciplineId, enseignantId) {
    setLignes((actuelles) =>
      actuelles.map((l) =>
        l.discipline_id === disciplineId ? { ...l, enseignant_id: enseignantId === '' ? null : Number(enseignantId) } : l,
      ),
    )
  }

  function completerAvec(enseignantId) {
    if (!enseignantId) return
    setLignes((actuelles) => actuelles.map((l) => (l.enseignant_id ? l : { ...l, enseignant_id: Number(enseignantId) })))
  }

  async function enregistrer() {
    setBusy(true)
    try {
      const { data } = await api.put(`/classes/${classeId}/matieres`, {
        lignes: lignes.map((l) => ({
          discipline_id: l.discipline_id,
          coefficient: l.coefficient,
          enseignant_id: l.enseignant_id ?? null,
          ordre: l.ordre,
        })),
      })
      const nb = modifiees.length
      setDetail(data)
      setLignes(data.lignes)
      onEnregistre?.()
      notify(`${nb} attribution(s) enregistrée(s).`, { icon: 'success' })
    } catch (error) {
      notify(messageErreur(error, 'L’enregistrement a échoué.'), { icon: 'error' })
    } finally {
      setBusy(false)
    }
  }

  return (
    <div>
      <button type="button" onClick={onRetour} className="btn-ghost mb-3">
        ← Toutes les classes
      </button>

      {!detail && <LoadingState />}

      {detail && (
        <>
          <div className="mb-3 flex flex-wrap items-center justify-between gap-3">
            <div>
              <h2 className="text-base font-medium text-ink-900">
                {detail.classe.nom || detail.classe.code}
              </h2>
              <p className="text-sm text-ink-500">
                {[detail.classe.niveau, detail.classe.specialite && `${detail.classe.specialite.code} — ${detail.classe.specialite.nom}`]
                  .filter(Boolean)
                  .join(' · ') || 'Niveau et spécialité à renseigner'}
                {' · '}
                <span className="text-ink-400">ancien système (matières)</span>
              </p>
            </div>
            <div className="flex flex-wrap items-center gap-2">
              <button type="button" onClick={() => navigate(`/classes/${detail.classe.id}/matieres`)} className="btn-ghost">
                Matières &amp; coefficients
              </button>
              <button type="button" disabled={busy || modifiees.length === 0} onClick={enregistrer} className="btn-primary">
                {busy ? 'Enregistrement…' : `Enregistrer${modifiees.length ? ` (${modifiees.length})` : ''}`}
              </button>
            </div>
          </div>

          {lignes.length === 0 ? (
            <div className="card border-amber-200 bg-amber-50 p-4 text-sm text-amber-800">
              Aucune matière dans cette classe. Ajoutez d’abord ses matières et coefficients depuis
              <button
                type="button"
                onClick={() => navigate(`/classes/${detail.classe.id}/matieres`)}
                className="mx-1 font-semibold underline"
              >
                Matières &amp; coefficients
              </button>
              , puis revenez les attribuer.
            </div>
          ) : (
            <>
              <div className="card mb-3 flex flex-wrap items-center gap-3 p-3 text-sm">
                <span className="text-ink-600">Compléter les matières sans enseignant avec :</span>
                <div className="w-full sm:w-72">
                  <SearchSelect options={options} value="" onChange={completerAvec} placeholder="Choisir un enseignant…" />
                </div>
              </div>

              {/* Mobile : une carte par matière. */}
              <div className="space-y-2 lg:hidden">
                {lignes.map((ligne) => (
                  <div key={ligne.discipline_id} className="card p-3">
                    <p className="font-medium text-ink-900">
                      <span className="text-ink-500">{ligne.code}</span> · {ligne.nom}
                    </p>
                    <p className="mb-2 text-xs text-ink-500">coefficient {ligne.coefficient}</p>
                    <SearchSelect
                      id={`m-ens-${ligne.discipline_id}`}
                      options={options}
                      value={ligne.enseignant_id ?? ''}
                      onChange={(valeur) => definir(ligne.discipline_id, valeur)}
                      placeholder="Non attribué"
                    />
                  </div>
                ))}
              </div>

              {/* Desktop : le tableau dense. */}
              <TableScroll className="card hidden p-0 lg:block">
                <table className="w-full min-w-[44rem] text-sm">
                  <thead className="bg-ink-50 text-left text-xs uppercase tracking-wide text-ink-500">
                    <tr>
                      <th className="px-3 py-2">Code</th>
                      <th className="px-3 py-2">Matière</th>
                      <th className="px-3 py-2">Coef.</th>
                      <th className="w-80 px-3 py-2">Enseignant</th>
                    </tr>
                  </thead>
                  <tbody>
                    {lignes.map((ligne) => (
                      <tr key={ligne.discipline_id} className="border-t border-ink-100">
                        <td className="px-3 py-2 font-medium">{ligne.code}</td>
                        <td className="px-3 py-2">{ligne.nom}</td>
                        <td className="px-3 py-2">{ligne.coefficient}</td>
                        <td className="px-3 py-2">
                          <SearchSelect
                            id={`ens-${ligne.discipline_id}`}
                            options={options}
                            value={ligne.enseignant_id ?? ''}
                            onChange={(valeur) => definir(ligne.discipline_id, valeur)}
                            placeholder="Non attribué"
                          />
                        </td>
                      </tr>
                    ))}
                  </tbody>
                </table>
              </TableScroll>
            </>
          )}
        </>
      )}
    </div>
  )
}

/**
 * Tableau d'entrée des classes (même présentation que ClassesTable) : une ligne
 * par classe, avec l'état d'attribution (modules pourvus / total). On clique une
 * ligne pour ouvrir l'écran d'attribution de la classe.
 */
function GrilleClasses({ resume, onPick }) {
  const [q, setQ] = useState('')

  if (resume.length === 0) {
    return <div className="card p-6 text-sm text-ink-500">Aucune classe.</div>
  }

  const terme = q.trim().toLowerCase()
  const visibles = terme
    ? resume.filter((c) =>
        `${c.code} ${c.nom ?? ''} ${c.niveau ?? ''} ${c.specialite?.code ?? ''}`.toLowerCase().includes(terme),
      )
    : resume

  return (
    <div>
      <div className="relative mb-4 w-full max-w-sm">
        <span
          aria-hidden="true"
          className="material-symbols-rounded absolute top-1/2 left-3 -translate-y-1/2 text-[18px] text-ink-300"
        >
          search
        </span>
        <input
          type="search"
          value={q}
          onChange={(e) => setQ(e.target.value)}
          placeholder="Rechercher une classe…"
          aria-label="Rechercher une classe"
          className="field w-full py-2 pl-9"
        />
      </div>

      {visibles.length === 0 ? (
        <p className="py-8 text-center text-sm text-ink-500">Aucune classe pour cette recherche.</p>
      ) : (
        <TableScroll className="card">
          <table className="w-full text-sm">
            <thead className="bg-brand-50/80 text-xs font-bold tracking-wide text-ink-500 uppercase">
              <tr>
                <th className="px-4 py-2.5 text-left">Classe</th>
                <th className="px-4 py-2.5 text-left">Nom</th>
                <th className="px-4 py-2.5 text-right">Attribution</th>
              </tr>
            </thead>
            <tbody className="divide-y divide-ink-100">
              {visibles.map((c) => {
                const complet = c.modules > 0 && c.attribues === c.modules
                const vide = c.systeme_notation === 'classique' ? 'sans matière' : 'sans module'
                return (
                  <tr
                    key={c.id}
                    onClick={() => onPick(c.id)}
                    className="cursor-pointer transition-colors hover:bg-brand-50/60"
                  >
                    <td className="px-4 py-2.5 font-semibold whitespace-nowrap text-ink-900">{c.code}</td>
                    <td className="px-4 py-2.5 text-ink-600">
                      {[c.nom, c.niveau, c.specialite?.code].filter(Boolean).join(' · ') || 'Niveau et spécialité à renseigner'}
                    </td>
                    <td className="px-4 py-2.5 text-right">
                      <span
                        className={`inline-block rounded-full px-2 py-0.5 text-xs font-semibold ${
                          c.modules === 0
                            ? 'bg-ink-100 text-ink-500'
                            : complet
                              ? 'bg-green-100 text-green-800'
                              : 'bg-amber-100 text-amber-800'
                        }`}
                      >
                        {c.modules === 0 ? vide : `${c.attribues}/${c.modules}`}
                      </span>
                    </td>
                  </tr>
                )
              })}
            </tbody>
          </table>
        </TableScroll>
      )}
    </div>
  )
}

function ParEnseignant() {
  const [donnees, setDonnees] = useState(null)
  const [filtre, setFiltre] = useState('')
  const [avecModules, setAvecModules] = useState(true)
  const [ouverts, setOuverts] = useState(() => new Set())

  function basculer(id) {
    setOuverts((set) => {
      const copie = new Set(set)
      copie.has(id) ? copie.delete(id) : copie.add(id)
      return copie
    })
  }

  useEffect(() => {
    api.get('/attributions/enseignants').then(({ data }) => setDonnees(data))
  }, [])

  if (!donnees) return <LoadingState />

  const recherche = filtre.trim().toLowerCase()
  const liste = donnees.enseignants.filter(
    (e) =>
      (!avecModules || e.modules.length > 0) &&
      (!recherche ||
        e.nom.toLowerCase().includes(recherche) ||
        e.modules.some((m) => `${m.classe_code} ${m.code} ${m.intitule}`.toLowerCase().includes(recherche))),
  )

  return (
    <>
      <div className="mb-3 flex flex-wrap items-center gap-4">
        <input
          type="search"
          value={filtre}
          onChange={(e) => setFiltre(e.target.value)}
          placeholder="Enseignant, classe ou module…"
          className="field w-full sm:w-72"
        />
        <label className="flex items-center gap-2 text-sm text-ink-700">
          <input type="checkbox" checked={avecModules} onChange={(e) => setAvecModules(e.target.checked)} />
          Seulement ceux qui ont des modules
        </label>
        {donnees.non_attribues > 0 && (
          <span className="text-sm text-amber-700">{donnees.non_attribues} module(s) encore sans enseignant</span>
        )}
      </div>

      {/* Un enseignant par ligne, chevron pour dérouler ses modules : la liste
          tient en largeur (le code de classe devient une pastille qui ne
          chevauche plus le nom du module). */}
      <div className="card divide-y divide-ink-100 overflow-hidden">
        {liste.map((e) => {
          const heures = e.modules.reduce((total, m) => total + (m.volume_horaire ?? 0), 0)
          const ouvert = ouverts.has(e.id)
          return (
            <div key={e.id}>
              <button
                type="button"
                onClick={() => basculer(e.id)}
                aria-expanded={ouvert}
                className="flex w-full items-center gap-3 px-4 py-3 text-left transition-colors hover:bg-brand-50/50"
              >
                <span
                  aria-hidden="true"
                  className={`material-symbols-rounded shrink-0 text-[20px] text-ink-400 transition-transform ${ouvert ? 'rotate-90' : ''}`}
                >
                  chevron_right
                </span>
                <span className="min-w-0 flex-1">
                  <span className="block truncate font-medium text-ink-900">{e.nom}</span>
                  <span className="block truncate text-xs text-ink-500">
                    {[e.matricule, e.fonction].filter(Boolean).join(' · ')}
                  </span>
                </span>
                <span className="shrink-0 rounded-full bg-brand-50 px-2.5 py-0.5 text-xs font-semibold text-brand-800">
                  {e.modules.length} module(s){heures ? ` · ${heures} h` : ''}
                </span>
              </button>

              {ouvert && (
                <div className="bg-ink-50/40 px-4 pb-3">
                  {e.modules.length === 0 ? (
                    <p className="py-2 text-sm text-ink-400">Aucun module attribué.</p>
                  ) : (
                    <ul className="divide-y divide-ink-100/70">
                      {e.modules.map((m) => (
                        <li key={m.classe_module_id} className="flex flex-wrap items-baseline gap-x-2 gap-y-0.5 py-2 text-sm">
                          <span className="rounded bg-brand-100 px-1.5 py-0.5 text-xs font-semibold whitespace-nowrap text-brand-700">
                            {m.classe_code}
                          </span>
                          <strong className="font-semibold text-ink-800">{m.code}</strong>
                          <span className="min-w-0 text-ink-600">· {m.intitule}</span>
                          {m.volume_horaire ? (
                            <span className="ml-auto shrink-0 text-xs text-ink-400">{m.volume_horaire} h</span>
                          ) : null}
                        </li>
                      ))}
                    </ul>
                  )}
                </div>
              )}
            </div>
          )
        })}
        {liste.length === 0 && <p className="px-4 py-6 text-sm text-ink-500">Aucun enseignant ne correspond.</p>}
      </div>
    </>
  )
}
