import { useMemo, useState } from 'react'
import SelectField from './SelectField'
import { comparerNiveaux } from '../lib/niveaux'

/** Filtres en cascade : chacun ne propose que ce que les précédents laissent. */
const FILTRES = [
  { cle: 'systeme', label: 'Système éducatif', tous: 'Tous les systèmes', largeur: 'w-80' },
  { cle: 'niveau', label: 'Niveau', tous: 'Tous les niveaux', largeur: 'w-52' },
  { cle: 'specialite', label: 'Spécialité', tous: 'Toutes les spécialités', largeur: 'w-72' },
  { cle: 'classe', label: 'Classe', tous: 'Toutes les classes', largeur: 'w-56' },
]
const VIDES = { systeme: '', niveau: '', specialite: '', classe: '' }

const valeurDe = (classe, cle) => (cle === 'classe' ? String(classe.id) : (classe[cle] ?? ''))

/**
 * État des filtres sur les classes renvoyées par l'API (`classesPourFiltres`).
 * Renvoie les identifiants retenus, le libellé du périmètre, et `props` à
 * passer à `<FiltresClasses>`.
 */
export function useFiltresClasses(classes) {
  const [filtres, setFiltres] = useState(VIDES)

  const { ids, options } = useMemo(() => {
    let restantes = classes ?? []
    const parNiveau = comparerNiveaux(new Map(restantes.map((c) => [c.niveau, c.cycle])))
    const options = {}
    for (const { cle } of FILTRES) {
      options[cle] =
        cle === 'classe'
          ? restantes.map((c) => ({ valeur: String(c.id), libelle: c.nom }))
          : [...new Set(restantes.map((c) => c[cle]).filter(Boolean))]
              .sort(cle === 'niveau' ? parNiveau : (a, b) => a.localeCompare(b, 'fr'))
              .map((v) => ({ valeur: v, libelle: v }))
      if (filtres[cle]) restantes = restantes.filter((c) => valeurDe(c, cle) === filtres[cle])
    }
    return { ids: new Set(restantes.map((c) => c.id)), options }
  }, [classes, filtres])

  const perimetre =
    FILTRES.map(({ cle }) => options[cle].find((o) => o.valeur === filtres[cle])?.libelle)
      .filter(Boolean)
      .join(' · ') || 'Tout l’établissement'

  /** Changer un filtre efface ceux qui en dépendent. */
  function filtrer(cle, valeur) {
    const rang = FILTRES.findIndex((f) => f.cle === cle)
    setFiltres((f) => ({
      ...f,
      ...Object.fromEntries(FILTRES.slice(rang + 1).map((suivant) => [suivant.cle, ''])),
      [cle]: valeur,
    }))
  }

  return { ids, perimetre, reinitialiser: () => setFiltres(VIDES), props: { filtres, options, onFiltrer: filtrer } }
}

/** Barre de filtres ; `children` se place avant (année scolaire, par exemple). */
export default function FiltresClasses({ filtres, options, onFiltrer, children }) {
  return (
    <div className="mb-4 flex flex-wrap items-end gap-3">
      {children}
      {FILTRES.map(({ cle, label, tous, largeur }) => (
        <label key={cle} className="text-sm">
          <span className="mb-1 block text-ink-700">{label}</span>
          <SelectField value={filtres[cle]} onChange={(e) => onFiltrer(cle, e.target.value)} className={`${largeur} max-w-full`}>
            <option value="">{tous}</option>
            {options[cle].map((o) => (
              <option key={o.valeur} value={o.valeur}>{o.libelle}</option>
            ))}
          </SelectField>
        </label>
      ))}
    </div>
  )
}
