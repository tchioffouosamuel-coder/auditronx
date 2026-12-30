const BASE =
  'inline-flex items-center gap-1.5 rounded-xl px-3.5 py-2 text-sm font-semibold text-white shadow-sm transition disabled:opacity-50'

export const FORMATS = {
  excel: { label: 'Excel', ext: 'xlsx', icon: 'grid_on', couleur: 'bg-green-600 hover:bg-green-700' },
  pdf: { label: 'PDF', ext: 'pdf', icon: 'picture_as_pdf', couleur: 'bg-red-600 hover:bg-red-700' },
  word: { label: 'Word', ext: 'docx', icon: 'description', couleur: 'bg-blue-600 hover:bg-blue-700' },
}

/**
 * Boutons d'export d'un document ; `onExport(format)`. `formats` restreint la
 * liste à ceux qui existent ; `document` précise de quel document il s'agit
 * quand la page en propose plusieurs côte à côte.
 */
export default function BoutonsFormats({ onExport, disabled, formats = Object.keys(FORMATS), document }) {
  return (
    <div className="flex gap-2">
      {formats.map((cle) => {
        const f = FORMATS[cle]
        return (
          <button
            key={cle}
            type="button"
            onClick={() => onExport(cle)}
            disabled={disabled}
            aria-label={document && `${document} en ${f.label}`}
            className={`${BASE} ${f.couleur}`}
          >
            <span className="material-symbols-rounded text-[18px]" aria-hidden="true">{f.icon}</span>
            {f.label}
          </button>
        )
      })}
    </div>
  )
}
