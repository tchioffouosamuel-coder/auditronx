import { useEffect, useState } from 'react'
import Select from 'react-select'
import fetchAllPages from '../lib/fetchAllPages'

/** Styles alignés sur l'utilitaire `.field` (cf. ResourceTable / index.css). */
const STYLES = {
  control: (base, state) => ({
    ...base,
    minHeight: '2.625rem',
    borderRadius: '0.75rem',
    borderColor: state.isFocused ? 'var(--color-brand-500)' : 'var(--color-brand-200)',
    boxShadow: 'none',
    '&:hover': { borderColor: 'var(--color-brand-300)' },
  }),
  menu: (base) => ({ ...base, zIndex: 50, borderRadius: '0.75rem', overflow: 'hidden', border: '1px solid var(--color-brand-200)' }),
  menuPortal: (base) => ({ ...base, zIndex: 9999 }),
  multiValue: (base) => ({ ...base, backgroundColor: 'var(--color-brand-50)', borderRadius: '0.5rem' }),
  placeholder: (base) => ({ ...base, color: 'var(--color-ink-300)' }),
}

/**
 * Sélection multiple d'ids depuis une ressource paginée (ex. /specialites,
 * /classes). `value` est un tableau d'ids ; `setValue` reçoit le nouveau
 * tableau d'ids. Pensé pour le `renderInput` de ResourceTable.
 */
export default function MultiSelectField({
  value,
  setValue,
  optionsUrl,
  optionLabel = (o) => `${o.code ?? ''} · ${o.nom ?? o.label ?? ''}`,
  placeholder = 'Choisir…',
}) {
  const [options, setOptions] = useState([])

  useEffect(() => {
    let actif = true
    fetchAllPages(optionsUrl).then((liste) => {
      if (actif) setOptions(liste.map((o) => ({ value: o.id, label: optionLabel(o) })))
    })
    return () => {
      actif = false
    }
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [optionsUrl])

  const ids = Array.isArray(value) ? value.map((v) => String(v)) : []
  const selection = options.filter((o) => ids.includes(String(o.value)))

  return (
    <Select
      isMulti
      styles={STYLES}
      menuPortalTarget={typeof document !== 'undefined' ? document.body : undefined}
      menuPosition="fixed"
      placeholder={placeholder}
      noOptionsMessage={() => 'Aucun résultat'}
      options={options}
      value={selection}
      onChange={(choisis) => setValue((choisis ?? []).map((o) => o.value))}
    />
  )
}
