import { useEffect, useMemo, useState } from "react";
import { useSearchParams } from "react-router-dom";
import DataTable from "../components/DataTable";
import api from "../lib/api";

const dateFr = (iso) => {
  if (!iso) return null;
  const [a, m, j] = iso.split("-");
  return `${j}-${m}-${a}`;
};

/** Détail des leçons d'une classe/matière : statut et date (la date d'achèvement fait foi). */
function DetailLecons({ fiche }) {
  const [detail, setDetail] = useState(null);
  const [erreur, setErreur] = useState(false);

  useEffect(() => {
    api
      .get("/fiche-progression/lecons", {
        params: {
          classe_id: fiche.classe_id,
          discipline_id: fiche.discipline_id,
          annee_scolaire: fiche.annee_scolaire,
        },
      })
      .then(({ data }) => setDetail(data))
      .catch(() => setErreur(true));
  }, [fiche]);

  const statut = (l) => {
    if (l.achevee)
      return <span className="rounded bg-green-100 px-1.5 text-[11px] font-semibold text-green-700">Achevée{l.date ? ` · ${dateFr(l.date)}` : ""}</span>;
    if (l.faite)
      return <span className="rounded bg-gold-100 px-1.5 text-[11px] font-semibold text-gold-700">Faite{l.date ? ` · ${dateFr(l.date)}` : ""}</span>;
    return <span className="text-[11px] text-ink-400">—</span>;
  };

  const trimestres = [...new Set((detail?.lecons ?? []).map((l) => l.trimestre))].sort((a, b) => a - b);

  return (
    <div className="card p-4 sm:p-6">
      {erreur ? (
        <p className="text-sm text-red-600">Impossible de charger les leçons.</p>
      ) : !detail ? (
        <p className="text-sm text-ink-500">Chargement…</p>
      ) : (
        <div className="space-y-4">
          {trimestres.map((t) => (
            <div key={t}>
              <div className="mb-1 text-xs font-bold uppercase tracking-wide text-brand-700">
                Trimestre {t}
              </div>
              <ul className="divide-y divide-ink-100">
                {detail.lecons.filter((l) => l.trimestre === t).map((l, i) => (
                  <li key={i} className="flex items-start justify-between gap-3 py-1.5 text-sm">
                    <span className="min-w-0">
                      <span className="tabular-nums text-ink-400">{l.ordre}. </span>
                      <span className="text-ink-800">{l.titre}</span>
                      {l.pratique && (
                        <span className="ml-1 rounded bg-gold-100 px-1 text-[10px] font-semibold text-gold-700">TP</span>
                      )}
                    </span>
                    <span className="shrink-0">{statut(l)}</span>
                  </li>
                ))}
              </ul>
            </div>
          ))}
          {detail.manuelles?.length > 0 && (
            <div>
              <div className="mb-1 text-xs font-bold uppercase tracking-wide text-ink-500">
                Hors progression (saisies à la main)
              </div>
              <ul className="divide-y divide-ink-100">
                {detail.manuelles.map((m, i) => (
                  <li key={i} className="flex items-start justify-between gap-3 py-1.5 text-sm">
                    <span className="text-ink-800">{m.titre}</span>
                    <span className="shrink-0">{statut({ ...m, faite: true })}</span>
                  </li>
                ))}
              </ul>
            </div>
          )}
          {detail.lecons.length === 0 && (
            <p className="text-sm text-ink-500">Aucune leçon dans la fiche de progression.</p>
          )}
        </div>
      )}
    </div>
  );
}

const COLONNES_AVANCEMENT = [
  { key: "nb_seances_prevues", label: "Séances prévues" },
  { key: "nb_seances_realisees", label: "Réalisées" },
  {
    key: "taux_avancement",
    label: "Taux",
    render: (f) => (
      <span className={f.en_retard ? "text-red-600" : "text-green-600"}>{f.taux_avancement}%</span>
    ),
    sortValue: (f) => f.taux_avancement,
  },
];

const cleClasse = (f) => `${f.classe_id}|${f.annee_scolaire}`;
const parNom = (champ) => (a, b) => a[champ].localeCompare(b[champ], "fr", { numeric: true });

