import { Children, isValidElement } from 'react'
import Select from 'react-select'
import { SELECT_STYLES } from './SearchSelect'

/**
 * Liste déroulante recherchable (« select2 ») compatible avec l'API d'un
 * `<select>` natif : on garde les `<option>` en enfants, la valeur contrôlée et
 * un `onChange` qui reçoit toujours `{ target: { value } }`. Remplacer un
 * `<select>` par `<SelectField>` ne demande donc aucun autre changement.
 *
 * Le `className` ne sert qu'à la mise en page (largeur, marges) : l'apparence du
 * champ vient de react-select (SELECT_STYLES). On n'en garde que les classes de
 * disposition pour ne pas superposer deux bordures.
 */
const DISPOSITION = /^(w-|max-w-|min-w-|flex|grow|basis-|mb-|mt-|ml-|mr-|mx-|my-|self-|order-)/

function texte(noeud) {
  if (noeud === null || noeud === undefined || noeud === false) return ''
  if (typeof noeud === 'string' || typeof noeud === 'number') return String(noeud)
  if (Array.isArray(noeud)) return noeud.map(texte).join('')
  if (isValidElement(noeud)) return texte(noeud.props?.children)
  return ''
}

export default function SelectField({
  value,
  onChange,
  children,
  className = '',
  disabled = false,
  id,
  name,
  required,
  placeholder = 'Choisir…',
  'aria-label': ariaLabel,
}) {
  const options = []
  Children.forEach(children, (enfant) => {
    if (!isValidElement(enfant) || enfant.type !== 'option') return
    options.push({
      value: String(enfant.props.value ?? ''),
      label: texte(enfant.props.children),
      isDisabled: Boolean(enfant.props.disabled),
    })
  })

  const selected = options.find((o) => o.value === String(value ?? '')) ?? null
  const disposition = className
    .split(/\s+/)
    .filter((t) => DISPOSITION.test(t))
    .join(' ')

  return (
    <div className={disposition}>
      <Select
        inputId={id}
        name={name}
        aria-label={ariaLabel}
        styles={SELECT_STYLES}
        menuPortalTarget={typeof document !== 'undefined' ? document.body : undefined}
        menuPosition="fixed"
        menuPlacement="auto"
        isDisabled={disabled}
        isClearable={false}
        isSearchable
        placeholder={placeholder}
        noOptionsMessage={() => 'Aucun résultat'}
        options={options}
        value={selected}
        onChange={(opt) => onChange?.({ target: { value: opt ? opt.value : '', name } })}
      />
    </div>
  )
}
