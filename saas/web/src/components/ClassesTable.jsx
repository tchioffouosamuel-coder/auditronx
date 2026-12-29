import TableScroll from './TableScroll'

/**
 * Vue d'entrée « choisir une classe » partagée (Saisie des notes, Absences des
 * élèves, Conseil de classe, …) : une barre de recherche au-dessus d'un tableau
 * des classes, une ligne cliquable par classe. Même présentation que les tuiles
 * de la page Élèves.
 *
 * Avec `effectifs`, trois colonnes de plus — filles / garçons / total — pour
 * les écrans dont la liste des classes porte déjà cet effectif (ex. Conseil).
 *
 * `loading` évite le faux « Aucune classe » tant que la première requête n'est
 * pas revenue.
 */
export default function ClassesTable({
  classes,
  recherche,
  onRecherche,
  onPick,
  effectifs = false,
  loading = false,
  renderActions = null,
  actionsLabel = '',
}) {
  const terme = recherche.trim().toLowerCase()
  const visibles = terme
    ? classes.filter((c) => `${c.code} ${c.nom ?? ''} ${c.niveau ?? ''}`.toLowerCase().includes(terme))
    : classes

  const totaux = effectifs
    ? visibles.reduce(
        (acc, c) => ({ filles: acc.filles + c.filles, garcons: acc.garcons + c.garcons, total: acc.total + c.total }),
        { filles: 0, garcons: 0, total: 0 },
      )
    : null

  return (
    <div>
      <div className="relative mb-4 w-full max-w-sm">
        <span
          aria-hidden="true"
          className="material-symbols-rounded absolute top-1/2 left-3 -translate-y-1/2 text-[18px] text-ink-300"
        >
          search
        </span>
        <input
          type="search"
          value={recherche}
          onChange={(e) => onRecherche(e.target.value)}
          placeholder="Rechercher une classe…"
          aria-label="Rechercher une classe"
          className="field w-full py-2 pl-9"
        />
      </div>

      {totaux && visibles.length > 0 && (
        <p className="mb-3 text-sm text-ink-500">
          {visibles.length} classe(s) · <strong className="text-ink-900">{totaux.total}</strong> inscrit(s){' '}
          ({totaux.filles} F / {totaux.garcons} G)
        </p>
      )}

      {loading && classes.length === 0 ? (
        <p className="py-8 text-center text-sm text-ink-400">Chargement des classes…</p>
      ) : classes.length === 0 ? (
        <div className="card p-6 text-sm text-ink-500">Aucune classe.</div>
      ) : visibles.length === 0 ? (
        <p className="py-8 text-center text-sm text-ink-500">Aucune classe pour cette recherche.</p>
      ) : (
        <TableScroll className="card">
          <table className="w-full text-sm">
            <thead className="bg-brand-50/80 text-xs font-bold tracking-wide text-ink-500 uppercase">
              <tr>
                {renderActions && <th className="px-4 py-2.5 text-left">{actionsLabel}</th>}
                <th className="px-4 py-2.5 text-left">Classe</th>
                <th className="px-4 py-2.5 text-left">Nom</th>
                {effectifs && (
                  <>
                    <th className="px-4 py-2.5 text-right">Filles</th>
                    <th className="px-4 py-2.5 text-right">Garçons</th>
                    <th className="px-4 py-2.5 text-right">Total</th>
                  </>
                )}
              </tr>
            </thead>
            <tbody className="divide-y divide-ink-100">
              {visibles.map((c) => (
                <tr
                  key={c.id}
                  onClick={() => onPick(String(c.id))}
                  className="cursor-pointer transition-colors hover:bg-brand-50/60"
                >
                  {renderActions && (
                    <td className="px-4 py-2.5 whitespace-nowrap" onClick={(e) => e.stopPropagation()}>
                      {renderActions(c)}
                    </td>
                  )}
                  <td className="px-4 py-2.5 font-semibold whitespace-nowrap text-ink-900">{c.code}</td>
                  <td className="px-4 py-2.5 text-ink-600">
                    {[c.nom, c.niveau].filter(Boolean).join(' · ') || 'Niveau à renseigner'}
                  </td>
                  {effectifs && (
                    <>
                      <td className="px-4 py-2.5 text-right font-semibold text-pink-700 tabular-nums">{c.filles}</td>
                      <td className="px-4 py-2.5 text-right font-semibold text-blue-700 tabular-nums">{c.garcons}</td>
                      <td className="px-4 py-2.5 text-right font-bold text-brand-800 tabular-nums">{c.total}</td>
                    </>
                  )}
                </tr>
              ))}
            </tbody>
          </table>
        </TableScroll>
      )}
    </div>
  )
}
