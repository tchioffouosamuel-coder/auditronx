import { SERIES } from '../lib/pyramide'

const COLONNES = 'grid grid-cols-[1fr_3rem_1fr] items-center'

function Legende({ serie }) {
  return (
    <span className="inline-flex items-center gap-1.5">
      <span className="h-2.5 w-2.5 rounded-sm" style={{ background: SERIES[serie].couleur }} aria-hidden="true" />
      {SERIES[serie].label}
    </span>
  )
}

/** Barre et sa valeur au bout ; 85 % de la largeur, pour que la valeur tienne toujours. */
function Barre({ serie, valeur, max }) {
  const versGauche = serie === 'garcons'
  return (
    <div role="cell" className={`flex items-center gap-1.5 ${versGauche ? 'flex-row-reverse' : ''}`}>
      <span
        className={`h-4 ${versGauche ? 'rounded-l' : 'rounded-r'}`}
        style={{ width: `${(valeur / max) * 85}%`, minWidth: valeur ? 2 : 0, background: SERIES[serie].couleur }}
        aria-hidden="true"
      />
      <span className={`text-sm tabular-nums ${valeur ? 'font-semibold text-ink-800' : 'text-ink-400'}`}>{valeur}</span>
    </div>
  )
}

export default function PyramideAges({ pyramide }) {
  const part = (n) => `${((n / pyramide.total) * 100).toFixed(1).replace('.', ',')} %`

  return (
    <div role="table" aria-label="Pyramide des âges des élèves" className="mx-auto max-w-4xl">
      <div role="row" className={`${COLONNES} mb-2 text-sm font-semibold text-ink-700`}>
        <span role="columnheader" className="text-right"><Legende serie="garcons" /></span>
        <span role="columnheader" className="text-center text-ink-500">Âge</span>
        <span role="columnheader"><Legende serie="filles" /></span>
      </div>
      {pyramide.rangees.map((r) => (
        <div
          key={r.age}
          role="row"
          tabIndex={0}
          className={`group relative ${COLONNES} rounded py-1.5 outline-none hover:bg-ink-50 focus-visible:bg-ink-50`}
        >
          <Barre serie="garcons" valeur={r.garcons} max={pyramide.max} />
          <span role="rowheader" className="text-center text-sm font-bold tabular-nums text-ink-900">{r.age}</span>
          <Barre serie="filles" valeur={r.filles} max={pyramide.max} />
          <div className="pointer-events-none absolute bottom-full left-1/2 z-10 hidden -translate-x-1/2 rounded-lg border border-ink-100 bg-white px-3 py-2 text-xs whitespace-nowrap text-ink-600 shadow-lg group-hover:block group-focus-visible:block">
            <p className="mb-1 font-semibold text-ink-900">
              {r.age} ans : {r.garcons + r.filles} élève{r.garcons + r.filles > 1 ? 's' : ''} ({part(r.garcons + r.filles)})
            </p>
            <p><strong className="text-ink-900">{r.garcons}</strong> garçons · {part(r.garcons)}</p>
            <p><strong className="text-ink-900">{r.filles}</strong> filles · {part(r.filles)}</p>
          </div>
        </div>
      ))}
    </div>
  )
}
