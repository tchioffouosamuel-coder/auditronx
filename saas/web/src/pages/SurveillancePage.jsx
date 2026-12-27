import TableScroll from '../components/TableScroll'
import SelectField from '../components/SelectField'
import { useEffect, useMemo, useState } from "react";
import {
  Bar,
  BarChart,
  CartesianGrid,
  Legend,
  ResponsiveContainer,
  Tooltip,
  XAxis,
  YAxis,
} from "recharts";
import api from "../lib/api";
import { todayIso } from "../lib/datetime";

const TONS = {
  neutral: { valeur: "text-brand-800", icone: "text-brand-600 bg-brand-100", titre: "text-ink-700" },
  red: { valeur: "text-red-600", icone: "text-red-600 bg-red-50", titre: "text-red-700" },
  amber: { valeur: "text-amber-600", icone: "text-amber-600 bg-amber-50", titre: "text-amber-700" },
  green: { valeur: "text-green-600", icone: "text-green-600 bg-green-50", titre: "text-green-700" },
  violet: { valeur: "text-brand-700", icone: "text-brand-700 bg-brand-50", titre: "text-brand-800" },
};

function Icone({ nom, className = "" }) {
  return (
    <span aria-hidden="true" className={`material-symbols-rounded text-[20px] ${className}`}>
      {nom}
    </span>
  );
}

function KpiCard({ label, value, icon, tone = "neutral", total }) {
  const t = TONS[tone] ?? TONS.neutral;
  const part =
    typeof total === "number" && total > 0 && typeof value === "number"
      ? Math.round((value / total) * 100)
      : null;
  return (
    <div className="card-interactive p-4">
      <div className="flex items-start justify-between gap-2">
        <div className="text-xs font-bold tracking-wide text-ink-400 uppercase">{label}</div>
        <span className={`rounded-lg p-1.5 ${t.icone}`}>
          <Icone nom={icon} />
        </span>
      </div>
      <div className={`mt-1 text-3xl font-black tabular-nums ${t.valeur}`}>{value ?? "—"}</div>
      {part !== null && (
        <div className="mt-1 text-xs font-medium text-ink-400 tabular-nums">{part}% de l’effectif</div>
      )}
    </div>
  );
}

/** Liste nominative d'élèves (absents / retards / renvois du jour). */
function ElevesList({ title, icon, tone, eleves = [] }) {
  const t = TONS[tone] ?? TONS.neutral;
  return (
    <section className="card p-4 sm:p-6">
      <h2 className={`mb-4 flex items-center gap-2 text-sm font-bold ${t.titre}`}>
        <span className={`rounded-lg p-1 ${t.icone}`}>
          <Icone nom={icon} className="text-[18px]" />
        </span>
        {title}
        <span className="badge bg-ink-50 text-ink-500 tabular-nums">{eleves.length}</span>
      </h2>
      {eleves.length === 0 ? (
        <p className="py-4 text-center text-sm text-ink-300">Aucun élève.</p>
      ) : (
        <TableScroll className="-mx-4 sm:mx-0">
          <table className="min-w-full px-4 text-left text-sm">
            <thead className="border-b border-ink-100 text-xs tracking-wide text-ink-400 uppercase">
              <tr>
                <th className="px-2 py-2 font-bold">Élève</th>
                <th className="px-2 py-2 font-bold">Classe</th>
                <th className="px-2 py-2 font-bold">Séances</th>
                <th className="px-2 py-2 font-bold">Motif</th>
                <th className="px-2 py-2 font-bold">Justifié</th>
              </tr>
            </thead>
            <tbody className="divide-y divide-ink-100">
              {eleves.map((e, i) => (
                <tr key={i} className="transition-colors hover:bg-brand-50/60">
                  <td className="px-2 py-3 font-semibold whitespace-nowrap text-ink-800">{e.eleve}</td>
                  <td className="px-2 py-3 whitespace-nowrap text-ink-500">{e.classe || "—"}</td>
                  <td className="px-2 py-3 tabular-nums text-ink-500">{e.seances}</td>
                  <td className="px-2 py-3 text-ink-500">{e.motif || "—"}</td>
                  <td className="px-2 py-3">
                    {e.justifie ? (
                      <span className="badge bg-green-50 text-green-700">Oui</span>
                    ) : (
                      <span className="badge bg-red-50 text-red-700">Non</span>
                    )}
                  </td>
                </tr>
              ))}
            </tbody>
          </table>
        </TableScroll>
      )}
    </section>
  );
}

