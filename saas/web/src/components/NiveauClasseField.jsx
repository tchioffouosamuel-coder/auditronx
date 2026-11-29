import { useEffect, useState } from 'react'
import api from '../lib/api'

/**
 * Niveau d'une classe, proposé parmi ceux du référentiel de sa spécialité.
 *
 * Spécialité et niveau désignent ensemble les modules enseignés dans la
 * classe : un niveau écrit autrement que dans le référentiel (« 2nde » contre
 * « Seconde ») laisserait la classe sans modules, sans que rien ne le
 * signale. La saisie reste libre — un niveau dont le référentiel n'est pas
 * encore importé doit pouvoir s'écrire — mais les niveaux connus sont
 * proposés, et l'écart est dit.
 */
export default function NiveauClasseField({ value, setValue, values, erreur }) {
  const specialiteId = values.specialite_id
  const [niveaux, setNiveaux] = useState([])

  useEffect(() => {
    if (!specialiteId) {
      setNiveaux([])
      return
    }
    let actif = true
    api
      .get(`/specialites/${specialiteId}`)
      .then(({ data }) => actif && setNiveaux(data.niveaux ?? []))
      .catch(() => actif && setNiveaux([]))
    return () => {
      actif = false
    }
  }, [specialiteId])

  const normalise = (texte) => String(texte ?? '').trim().replace(/\s+/g, ' ').toLowerCase()
  const connu = niveaux.some((n) => normalise(n) === normalise(value))

  return (
    <>
      <input
        type="text"
        list="niveaux-referentiel"
        value={value}
        onChange={(e) => setValue(e.target.value)}
        aria-invalid={erreur || undefined}
        className={`field w-full ${erreur ? 'border-red-300' : ''}`}
        placeholder={niveaux.length ? niveaux.join(', ') : 'Seconde, Première…'}
      />
      <datalist id="niveaux-referentiel">
        {niveaux.map((n) => (
          <option key={n} value={n} />
        ))}
      </datalist>
      {specialiteId && niveaux.length > 0 && value && !connu && (
        <span className="mt-1 block text-xs text-amber-700">
          Niveau absent du référentiel de cette spécialité ({niveaux.join(', ')}) : la classe n’aura pas de modules.
        </span>
      )}
      {specialiteId && niveaux.length > 0 && (!value || connu) && (
        <span className="mt-1 block text-xs text-ink-500">
          Avec la spécialité, le niveau désigne les modules de la classe ; ils sont ajoutés à sa maquette.
        </span>
      )}
    </>
  )
}