/** Une ligne par classe et par année : le cumul de ses matières. */
function regrouperParClasse(fiche) {
  const classes = new Map();
  for (const f of fiche) {
    const cle = cleClasse(f);
    if (!classes.has(cle)) {
      classes.set(cle, {
        cle,
        classe_id: f.classe_id,
        classe: f.classe,
        annee_scolaire: f.annee_scolaire,
        nb_matieres: 0,
        nb_seances_prevues: 0,
        nb_seances_realisees: 0,
      });
    }
    const c = classes.get(cle);
    c.nb_matieres += 1;
    c.nb_seances_prevues += f.nb_seances_prevues;
    c.nb_seances_realisees += f.nb_seances_realisees;
  }
  return [...classes.values()]
    .map((c) => {
      const taux = c.nb_seances_prevues > 0 ? (c.nb_seances_realisees / c.nb_seances_prevues) * 100 : 0;
      return { ...c, taux_avancement: Math.round(taux * 10) / 10, en_retard: taux < 50 };
    })
    .sort(parNom("classe"));
}

/**
 * Classes → matières de la classe → leçons de la matière. Le niveau ouvert est
 * porté par l'adresse : le bouton « précédent » du navigateur remonte d'un cran.
 */
function FicheTab() {
  const [fiche, setFiche] = useState([]);
  const [loading, setLoading] = useState(true);
  const [erreur, setErreur] = useState(false);
  const [params, setParams] = useSearchParams();

  useEffect(() => {
    api
      .get("/fiche-progression")
      .then(({ data }) => setFiche(data))
      .catch(() => setErreur(true))
      .finally(() => setLoading(false));
  }, []);

  const classes = useMemo(() => regrouperParClasse(fiche), [fiche]);
  const classe = classes.find(
    (c) => String(c.classe_id) === params.get("classe") && c.annee_scolaire === params.get("annee"),
  );
  const matieres = useMemo(
    () => (classe ? fiche.filter((f) => cleClasse(f) === classe.cle).sort(parNom("discipline")) : []),
    [fiche, classe],
  );
  const matiere = matieres.find((f) => String(f.discipline_id) === params.get("matiere"));

  const ouvrirClasse = (c) => setParams({ classe: String(c.classe_id), annee: c.annee_scolaire });
  const ouvrirMatiere = (f) =>
    setParams({ classe: String(f.classe_id), annee: f.annee_scolaire, matiere: String(f.discipline_id) });

  if (erreur) return <p className="text-sm text-red-600">Impossible de charger la fiche de progression.</p>;

  return (
    <>
      {classe && (
        <nav aria-label="Fil d'Ariane" className="mb-3 flex flex-wrap items-center gap-2 text-sm">
          <button type="button" onClick={() => setParams({})} className="font-semibold text-brand-700 hover:underline">
            Classes
          </button>
          <span className="text-ink-300">›</span>
          {matiere ? (
            <>
              <button
                type="button"
                onClick={() => ouvrirClasse(classe)}
                className="font-semibold text-brand-700 hover:underline"
              >
                {classe.classe}
              </button>
              <span className="text-ink-300">›</span>
              <span className="font-semibold text-ink-900">{matiere.discipline}</span>
            </>
          ) : (
            <span className="font-semibold text-ink-900">{classe.classe}</span>
          )}
          <span className="text-ink-400">
            · {classe.annee_scolaire} · {(matiere ?? classe).nb_seances_realisees} /{" "}
            {(matiere ?? classe).nb_seances_prevues} séances ({(matiere ?? classe).taux_avancement}%)
          </span>
        </nav>
      )}

      {/* La liste des classes reste montée : au retour, la recherche, le tri et
          la page où l'on était sont conservés. */}
      <div className={classe ? "hidden" : undefined}>
        <p className="mb-2 text-sm text-ink-500">Cliquez une classe pour voir ses matières.</p>
        <DataTable
          loading={loading}
          rows={classes}
          idKey="cle"
          searchPlaceholder="Rechercher une classe…"
          emptyMessage="Aucun programme enregistré."
          onRowClick={ouvrirClasse}
          columns={[
            { key: "classe", label: "Classe" },
            { key: "annee_scolaire", label: "Année" },
            { key: "nb_matieres", label: "Matières" },
            ...COLONNES_AVANCEMENT,
          ]}
        />
      </div>

      {classe && !matiere && (
        <>
          <p className="mb-2 text-sm text-ink-500">
            Cliquez une matière pour voir ses leçons et leur date d'achèvement.
          </p>
          <DataTable
            key={classe.cle}
            rows={matieres}
            idKey="discipline_id"
            pageSize={25}
            searchPlaceholder="Rechercher une matière…"
            onRowClick={ouvrirMatiere}
            columns={[{ key: "discipline", label: "Matière" }, ...COLONNES_AVANCEMENT]}
          />
        </>
      )}

      {matiere && <DetailLecons key={`${classe.cle}|${matiere.discipline_id}`} fiche={matiere} />}
    </>
  );
}

export default function FicheProgressionPage() {
  return (
    <div>
      <h1 className="page-title mb-4">Fiche de progression</h1>
      <FicheTab />
    </div>
  );
}
