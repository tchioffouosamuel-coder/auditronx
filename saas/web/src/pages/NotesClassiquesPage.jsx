import TableScroll from '../components/TableScroll'
import SelectField from '../components/SelectField'
import { Fragment, useCallback, useEffect, useMemo, useState } from 'react'
import ClassesTable from '../components/ClassesTable'
import LoadingState from '../components/LoadingState'
import api from '../lib/api'
import { chargerEntete } from '../lib/exports/entete'
import { nomFichierSafe, telechargerBlob } from '../lib/exports/telecharger'
import fetchAllPages from '../lib/fetchAllPages'
import { notify } from '../lib/swal'

/** Messages de validation Laravel aplatis en une phrase. */
function messageErreur(error, defaut) {
  const erreurs = error.response?.data?.errors
  return erreurs ? Object.values(erreurs).flat().join(' ') : (error.response?.data?.message ?? defaut)
}

/**
 * Saisie des notes de l'ancien système (classique), côté administration.
 *
 * Une classe en système classique, un trimestre, une séquence : on ouvre une
 * matière et on saisit une note /20 par élève. L'écran d'entrée montre
 * l'avancement matière par matière et séquence par séquence — ce qu'il reste à
 * remplir avant le conseil.
 */
export default function NotesClassiquesPage({ classeImposee = null, onRetour = null }) {
  const [classes, setClasses] = useState([])
  const [chargementClasses, setChargementClasses] = useState(!classeImposee)
  const [annees, setAnnees] = useState([])
  const [recherche, setRecherche] = useState('')
  const [contexte, setContexte] = useState({
    classe_id: classeImposee?.id ?? '',
    trimestre: 1,
    sequence: 1,
    annee: '',
  })

  const [avancement, setAvancement] = useState(null)
  const [matiereCourante, setMatiereCourante] = useState(null)

  useEffect(() => {
    // Quand la classe est imposée par l'aiguilleur, pas de liste à charger.
    if (!classeImposee) {
      fetchAllPages('/classes')
        .then((liste) => setClasses(liste.filter((c) => c.systeme_notation === 'classique')))
        .finally(() => setChargementClasses(false))
    }
    api.get('/eleves/annees').then(({ data }) => setAnnees(data))
  }, [classeImposee])

  const chargerAvancement = useCallback(async () => {
    if (!contexte.classe_id) {
      setAvancement(null)
      return
    }
    const { data } = await api.get('/notes-classiques/avancement', {
      params: {
        classe_id: contexte.classe_id,
        trimestre: contexte.trimestre,
        ...(contexte.annee ? { annee: contexte.annee } : {}),
      },
    })
    setAvancement(data)
  }, [contexte.classe_id, contexte.trimestre, contexte.annee])

  useEffect(() => {
    chargerAvancement()
    setMatiereCourante(null)
  }, [chargerAvancement])

  const [busy, setBusy] = useState(false)

  async function telechargerBulletins(periode) {
    setBusy(true)
    try {
      const [{ data }, entete] = await Promise.all([
        api.get(`/bulletins-classiques/classe/${contexte.classe_id}/apercu`, {
          params: { periode, ...(contexte.annee ? { annee: contexte.annee } : {}) },
        }),
        chargerEntete(),
      ])
      if (!data.bulletins?.length) throw new Error('Aucun bulletin disponible pour cette période.')

      const { genererBulletinsClassiquesPdf } = await import('../lib/exports/bulletins')
      const blob = await genererBulletinsClassiquesPdf({ entete, donnees: data })
      telechargerBlob(blob, `bulletins-${nomFichierSafe(classeCourante?.code ?? contexte.classe_id)}-${nomFichierSafe(periode)}.pdf`)
    } catch (error) {
      notify(error.response?.data?.message ?? error.message ?? 'La génération des bulletins a échoué.', { icon: 'error' })
    } finally {
      setBusy(false)
    }
  }

  const classeCourante = classeImposee ?? classes.find((c) => String(c.id) === String(contexte.classe_id))
  const nbSequences = avancement?.nombre_sequences ?? 2
  const trimestres = [1, 2, 3]

  return (
    <div>
      {(contexte.classe_id || classeImposee) && (
        <button
          type="button"
          onClick={() => (onRetour ? onRetour() : setContexte((c) => ({ ...c, classe_id: '' })))}
          className="btn-ghost mb-2 inline-flex items-center gap-1 text-sm"
        >
          ← Toutes les classes
        </button>
      )}
      <h1 className="page-title mb-4">
        Saisie des notes{classeCourante ? ` — ${classeCourante.nom || classeCourante.code}` : ''}
      </h1>

      <div className="mb-4 flex flex-wrap items-end gap-3">
        <label className="text-sm">
          <span className="mb-1 block text-ink-700">Trimestre</span>
          <SelectField
            value={contexte.trimestre}
            onChange={(e) => setContexte((c) => ({ ...c, trimestre: Number(e.target.value) }))}
            className="field w-32 py-2"
          >
            {trimestres.map((t) => (
              <option key={t} value={t}>
                Trimestre {t}
              </option>
            ))}
          </SelectField>
        </label>

        <label className="text-sm">
          <span className="mb-1 block text-ink-700">Année</span>
          <SelectField
            value={contexte.annee}
            onChange={(e) => setContexte((c) => ({ ...c, annee: e.target.value }))}
            className="field w-40 py-2"
          >
            <option value="">En cours</option>
            {annees.map((a) => (
              <option key={a} value={a}>
                {a}
              </option>
            ))}
          </SelectField>
        </label>
      </div>

      {!classeImposee && !contexte.classe_id && (
        <>
          {classes.length === 0 && !chargementClasses ? (
            <div className="card p-6 text-sm text-ink-500">
              Aucune classe en système classique. Basculez une classe en « classique » dans la
              configuration ou l’édition de la classe pour y saisir des notes.
            </div>
          ) : (
            <ClassesTable
              classes={classes}
              recherche={recherche}
              onRecherche={setRecherche}
              onPick={(id) => setContexte((c) => ({ ...c, classe_id: id }))}
              loading={chargementClasses}
            />
          )}
        </>
      )}

      {contexte.classe_id && !avancement && <LoadingState />}

      {avancement && !matiereCourante && (
        <>
          <div className="card mb-4 flex flex-wrap gap-6 p-4 text-sm">
            <span>
              <span className="text-ink-500">Effectif</span> <strong>{avancement.effectif}</strong>
            </span>
            <span>
              <span className="text-ink-500">Matières complètes</span>{' '}
              <strong>
                {avancement.matieres_completes} / {avancement.matieres.length}
              </strong>
            </span>
            {!avancement.trimestre_ouvert && (
              <span className="text-amber-700">Trimestre fermé — la Direction peut encore corriger.</span>
            )}
            {avancement.prete && (
              <span className="text-brand-700">Saisie complète — la classe est prête pour les bulletins.</span>
            )}
          </div>

          <div className="mb-4 flex flex-wrap gap-2">
            <button
              type="button"
              disabled={busy}
              onClick={() => telechargerBulletins(String(contexte.trimestre))}
              className="btn-secondary"
            >
              Bulletins trimestre {contexte.trimestre} (PDF)
            </button>
            <button type="button" disabled={busy} onClick={() => telechargerBulletins('annuel')} className="btn-secondary">
              Bulletins annuels (PDF)
            </button>
          </div>

          {avancement.matieres.length === 0 ? (
            <div className="card p-6 text-sm text-ink-500">
              Aucune matière attribuée à cette classe. Renseignez ses matières (coefficients et
              enseignants) depuis la fiche de la classe.
            </div>
          ) : (
            <TableScroll className="card p-0">
              <table className="w-full min-w-[44rem] text-sm">
                <thead className="bg-ink-50 text-left text-xs uppercase tracking-wide text-ink-500">
                  <tr>
                    <th className="px-3 py-2">Code</th>
                    <th className="px-3 py-2">Matière</th>
                    <th className="px-3 py-2">Coef.</th>
                    <th className="px-3 py-2">Enseignant</th>
                    {Array.from({ length: nbSequences }, (_, i) => i + 1).map((s) => (
                      <th key={s} className="px-3 py-2 text-center">
                        Séq. {s}
                      </th>
                    ))}
                    <th className="px-3 py-2" />
                  </tr>
                </thead>
                <tbody>
                  {avancement.matieres.map((matiere) => (
                    <tr key={matiere.classe_discipline_id} className="border-t border-ink-100">
                      <td className="px-3 py-2 font-medium">{matiere.code}</td>
                      <td className="px-3 py-2">{matiere.nom}</td>
                      <td className="px-3 py-2">{matiere.coefficient}</td>
                      <td className="px-3 py-2">
                        {matiere.enseignant ?? <span className="text-amber-700">non attribué</span>}
                      </td>
                      {matiere.par_sequence.map((seq) => (
                        <td key={seq.sequence} className="px-3 py-2 text-center">
                          <span className={seq.complet ? 'text-brand-700' : 'text-amber-700'}>
                            {seq.saisies}/{seq.attendus}
                          </span>
                        </td>
                      ))}
                      <td className="px-3 py-2 text-right">
                        <button
                          type="button"
                          onClick={() => setMatiereCourante(matiere)}
                          className="btn-ghost"
                        >
                          Saisir les notes
                        </button>
                      </td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </TableScroll>
          )}
        </>
      )}

      {matiereCourante && (
        <GrilleMatiere
          contexte={contexte}
          matiere={matiereCourante}
          nbSequences={nbSequences}
          onRetour={() => setMatiereCourante(null)}
          onEnregistre={chargerAvancement}
        />
      )}
    </div>
  )
}

/**
 * Grille d'une matière pour TOUTES les séquences du trimestre, côte à côte :
 * une note /20 et une appréciation par séquence et par élève. Les séquences se
 * remplissent sur la même page — chacune est enregistrée par un envoi `bulk`
 * dédié (le backend reste séquence par séquence), seules les séquences
 * réellement modifiées partent.
 */
function GrilleMatiere({ contexte, matiere, nbSequences, onRetour, onEnregistre }) {
  const sequences = useMemo(() => Array.from({ length: nbSequences }, (_, i) => i + 1), [nbSequences])
  const [bareme, setBareme] = useState(null)
  const [lignes, setLignes] = useState(null)
  const [modifiees, setModifiees] = useState(() => new Set())
  const [busy, setBusy] = useState(false)

  const paramsBase = useMemo(
    () => ({
      classe_id: contexte.classe_id,
      trimestre: contexte.trimestre,
      ...(contexte.annee ? { annee: contexte.annee } : {}),
    }),
    [contexte.classe_id, contexte.trimestre, contexte.annee],
  )

  const charger = useCallback(async () => {
    setLignes(null)
    const grilles = await Promise.all(
      sequences.map((s) =>
        api
          .get('/notes-classiques', {
            params: { ...paramsBase, sequence: s, classe_discipline_id: matiere.classe_discipline_id },
          })
          .then(({ data }) => ({ sequence: s, data })),
      ),
    )

    setBareme(grilles[0]?.data.bareme ?? null)

    // Fusion par élève : l'ordre et la liste viennent de la première séquence,
    // chaque séquence vient y déposer sa note et son appréciation.
    const parEleve = new Map()
    for (const ligne of grilles[0]?.data.eleves ?? []) {
      parEleve.set(ligne.inscription_id, {
        inscription_id: ligne.inscription_id,
        nom_complet: ligne.nom_complet,
        seq: {},
      })
    }
    for (const { sequence, data } of grilles) {
      for (const ligne of data.eleves ?? []) {
        const row = parEleve.get(ligne.inscription_id)
        if (!row) continue
        row.seq[sequence] = {
          note: ligne.note ?? '',
          appreciation: ligne.appreciation ?? '',
          verrouillee: !!ligne.verrouillee,
        }
      }
    }

    setLignes([...parEleve.values()])
    setModifiees(new Set())
  }, [matiere.classe_discipline_id, paramsBase, sequences])

  useEffect(() => {
    charger()
  }, [charger])

  function definir(inscriptionId, sequence, champ, valeur) {
    setLignes((actuelles) =>
      actuelles.map((l) =>
        l.inscription_id === inscriptionId
          ? { ...l, seq: { ...l.seq, [sequence]: { ...l.seq[sequence], [champ]: valeur } } }
          : l,
      ),
    )
    setModifiees((actuelles) => new Set(actuelles).add(sequence))
  }

  async function enregistrer() {
    setBusy(true)
    try {
      let enregistrees = 0
      let effacees = 0
      // Une requête par séquence modifiée ; on n'envoie pas les lignes
      // verrouillées (un bulletin validé), que le backend refuserait.
      for (const s of sequences) {
        if (!modifiees.has(s)) continue
        const notes = lignes
          .filter((l) => !l.seq[s]?.verrouillee)
          .map((l) => {
            const cell = l.seq[s] ?? {}
            const note = cell.note
            return {
              inscription_id: l.inscription_id,
              note: note === '' || note === null || note === undefined ? null : Number(note),
              appreciation: cell.appreciation || null,
            }
          })
        const { data } = await api.put(
          '/notes-classiques/bulk',
          { classe_discipline_id: matiere.classe_discipline_id, notes },
          { params: { ...paramsBase, sequence: s } },
        )
        enregistrees += data.bilan.enregistrees
        effacees += data.bilan.effacees
      }
      notify(`${enregistrees} note(s) enregistrée(s), ${effacees} effacée(s).`, { icon: 'success' })
      await charger()
      onEnregistre?.()
    } catch (error) {
      notify(messageErreur(error, 'L’enregistrement a échoué.'), { icon: 'error' })
    } finally {
      setBusy(false)
    }
  }

  if (!lignes) return <LoadingState />

  const max = bareme?.note_maximale ?? 20
  const modifie = modifiees.size > 0

  return (
    <div>
      <div className="mb-4 flex flex-wrap items-center justify-between gap-3">
        <div>
          <h2 className="text-lg font-semibold text-ink-900">
            {matiere.code} · {matiere.nom}
          </h2>
          <p className="text-sm text-ink-500">
            Trimestre {contexte.trimestre} · {nbSequences} séquence{nbSequences > 1 ? 's' : ''} · note sur {max}
          </p>
        </div>
        <div className="flex gap-2">
          <button type="button" onClick={onRetour} className="btn-ghost">
            ← Matières
          </button>
          <button type="button" disabled={busy || !modifie} onClick={enregistrer} className="btn-primary">
            {busy ? 'Enregistrement…' : 'Enregistrer'}
          </button>
        </div>
      </div>
      {modifie && <p className="mb-3 text-sm text-amber-700">Modifications non enregistrées</p>}

      <TableScroll className="card p-0">
        <table className="w-full min-w-[40rem] text-sm">
          <thead className="bg-ink-50 text-left text-xs uppercase tracking-wide text-ink-500">
            <tr>
              <th rowSpan={2} className="px-3 py-2 align-bottom">
                Élève
              </th>
              {sequences.map((s) => (
                <th key={s} colSpan={2} className="border-l border-ink-100 px-3 py-2 text-center">
                  Séquence {s}
                </th>
              ))}
            </tr>
            <tr>
              {sequences.map((s) => (
                <Fragment key={s}>
                  <th className="w-24 border-l border-ink-100 px-3 py-1.5 text-center normal-case">Note /{max}</th>
                  <th className="min-w-[10rem] px-3 py-1.5 normal-case">Appréciation</th>
                </Fragment>
              ))}
            </tr>
          </thead>
          <tbody>
            {lignes.map((ligne) => (
              <tr key={ligne.inscription_id} className="border-t border-ink-100">
                <td className="px-3 py-2">{ligne.nom_complet}</td>
                {sequences.map((s) => {
                  const cell = ligne.seq[s] ?? {}
                  return (
                    <Fragment key={s}>
                      <td className="border-l border-ink-100 px-3 py-2">
                        <div className="flex items-center gap-1">
                          <input
                            type="number"
                            min={0}
                            max={max}
                            step={0.25}
                            disabled={cell.verrouillee}
                            value={cell.note ?? ''}
                            onChange={(e) =>
                              definir(ligne.inscription_id, s, 'note', e.target.value === '' ? null : e.target.value)
                            }
                            className="field w-20 py-1"
                          />
                          {cell.verrouillee && (
                            <span
                              title="Note verrouillée (bulletin validé)"
                              aria-hidden="true"
                              className="material-symbols-rounded text-[16px] text-ink-400"
                            >
                              lock
                            </span>
                          )}
                        </div>
                      </td>
                      <td className="px-3 py-2">
                        <input
                          type="text"
                          maxLength={255}
                          disabled={cell.verrouillee}
                          value={cell.appreciation ?? ''}
                          onChange={(e) => definir(ligne.inscription_id, s, 'appreciation', e.target.value)}
                          className="field w-full py-1"
                        />
                      </td>
                    </Fragment>
                  )
                })}
              </tr>
            ))}
          </tbody>
        </table>
      </TableScroll>
    </div>
  )
}