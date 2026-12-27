import TableScroll from './TableScroll'
import SelectField from './SelectField'
import { useMemo, useState } from "react";
import LoadingState from "./LoadingState";

/**
 * Table générique avec recherche, tri par colonne et pagination côté client —
 * remplace les `<table>` écrits à la main dans les pages de gestion et de
 * rapports. Volontairement client-side (le jeu de données affiché tient déjà
 * en mémoire côté appelant) : pas de round-trip serveur supplémentaire.
 *
 * `columns`: [{ key, label, render?(row), searchValue?(row), sortValue?(row),
 *               sortable? = true, align? = 'left'|'right' }]
 */
export default function DataTable({
  columns,
  rows,
  idKey = "id",
  getRowKey,
  loading = false,
  emptyMessage = "Aucune donnée.",
  searchPlaceholder = "Rechercher…",
  pageSize = 10,
  renderActions,
  actionsLabel = "",
  /*
    Sélection multiple, optionnelle. Fournie, une colonne de cases à cocher
    apparaît ; la case d'en-tête porte sur TOUTES les lignes filtrées (pas la
    seule page affichée), pour que « rechercher CMA puis tout cocher » agisse
    sur les 149 résultats et non sur les 10 visibles.
    { selectedIds: Set, onToggleRow: (id) => void, onToggleFiltered: (ids, coché) => void }
  */
  selection,
  // Clic sur une ligne (hors cases et actions) : ouvre la ligne. Les cellules
  // restent lisibles au clavier via les actions ; c'est un raccourci souris.
  onRowClick,
  /*
    Affichage en tuiles (cartes) à TOUTES les largeurs plutôt qu'en tableau.
    Une table à beaucoup de colonnes déborde en scroll horizontal sur desktop
    (illisible) ; la tuile empile « libellé : valeur » et tient toujours en
    largeur. `cards` force ce mode ; par défaut on y bascule automatiquement
    dès qu'il y a beaucoup de colonnes.
  */
  cards,
}) {
  const [query, setQuery] = useState("");
  const [sort, setSort] = useState({ key: null, dir: "asc" });
  const [page, setPage] = useState(1);
  const [taillePage, setTaillePage] = useState(pageSize);

  function cellText(column, row) {
    if (column.searchValue) return String(column.searchValue(row) ?? "");
    if (column.render) {
      const rendered = column.render(row);
      return typeof rendered === "string" || typeof rendered === "number"
        ? String(rendered)
        : "";
    }
    return String(row[column.key] ?? "");
  }

  function sortKeyOf(column, row) {
    if (column.sortValue) return column.sortValue(row);
    return cellText(column, row);
  }

  const filtered = useMemo(() => {
    if (!query.trim()) return rows;
    const q = query.trim().toLowerCase();
    return rows.filter((row) =>
      columns.some((c) => cellText(c, row).toLowerCase().includes(q)),
    );
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [rows, query, columns]);

  const sorted = useMemo(() => {
    if (!sort.key) return filtered;
    const column = columns.find((c) => c.key === sort.key);
    if (!column) return filtered;

    const withKeys = filtered.map((row) => ({
      row,
      k: sortKeyOf(column, row),
    }));
    withKeys.sort((a, b) => {
      const na = Number(a.k);
      const nb = Number(b.k);
      const bothNumeric =
        a.k !== "" && b.k !== "" && !Number.isNaN(na) && !Number.isNaN(nb);
      const cmp = bothNumeric
        ? na - nb
        : String(a.k).localeCompare(String(b.k), "fr");
      return sort.dir === "asc" ? cmp : -cmp;
    });
    return withKeys.map((w) => w.row);
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [filtered, sort, columns]);

  const totalPages = Math.max(1, Math.ceil(sorted.length / taillePage));
  const currentPage = Math.min(page, totalPages);
  const premierIndex = (currentPage - 1) * taillePage;
  const pageRows = sorted.slice(premierIndex, premierIndex + taillePage);

  function toggleSort(column) {
    if (column.sortable === false) return;
    setPage(1);
    setSort((s) =>
      s.key === column.key
        ? { key: column.key, dir: s.dir === "asc" ? "desc" : "asc" }
        : { key: column.key, dir: "asc" },
    );
  }

  const colSpan =
    columns.length + (renderActions ? 1 : 0) + (selection ? 1 : 0);

  // Par défaut : vrai tableau sur grand écran (≥ lg), tuiles en dessous
  // (téléphones ET tablettes). Le défilement horizontal d'un tableau large
  // est pénible sur petit écran ; on y bascule donc en tuiles « libellé :
  // valeur » qui tiennent toujours en largeur. Une page peut forcer les tuiles
  // partout avec `cards`.
  const useCards = cards === true;

  const filteredIds = selection ? filtered.map((row) => row[idKey]) : [];
  const toutFiltreCoche =
    selection &&
    filteredIds.length > 0 &&
    filteredIds.every((id) => selection.selectedIds.has(id));
  const partielFiltreCoche =
    selection &&
    !toutFiltreCoche &&
    filteredIds.some((id) => selection.selectedIds.has(id));

  return (
    <div>
      <div className="mb-3 flex flex-wrap items-center justify-between gap-3">
        <div className="relative w-full max-w-xs">
          <span
            aria-hidden="true"
            className="material-symbols-rounded absolute top-1/2 left-3 -translate-y-1/2 text-[18px] text-ink-300"
          >
            search
          </span>
          <input
            type="search"
            value={query}
            onChange={(e) => {
              setQuery(e.target.value);
              setPage(1);
            }}
            placeholder={searchPlaceholder}
            aria-label={searchPlaceholder}
            className="field w-full py-2 pl-9"
          />
        </div>
        {!loading && (
          <span
            aria-live="polite"
            className="shrink-0 text-xs font-medium text-ink-400"
          >
            {sorted.length} résultat{sorted.length > 1 ? "s" : ""}
            {query && sorted.length !== rows.length && ` sur ${rows.length}`}
          </span>
        )}
      </div>

      {/* Le tableau n'apparaît qu'à partir de `lg` : en dessous (téléphones et
          tablettes), les colonnes déborderaient en un défilement horizontal
          pénible. On y bascule alors en tuiles (plus bas). En mode `useCards`,
          la table est masquée partout au profit des tuiles — pour ne jamais
          scroller en X. */}
      <div className={`card overflow-hidden ${useCards ? "hidden" : "hidden lg:block"}`}>
        <TableScroll>
          <table className="min-w-full divide-y divide-ink-100 text-sm">
            {/*
              En-tête collant : ces tableaux dépassent souvent la hauteur de
              l'écran (listes de personnel, rapports d'assiduité) et on perdait
              le nom des colonnes dès le premier défilement.
            */}
            <thead className="sticky top-0 z-10 border-b border-ink-100 bg-white">
              <tr>
                {selection && (
                  <th scope="col" className="w-10 px-4 py-3">
                    <input
                      type="checkbox"
                      aria-label="Tout sélectionner"
                      checked={toutFiltreCoche}
                      ref={(el) => {
                        if (el) el.indeterminate = partielFiltreCoche;
                      }}
                      onChange={(e) =>
                        selection.onToggleFiltered(filteredIds, e.target.checked)
                      }
                      className="h-4 w-4 rounded border-ink-300 accent-brand-700"
                    />
                  </th>
                )}
                {columns.map((c) => {
                  const triable = c.sortable !== false;
                  const actif = sort.key === c.key;

                  return (
                    <th
                      key={c.key}
                      scope="col"
                      aria-sort={
                        actif
                          ? sort.dir === "asc"
                            ? "ascending"
                            : "descending"
                          : triable
                            ? "none"
                            : undefined
                      }
                      className={`px-4 py-3 text-xs font-bold tracking-wide whitespace-nowrap text-ink-500 uppercase ${
                        c.align === "right" ? "text-right" : "text-left"
                      }`}
                    >
                      {/*
                        Le tri vivait sur un `onClick` posé sur le `<th>` :
                        inatteignable au clavier et muet pour les lecteurs
                        d'écran. Un vrai bouton + `aria-sort` rend la colonne
                        utilisable sans souris.
                      */}
                      {triable ? (
                        <button
                          type="button"
                          onClick={() => toggleSort(c)}
                          className={`group inline-flex items-center gap-1 rounded transition hover:text-brand-700 ${
                            c.align === "right" ? "flex-row-reverse" : ""
                          } ${actif ? "text-brand-800" : ""}`}
                        >
                          <span>{c.label}</span>
                          <span
                            aria-hidden="true"
                            className={`material-symbols-rounded text-[16px] transition ${
                              actif
                                ? "text-brand-600 opacity-100"
                                : "opacity-0 group-hover:opacity-60"
                            }`}
                          >
                            {actif && sort.dir === "desc"
                              ? "arrow_downward"
                              : "arrow_upward"}
                          </span>
                        </button>
                      ) : (
                        c.label
                      )}
                    </th>
                  );
                })}
                {renderActions && (
                  <th
                    scope="col"
                    className="px-4 py-3 text-right text-xs font-bold tracking-wide text-ink-500 uppercase"
                  >
                    {actionsLabel}
                  </th>
                )}
              </tr>
            </thead>
            <tbody className="divide-y divide-ink-100">
              {loading && (
                <tr>
                  <td colSpan={colSpan} className="px-4 py-5 text-center">
                    <LoadingState />
                  </td>
                </tr>
              )}
              {!loading && pageRows.length === 0 && (
                <tr>
                  <td colSpan={colSpan} className="px-4 py-12 text-center">
                    <span
                      aria-hidden="true"
                      className="material-symbols-rounded mb-1 text-[32px] text-ink-200"
                    >
                      {query ? "search_off" : "inbox"}
                    </span>
                    <p className="text-sm font-medium text-ink-500">
                      {query
                        ? "Aucun résultat pour cette recherche."
                        : emptyMessage}
                    </p>
                    {query && (
                      <button
                        type="button"
                        onClick={() => setQuery("")}
                        className="btn-ghost mt-2 text-xs"
                      >
                        Effacer la recherche
                      </button>
                    )}
                  </td>
                </tr>
              )}
              {!loading &&
                pageRows.map((row, i) => (
                  <tr
                    key={getRowKey ? getRowKey(row, i) : (row[idKey] ?? i)}
                    onClick={onRowClick ? () => onRowClick(row) : undefined}
                    className={`transition-colors hover:bg-ink-50 ${
                      onRowClick ? "cursor-pointer" : ""
                    } ${
                      selection && selection.selectedIds.has(row[idKey])
                        ? "bg-brand-50"
                        : ""
                    }`}
                  >
                    {selection && (
                      /* La case à cocher ne doit pas ouvrir la ligne. */
                      <td className="w-10 px-4 py-3" onClick={(e) => e.stopPropagation()}>
                        <input
                          type="checkbox"
                          aria-label="Sélectionner la ligne"
                          checked={selection.selectedIds.has(row[idKey])}
                          onChange={() => selection.onToggleRow(row[idKey])}
                          className="h-4 w-4 rounded border-ink-300 accent-brand-700"
                        />
                      </td>
                    )}
                    {columns.map((c) => (
                      <td
                        key={c.key}
                        className={`px-4 py-3 whitespace-nowrap text-ink-700 ${c.align === "right" ? "text-right" : ""}`}
                      >
                        {c.render ? c.render(row) : String(row[c.key] ?? "—")}
                      </td>
                    ))}
                    {renderActions && (
                      /* Les actions de ligne (éditer, supprimer, liens) ne
                         déclenchent pas le clic d'ouverture de la ligne. */
                      <td
                        className="px-4 py-3 text-right whitespace-nowrap"
                        onClick={(e) => e.stopPropagation()}
                      >
                        {renderActions(row)}
                      </td>
                    )}
                  </tr>
                ))}
            </tbody>
          </table>
        </TableScroll>
      </div>

      {/* Rendu en tuiles : une carte par ligne, paires « libellé : valeur » en
          grille responsive. Sous `lg` toujours (téléphones et tablettes) ; en
          mode `useCards`, à toutes les largeurs (actions à droite sur desktop). */}
      <div className={`space-y-2.5 ${useCards ? "" : "lg:hidden"}`}>
        {loading && (
          <div className="card p-4">
            <LoadingState />
          </div>
        )}
        {!loading && pageRows.length === 0 && (
          <div className="card p-6 text-center">
            <span aria-hidden="true" className="material-symbols-rounded mb-1 text-[32px] text-ink-200">
              {query ? 'search_off' : 'inbox'}
            </span>
            <p className="text-sm font-medium text-ink-500">
              {query ? 'Aucun résultat pour cette recherche.' : emptyMessage}
            </p>
          </div>
        )}
        {!loading &&
          pageRows.map((row, i) => (
            <div
              key={getRowKey ? getRowKey(row, i) : (row[idKey] ?? i)}
              className={`card p-4 transition-colors ${onRowClick ? 'hover:border-brand-200' : ''} ${
                selection && selection.selectedIds.has(row[idKey]) ? 'border-brand-300 bg-brand-50/60' : ''
              }`}
            >
              <div className="flex flex-col gap-3 lg:flex-row lg:items-center lg:gap-4">
                {selection && (
                  <input
                    type="checkbox"
                    aria-label="Sélectionner la ligne"
                    checked={selection.selectedIds.has(row[idKey])}
                    onChange={() => selection.onToggleRow(row[idKey])}
                    className="h-4 w-4 shrink-0 self-start rounded border-ink-300 accent-brand-700 lg:self-center"
                  />
                )}
                {/* Les champs (hors case et actions) ouvrent la ligne. */}
                <dl
                  onClick={onRowClick ? () => onRowClick(row) : undefined}
                  className={`grid min-w-0 flex-1 grid-cols-2 gap-x-6 gap-y-2.5 sm:grid-cols-3 xl:grid-cols-4 ${
                    onRowClick ? 'cursor-pointer' : ''
                  }`}
                >
                  {columns.map((c) => (
                    <div key={c.key} className="min-w-0">
                      <dt className="text-[11px] font-semibold tracking-wide text-ink-400 uppercase">
                        {c.label}
                      </dt>
                      <dd className="mt-0.5 text-sm break-words text-ink-800">
                        {c.render ? c.render(row) : String(row[c.key] ?? '—')}
                      </dd>
                    </div>
                  ))}
                </dl>
                {renderActions && (
                  <div
                    onClick={(e) => e.stopPropagation()}
                    className="flex shrink-0 flex-wrap items-center gap-2 border-t border-ink-100 pt-3 lg:border-t-0 lg:border-l lg:pt-0 lg:pl-4"
                  >
                    {renderActions(row)}
                  </div>
                )}
              </div>
            </div>
          ))}
      </div>

      {!loading && sorted.length > 0 && (
        <div className="mt-3 flex flex-wrap items-center justify-between gap-3 text-sm text-ink-500">
          {/* « 11–20 sur 134 » plutôt que « Page 2 / 14 » : on situe les lignes
              affichées, pas seulement la page. */}
          <span className="tabular-nums">
            {premierIndex + 1}–{premierIndex + pageRows.length} sur{" "}
            {sorted.length}
          </span>

          <div className="flex items-center gap-3">
            <label className="flex items-center gap-1.5 text-xs">
              <span className="text-ink-400">Lignes</span>
              <SelectField
                value={taillePage}
                onChange={(e) => {
                  setTaillePage(Number(e.target.value));
                  setPage(1);
                }}
                className="rounded-lg border border-ink-200 bg-white px-1.5 py-1 text-xs font-medium text-ink-700"
              >
                {[10, 25, 50, 100].map((n) => (
                  <option key={n} value={n}>
                    {n}
                  </option>
                ))}
              </SelectField>
            </label>

            {totalPages > 1 && (
              <div className="flex items-center gap-1">
                <button
                  onClick={() => setPage((p) => Math.max(1, p - 1))}
                  disabled={currentPage === 1}
                  aria-label="Page précédente"
                  className="btn-secondary px-2 py-1.5"
                >
                  <span
                    aria-hidden="true"
                    className="material-symbols-rounded text-[18px]"
                  >
                    chevron_left
                  </span>
                </button>
                <span className="px-1 text-xs font-semibold tabular-nums text-ink-600">
                  {currentPage} / {totalPages}
                </span>
                <button
                  onClick={() => setPage((p) => Math.min(totalPages, p + 1))}
                  disabled={currentPage === totalPages}
                  aria-label="Page suivante"
                  className="btn-secondary px-2 py-1.5"
                >
                  <span
                    aria-hidden="true"
                    className="material-symbols-rounded text-[18px]"
                  >
                    chevron_right
                  </span>
                </button>
              </div>
            )}
          </div>
        </div>
      )}
    </div>
  );
}