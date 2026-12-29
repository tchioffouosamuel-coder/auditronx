export default function TuileChiffre({ label, valeur, bordure }) {
  return (
    <div className={`card flex items-center justify-between gap-3 border-l-4 px-4 py-3 ${bordure}`}>
      <span className="text-xs font-semibold tracking-wide text-ink-500 uppercase">{label}</span>
      <span className="text-2xl font-bold tabular-nums text-ink-900">{valeur}</span>
    </div>
  )
}
