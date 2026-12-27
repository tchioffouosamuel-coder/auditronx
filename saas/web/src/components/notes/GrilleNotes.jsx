import TableScroll from '../TableScroll'
import { useCallback, useEffect, useState } from 'react'
import api from '../../lib/api'
import { erreurNote, erreursLigne, messageErreur, noteTrimestre, telechargerReleve } from '../../lib/notes'
import { notify } from '../../lib/swal'
import LoadingState from '../LoadingState'

/** Bornes inférieures parcourues de la plus haute à la plus basse — même règle que BaremeApc. */
function mention(note, bornes) {
  if (note === null) return null
  const trouvee = Object.entries(bornes ?? {}).find(([, borne]) => note >= borne)
  return trouvee ? trouvee[0] : null
}

/**
 * Grille de saisie d'un module pour un trimestre : un élève par ligne, les
 * deux évaluations du trimestre (moyenne des UEA, épreuve intégratrice) et la
 * note sur 100 calculée pendant la frappe.
 *
 * Partagée par l'écran de l'administration (/notes) et celui de l'enseignant
 * (/enseignant/notes) : l'API applique le périmètre, l'écran est le même.
 *
 * Le calcul en direct est un confort de saisie ; le chiffre qui fait foi est
 * celui que l'API renvoie après enregistrement.
 */
