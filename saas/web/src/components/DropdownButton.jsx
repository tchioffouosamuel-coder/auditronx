import { useEffect, useRef, useState } from 'react'

/**
 * Bouton déroulant générique : un bouton (icône + libellé + chevron) qui ouvre
 * un menu d'actions. Se referme au clic extérieur, à Échap et après le choix
 * d'une action.
 *
 * `buttonClassName` porte la couleur du bouton (vert Excel, rouge PDF, bleu
 * Word…). `items` : `{ key, label, icon, description, onClick, disabled }`.
 */
export default function DropdownButton({ icon, label, items, buttonClassName = 'btn-secondary', disabled }) {
  const [ouvert, setOuvert] = useState(false)
  const conteneur = useRef(null)

  useEffect(() => {
    if (!ouvert) return
    function surClic(e) {
      if (conteneur.current && !conteneur.current.contains(e.target)) setOuvert(false)
    }
    function surTouche(e) {
      if (e.key === 'Escape') setOuvert(false)
    }
    document.addEventListener('mousedown', surClic)
    document.addEventListener('keydown', surTouche)
    return () => {
      document.removeEventListener('mousedown', surClic)
      document.removeEventListener('keydown', surTouche)
    }
  }, [ouvert])

  return (
    <div ref={conteneur} className="relative">
      <button
        type="button"
        disabled={disabled}
        onClick={() => setOuvert((o) => !o)}
        aria-haspopup="menu"
        aria-expanded={ouvert}
        className={`inline-flex items-center gap-1.5 ${buttonClassName} disabled:cursor-not-allowed disabled:opacity-50`}
      >
        {icon && <span aria-hidden="true" className="material-symbols-rounded text-[18px]">{icon}</span>}
        <span>{label}</span>
        <span aria-hidden="true" className="material-symbols-rounded text-[18px] opacity-80">
          {ouvert ? 'expand_less' : 'expand_more'}
        </span>
      </button>

      {ouvert && (
        <div
          role="menu"
          className="animate-fade-in absolute left-0 z-30 mt-1 w-64 overflow-hidden rounded-xl border border-ink-100 bg-white py-1 shadow-float"
        >
          {items.map((item) => (
            <button
              key={item.key}
              type="button"
              role="menuitem"
              disabled={item.disabled}
              onClick={() => {
                setOuvert(false)
                item.onClick?.()
              }}
              className="flex w-full items-start gap-2.5 px-3 py-2 text-left text-sm text-ink-700 transition hover:bg-brand-50 disabled:cursor-not-allowed disabled:opacity-40"
            >
              {item.icon && (
                <span aria-hidden="true" className="material-symbols-rounded mt-0.5 text-[18px] text-ink-400">
                  {item.icon}
                </span>
              )}
              <span className="min-w-0">
                <span className="block font-medium text-ink-900">{item.label}</span>
                {item.description && <span className="block text-xs text-ink-500">{item.description}</span>}
              </span>
            </button>
          ))}
        </div>
      )}
    </div>
  )
}