/** Liste compacte d'enseignants (absents / retardataires du jour). */
function EnseignantsList({ title, icon, tone, gens = [] }) {
  const t = TONS[tone] ?? TONS.neutral;
  return (
    <section className="card p-4 sm:p-6">
      <h2 className={`mb-4 flex items-center gap-2 text-sm font-bold ${t.titre}`}>
        <span className={`rounded-lg p-1 ${t.icone}`}>
          <Icone nom={icon} className="text-[18px]" />
        </span>
        {title}
        <span className="badge bg-ink-50 text-ink-500 tabular-nums">{gens.length}</span>
      </h2>
      {gens.length === 0 ? (
        <p className="py-4 text-center text-sm text-ink-300">Aucun enseignant.</p>
      ) : (
        <TableScroll className="-mx-4 sm:mx-0">
          <table className="min-w-full px-4 text-left text-sm">
            <thead className="border-b border-ink-100 text-xs tracking-wide text-ink-400 uppercase">
              <tr>
                <th className="px-2 py-2 font-bold">Nom</th>
                <th className="px-2 py-2 font-bold">Matricule</th>
                <th className="px-2 py-2 font-bold">Retard</th>
              </tr>
            </thead>
            <tbody className="divide-y divide-ink-100">
              {gens.map((p) => (
                <tr key={p.enseignant_id} className="transition-colors hover:bg-brand-50/60">
                  <td className="px-2 py-3 font-semibold whitespace-nowrap text-ink-800">{p.nom || "—"}</td>
                  <td className="px-2 py-3 whitespace-nowrap text-ink-500 tabular-nums">{p.matricule || "—"}</td>
                  <td className="px-2 py-3">
                    {p.minutes_retard ? (
                      <span className="badge bg-amber-50 text-amber-700 tabular-nums">{p.minutes_retard} min</span>
                    ) : (
                      <span className="text-ink-300">—</span>
                    )}
                  </td>
                </tr>
              ))}
            </tbody>
          </table>
        </TableScroll>
      )}
    </section>
  );
}

const DIMENSIONS = [
  { cle: "section", label: "Section" },
  { cle: "cycle", label: "Cycle" },
  { cle: "classe", label: "Classe" },
];

