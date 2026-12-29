import { useEffect, useState } from 'react'
import SelectField from './SelectField'
import api from '../lib/api'

/** Choix de l'année scolaire ; vide = année en cours. */
export default function ChoixAnnee({ value, onChange }) {
  const [annees, setAnnees] = useState([])

  useEffect(() => {
    api.get('/eleves/annees').then(({ data }) => setAnnees(data)).catch(() => {})
  }, [])

  return (
    <label className="text-sm">
      <span className="mb-1 block text-ink-700">Année scolaire</span>
      <SelectField value={value} onChange={(e) => onChange(e.target.value)} className="w-40 max-w-full">
        <option value="">En cours</option>
        {annees.map((a) => (
          <option key={a} value={a}>{a}</option>
        ))}
      </SelectField>
    </label>
  )
}