export default function GrilleNotes({ contexte, module, onRetour, onEnregistre }) {
  const [grille, setGrille] = useState(null)
  const [lignes, setLignes] = useState([])
  const [modifie, setModifie] = useState(false)
  const [busy, setBusy] = useState(false)
  const [erreur, setErreur] = useState('')

  const params = useCallback(
    () => ({
      classe_id: contexte.classe_id,
      trimestre: contexte.trimestre,
      ...(contexte.annee ? { annee: contexte.annee } : {}),
      classe_module_id: module.classe_module_id,
    }),
    [contexte, module.classe_module_id],
  )

  useEffect(() => {
    let actif = true
    setGrille(null)
    setErreur('')
    api
      .get('/notes', { params: params() })
      .then(({ data }) => {
        if (!actif) return
        setGrille(data)
        setLignes(data.eleves)
        setModifie(false)
      })
      .catch((error) => actif && setErreur(messageErreur(error, 'Impossible d’ouvrir ce module.')))
    return () => {
      actif = false
    }
  }, [params])

  function definir(inscriptionId, champ, valeur) {
    setLignes((actuelles) =>
      actuelles.map((l) => (l.inscription_id === inscriptionId ? { ...l, [champ]: valeur } : l)),
    )
    setModifie(true)
  }

  /** Ce qu'envoie chaque ligne : ses deux évaluations du trimestre. */
  function corps(ligne) {
    return {
      inscription_id: ligne.inscription_id,
      moyenne_uea: ligne.moyenne_uea,
      note_integratrice: ligne.note_integratrice,
    }
  }

  async function enregistrer() {
    if (nbIncoherences > 0) {
      notify(`${nbIncoherences} note(s) hors barème : corrigez les champs en rouge avant d’enregistrer.`, {
        icon: 'warning',
      })
      return
    }
    setBusy(true)
    try {
      const { data } = await api.put('/notes/bulk', {
        ...params(),
        notes: lignes.filter((l) => !l.verrouillee).map(corps),
      })
      setGrille(data)
      setLignes(data.eleves)
      setModifie(false)
      onEnregistre?.()
      notify(`${data.bilan.enregistrees} note(s) enregistrée(s).`, { icon: 'success' })
    } catch (error) {
      notify(messageErreur(error, 'L’enregistrement a échoué.'), { icon: 'error' })
    } finally {
      setBusy(false)
    }
  }

  async function releve(vierge) {
    setBusy(true)
    try {
      await telechargerReleve(contexte, { classeModuleId: module.classe_module_id, code: module.code, vierge })
    } finally {
      setBusy(false)
    }
  }

  const nbIncoherences = grille
    ? lignes.filter((l) => !l.verrouillee).reduce((n, l) => n + erreursLigne(l, grille.bareme).length, 0)
    : 0

  if (erreur) {
    return (
      <div className="card p-6 text-sm text-red-700">
        {erreur}
        <button type="button" onClick={onRetour} className="btn-ghost ml-3">
          Retour aux modules
        </button>
      </div>
    )
  }

  if (!grille) return <LoadingState />

  const { bareme } = grille

  function champNote(ligne, champ, max) {
    const probleme = erreurNote(ligne[champ], max)
    const idErreur = `err-${ligne.inscription_id}-${champ}`
    return (
      <div className="inline-flex flex-col items-center">
        <input
          type="number"
          inputMode="decimal"
          min={0}
          max={max}
          step="0.25"
          disabled={ligne.verrouillee}
          value={ligne[champ] ?? ''}
          aria-label={`${champ} — ${ligne.nom_complet}`}
          aria-invalid={probleme ? true : undefined}
          aria-describedby={probleme ? idErreur : undefined}
          title={probleme ? `Note hors barème : 0 à ${max}` : undefined}
          onChange={(e) => definir(ligne.inscription_id, champ, e.target.value === '' ? null : Number(e.target.value))}
          className={`field w-16 px-2 py-1 text-center ${
            probleme ? 'border-red-500! bg-red-50 text-red-700 focus:ring-red-300!' : ''
          }`}
        />
        {probleme && (
          <span id={idErreur} role="alert" className="mt-0.5 text-[11px] leading-none text-red-600">
            {probleme}
          </span>
        )}
      </div>
    )
  }

  return (
    <>
      <div className="mb-4 flex flex-wrap items-center justify-between gap-3">
        <div>
          <h2 className="text-base font-medium text-ink-900">
            {module.code} · {module.intitule}
          </h2>
          <p className="text-sm text-ink-500">
            Trimestre {grille.trimestre} · {grille.annee_scolaire} · deux évaluations : UEA / {bareme.uea} +
            intégratrice / {bareme.integratrice} · seuil {bareme.seuil_reussite} / 100
          </p>
        </div>
        <div className="flex flex-wrap gap-2">
          <button type="button" onClick={onRetour} className="btn-ghost">
            Retour aux modules
          </button>
          <button type="button" disabled={busy} onClick={() => releve(true)} className="btn-secondary">
            Relevé annuel vierge (PDF)
          </button>
          <button type="button" disabled={busy} onClick={() => releve(false)} className="btn-secondary">
            Relevé annuel rempli (PDF)
          </button>
          <button type="button" disabled={busy || !modifie || nbIncoherences > 0} onClick={enregistrer} className="btn-primary">
            {busy ? 'Patientez…' : 'Enregistrer'}
          </button>
        </div>
      </div>

      {nbIncoherences > 0 ? (
        <p role="alert" className="mb-2 text-sm text-red-700">
          {nbIncoherences} note(s) hors barème (UEA 0 à {bareme.uea}, intégratrice 0 à {bareme.integratrice}) —
          enregistrement bloqué tant qu’elles ne sont pas corrigées.
        </p>
      ) : (
        modifie && <p className="mb-2 text-sm text-amber-700">Modifications non enregistrées</p>
      )}

      <TableScroll className="card p-0">
        <table className="w-full min-w-[44rem] text-sm">
          <thead className="bg-ink-50 text-xs uppercase tracking-wide text-ink-500">
            <tr>
              <th rowSpan={2} className="px-3 py-2 text-left">
                Matricule national
              </th>
              <th rowSpan={2} className="px-3 py-2 text-left">
                Nom
              </th>
              <th colSpan={2} className="border-l border-ink-100 px-2 py-1 text-center">
                Évaluations du trimestre
              </th>
              <th rowSpan={2} className="border-l border-ink-100 bg-gold-100 px-2 py-2 text-center">
                Note / 100
              </th>
              <th rowSpan={2} className="px-3 py-2 text-left">
                Mention
              </th>
            </tr>
            <tr>
              <th className="border-l border-ink-100 px-2 py-1 text-center font-medium normal-case">
                UEA / {bareme.uea}
              </th>
              <th className="px-2 py-1 text-center font-medium normal-case">Intég. / {bareme.integratrice}</th>
            </tr>
          </thead>
          <tbody>
            {lignes.map((ligne) => {
              const note = noteTrimestre(ligne, bareme)
              const sousSeuil = note !== null && note < bareme.seuil_reussite

              return (
                <tr key={ligne.inscription_id} className="border-t border-ink-100">
                  <td className="px-3 py-2 whitespace-nowrap">{ligne.matricule_national || '—'}</td>
                  <td className="px-3 py-2">{ligne.nom_complet}</td>
                  <td className="border-l border-ink-100 px-1 py-2 text-center">
                    {champNote(ligne, 'moyenne_uea', bareme.uea)}
                  </td>
                  <td className="px-1 py-2 text-center">
                    {champNote(ligne, 'note_integratrice', bareme.integratrice)}
                  </td>
                  <td
                    className={`border-l border-ink-100 bg-gold-100/60 px-2 py-2 text-center font-semibold ${sousSeuil ? 'text-red-700' : ''}`}
                  >
                    {note ?? '—'}
                  </td>
                  <td className="px-3 py-2">
                    {ligne.verrouillee && (
                      <span className="mr-2 rounded bg-ink-100 px-1.5 py-0.5 text-xs text-ink-600">verrouillée</span>
                    )}
                    {note === null ? '—' : sousSeuil ? bareme.appreciation_non_acquise : (mention(note, bareme.mentions) ?? '')}
                  </td>
                </tr>
              )
            })}
          </tbody>
        </table>
      </TableScroll>
    </>
  )
}