export default function SurveillancePage() {
  // --- Bilan du jour ---
  const [date, setDate] = useState(todayIso);
  const [profs, setProfs] = useState(null);
  const [eleves, setEleves] = useState(null);
  const [erreurJour, setErreurJour] = useState(null);

  useEffect(() => {
    let annule = false;
    setProfs(null);
    setEleves(null);
    setErreurJour(null);
    Promise.all([
      api.get("/dashboard", { params: { date } }),
      api.get("/surveillance/journee", { params: { date } }),
    ])
      .then(([p, e]) => {
        if (annule) return;
        setProfs(p.data);
        setEleves(e.data);
      })
      .catch(() => {
        if (!annule) setErreurJour("Impossible de charger le bilan du jour.");
      });
    return () => {
      annule = true;
    };
  }, [date]);

  // --- Stats disciplinaires ---
  const [annees, setAnnees] = useState([]);
  const [annee, setAnnee] = useState("");
  const [trimestre, setTrimestre] = useState(1);
  const [dimension, setDimension] = useState("section");
  const [stats, setStats] = useState(null);
  const [erreurStats, setErreurStats] = useState(null);

  useEffect(() => {
    api.get("/eleves/annees").then(({ data }) => setAnnees(Array.isArray(data) ? data : [])).catch(() => {});
  }, []);

  useEffect(() => {
    let annule = false;
    setStats(null);
    setErreurStats(null);
    api
      .get("/surveillance/disciplinaire", {
        params: { trimestre, dimension, ...(annee ? { annee } : {}) },
      })
      .then(({ data }) => {
        if (!annule) setStats(data);
      })
      .catch(() => {
        if (!annule) setErreurStats("Impossible de charger les statistiques.");
      });
    return () => {
      annule = true;
    };
  }, [annee, trimestre, dimension]);

  const estAujourdhui = date === todayIso();
  const groupes = useMemo(() => (stats?.groupes ?? []).slice(0, 40), [stats]);

  return (
    <div className="space-y-8">
      {/* ---------------- Bilan journalier ---------------- */}
      <section>
        <div className="mb-4 flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
          <div>
            <h1 className="page-title">Vie scolaire — Bilan du jour</h1>
            <p className="page-subtitle">
              Assiduité des élèves et des enseignants{estAujourdhui ? " aujourd’hui" : " à la date choisie"}, sur votre périmètre.
            </p>
          </div>
          <div className="flex items-center gap-2">
            <label className="text-xs font-semibold text-ink-500" htmlFor="date">Date</label>
            <input id="date" type="date" value={date} onChange={(e) => setDate(e.target.value)} className="field py-2" />
            {!estAujourdhui && (
              <button type="button" onClick={() => setDate(todayIso())} className="btn-secondary">Aujourd’hui</button>
            )}
          </div>
        </div>

        {erreurJour && (
          <div role="alert" className="card mb-4 flex items-center gap-2 border-red-200 bg-red-50/90 px-4 py-3 text-sm font-medium text-red-700">
            <Icone nom="cloud_off" /> {erreurJour}
          </div>
        )}

        <h2 className="section-title mb-2">Enseignants</h2>
        <div className="mb-4 grid grid-cols-2 gap-4 md:grid-cols-4">
          <KpiCard label="Effectif" value={profs?.effectif} icon="groups" tone="violet" />
          <KpiCard label="Présents" value={profs?.presents} total={profs?.effectif} icon="task_alt" tone="green" />
          <KpiCard label="Absents" value={profs?.absents} total={profs?.effectif} icon="person_off" tone="red" />
          <KpiCard label="Retards" value={profs?.retardataires} total={profs?.effectif} icon="schedule" tone="amber" />
        </div>

        <h2 className="section-title mb-2">Élèves</h2>
        <div className="mb-4 grid grid-cols-3 gap-4">
          <KpiCard label="Absents" value={eleves?.compteurs?.absents} icon="person_off" tone="red" />
          <KpiCard label="Retards" value={eleves?.compteurs?.retards} icon="schedule" tone="amber" />
          <KpiCard label="Renvois" value={eleves?.compteurs?.renvois} icon="logout" tone="red" />
        </div>

        <div className="grid gap-6 lg:grid-cols-2">
          <ElevesList title="Élèves absents" icon="person_off" tone="red" eleves={eleves?.absents ?? []} />
          <ElevesList title="Élèves en retard" icon="schedule" tone="amber" eleves={eleves?.retards ?? []} />
          <ElevesList title="Élèves renvoyés" icon="logout" tone="red" eleves={eleves?.renvois ?? []} />
          <EnseignantsList title="Enseignants absents" icon="person_off" tone="red" gens={profs?.absents_liste ?? []} />
          <EnseignantsList title="Enseignants en retard" icon="schedule" tone="amber" gens={profs?.retardataires_liste ?? []} />
        </div>
      </section>

      {/* ---------------- Statistiques disciplinaires ---------------- */}
      <section>
        <div className="mb-4 flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
          <div>
            <h2 className="page-title">Statistiques disciplinaires</h2>
            <p className="page-subtitle">Absences, retards et sanctions des élèves sur le trimestre.</p>
          </div>
          <div className="flex flex-wrap items-center gap-2">
            <SelectField value={dimension} onChange={(e) => setDimension(e.target.value)} className="field py-2">
              {DIMENSIONS.map((d) => (
                <option key={d.cle} value={d.cle}>Par {d.label.toLowerCase()}</option>
              ))}
            </SelectField>
            <SelectField value={trimestre} onChange={(e) => setTrimestre(Number(e.target.value))} className="field py-2">
              {[1, 2, 3].map((t) => (
                <option key={t} value={t}>Trimestre {t}</option>
              ))}
            </SelectField>
            <SelectField value={annee} onChange={(e) => setAnnee(e.target.value)} className="field py-2">
              <option value="">En cours</option>
              {annees.map((a) => (
                <option key={a} value={a}>{a}</option>
              ))}
            </SelectField>
          </div>
        </div>

        {erreurStats && (
          <div role="alert" className="card mb-4 flex items-center gap-2 border-red-200 bg-red-50/90 px-4 py-3 text-sm font-medium text-red-700">
            <Icone nom="cloud_off" /> {erreurStats}
          </div>
        )}

        <div className="card mb-6 p-4 sm:p-6">
          {groupes.length === 0 ? (
            <div className="flex h-[280px] flex-col items-center justify-center gap-1 text-sm text-ink-300">
              <Icone nom="bar_chart" className="text-[32px] text-ink-200" />
              Aucune donnée pour cette période.
            </div>
          ) : (
            <ResponsiveContainer width="100%" height={300}>
              <BarChart data={groupes} margin={{ top: 4, right: 4, bottom: 0, left: -16 }}>
                <CartesianGrid strokeDasharray="3 3" stroke="var(--color-ink-100)" vertical={false} />
                <XAxis dataKey="libelle" tick={{ fontSize: 12, fill: "var(--color-ink-500)" }} stroke="var(--color-ink-200)" interval={0} angle={-15} textAnchor="end" height={60} />
                <YAxis allowDecimals={false} tick={{ fontSize: 12, fill: "var(--color-ink-500)" }} stroke="var(--color-ink-200)" />
                <Tooltip cursor={{ fill: "var(--color-brand-100)" }} />
                <Legend wrapperStyle={{ fontSize: 12 }} />
                <Bar dataKey="absences" name="Absences" fill="#dc2626" radius={[6, 6, 0, 0]} />
                <Bar dataKey="retards" name="Retards" fill="#f6c042" radius={[6, 6, 0, 0]} />
                <Bar dataKey="sanctions" name="Sanctions" fill="#097551" radius={[6, 6, 0, 0]} />
              </BarChart>
            </ResponsiveContainer>
          )}
        </div>

        <div className="card p-4 sm:p-6">
          <TableScroll className="-mx-4 sm:mx-0">
            <table className="min-w-full px-4 text-left text-sm">
              <thead className="border-b border-ink-100 text-xs tracking-wide text-ink-400 uppercase">
                <tr>
                  <th className="px-2 py-2 font-bold">{DIMENSIONS.find((d) => d.cle === (stats?.dimension ?? dimension))?.label}</th>
                  <th className="px-2 py-2 font-bold">Effectif</th>
                  <th className="px-2 py-2 font-bold">Absences</th>
                  <th className="px-2 py-2 font-bold">Retards</th>
                  <th className="px-2 py-2 font-bold">Sanctions</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-ink-100">
                {groupes.length === 0 ? (
                  <tr>
                    <td colSpan={5} className="px-2 py-4 text-center text-ink-300">Aucune donnée.</td>
                  </tr>
                ) : (
                  groupes.map((g) => (
                    <tr key={g.cle} className="transition-colors hover:bg-brand-50/60">
                      <td className="px-2 py-3 font-semibold text-ink-800">{g.libelle}</td>
                      <td className="px-2 py-3 tabular-nums text-ink-500">{g.effectif}</td>
                      <td className="px-2 py-3 tabular-nums font-semibold text-red-600">{g.absences}</td>
                      <td className="px-2 py-3 tabular-nums font-semibold text-amber-600">{g.retards}</td>
                      <td className="px-2 py-3 tabular-nums font-semibold text-brand-700">{g.sanctions}</td>
                    </tr>
                  ))
                )}
              </tbody>
            </table>
          </TableScroll>
        </div>
      </section>
    </div>
  );
}