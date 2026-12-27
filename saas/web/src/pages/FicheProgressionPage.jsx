import { useEffect, useState } from "react";
import DataTable from "../components/DataTable";
import ResourceTable from "../components/ResourceTable";
import SpreadsheetActions from "../components/SpreadsheetActions";
import Modal from "../components/Modal";
import api from "../lib/api";

function FicheTab() {
  const [fiche, setFiche] = useState([]);
  const [loading, setLoading] = useState(true);

  useEffect(() => {
    api
      .get("/fiche-progression")
      .then(({ data }) => setFiche(data))
      .finally(() => setLoading(false));
  }, []);

  return (
    <DataTable
      loading={loading}
      rows={fiche}
      getRowKey={(f, i) => i}
      columns={[
        { key: "classe", label: "Classe" },
        { key: "discipline", label: "Discipline" },
        { key: "annee_scolaire", label: "Année" },
        { key: "nb_seances_prevues", label: "Séances prévues" },
        { key: "nb_seances_realisees", label: "Réalisées" },
        {
          key: "taux_avancement",
          label: "Taux",
          render: (f) => (
            <span className={f.en_retard ? "text-red-600" : "text-green-600"}>
              {f.taux_avancement}%
            </span>
          ),
          sortValue: (f) => f.taux_avancement,
        },
      ]}
    />
  );
}

/** Détail d'un référentiel : ses leçons officielles, groupées par trimestre. */
function LeconsOfficielles({ referentiel, onClose }) {
  const parTrimestre = new Map();
  for (const l of referentiel.lecons ?? []) {
    if (!parTrimestre.has(l.trimestre)) parTrimestre.set(l.trimestre, []);
    parTrimestre.get(l.trimestre).push(l);
  }
  const trimestres = [...parTrimestre.keys()].sort((a, b) => a - b);

  return (
    <Modal
      title={`${referentiel.discipline} · ${referentiel.transversale ? "Transversale" : referentiel.specialite} · ${referentiel.niveau}`}
      onClose={onClose}
    >
      {trimestres.length === 0 ? (
        <p className="text-sm text-ink-500">Aucune leçon.</p>
      ) : (
        <div className="space-y-4">
          {trimestres.map((t) => {
            const lecons = parTrimestre.get(t);
            return (
              <div key={t}>
                <div className="mb-1 text-xs font-bold uppercase tracking-wide text-brand-700">
                  Trimestre {t} · {lecons.length} leçon{lecons.length > 1 ? "s" : ""}
                </div>
                <ol className="space-y-1">
                  {lecons.map((l, i) => (
                    <li key={`${t}-${l.ordre}-${i}`} className="text-sm">
                      {l.chapitre &&
                        l.chapitre !== lecons[i - 1]?.chapitre && (
                          <div className="mt-2 text-xs font-semibold text-ink-500">{l.chapitre}</div>
                        )}
                      <div className="flex gap-2 pl-1">
                        <span className="shrink-0 tabular-nums text-ink-400">{l.ordre}.</span>
                        <span className="text-ink-800">{l.titre}</span>
                        {l.pratique && (
                          <span className="shrink-0 rounded bg-gold-100 px-1.5 text-[10px] font-semibold text-gold-700">
                            TP
                          </span>
                        )}
                      </div>
                    </li>
                  ))}
                </ol>
              </div>
            );
          })}
        </div>
      )}
    </Modal>
  );
}

function ReferentielTab() {
  const [refs, setRefs] = useState([]);
  const [loading, setLoading] = useState(true);
  const [selected, setSelected] = useState(null);

  useEffect(() => {
    api
      .get("/programmes-officiels")
      .then(({ data }) => setRefs(data))
      .finally(() => setLoading(false));
  }, []);

  return (
    <>
      <p className="mb-2 text-sm text-ink-500">
        Cliquez un référentiel pour voir ses titres de leçons (chapitres, par trimestre).
      </p>
      <DataTable
        loading={loading}
        rows={refs}
        getRowKey={(r) => r.id}
        onRowClick={(r) => setSelected(r)}
        columns={[
          { key: "discipline", label: "Discipline" },
          {
            key: "specialite",
            label: "Spécialité",
            render: (r) => (r.transversale ? "Transversale" : r.specialite),
          },
          { key: "niveau", label: "Niveau" },
          { key: "annee_scolaire", label: "Année" },
          { key: "nb_lecons", label: "Leçons officielles" },
        ]}
      />
      {selected && (
        <LeconsOfficielles referentiel={selected} onClose={() => setSelected(null)} />
      )}
    </>
  );
}

export default function FicheProgressionPage() {
  const [tab, setTab] = useState("fiche");

  return (
    <div>
      <h1 className="page-title mb-4">
        Fiche de progression
      </h1>

      <div className="mb-4 flex gap-2">
        {[
          ["fiche", "Fiche de progression"],
          ["referentiel", "Référentiel officiel"],
          ["programmes", "Programmes (par classe)"],
        ].map(([key, label]) => (
          <button
            key={key}
            onClick={() => setTab(key)}
            className={`rounded-md px-3 py-1.5 text-sm ${
              tab === key
                ? "bg-brand-700 text-white"
                : "bg-white text-ink-700 border border-ink-100"
            }`}
          >
            {label}
          </button>
        ))}
      </div>

      {tab === "fiche" && <FicheTab />}

      {tab === "referentiel" && <ReferentielTab />}

      {tab === "programmes" && (
        <>
          <div className="mb-4">
            <SpreadsheetActions entity="progressions" label="progressions" />
          </div>
          <ResourceTable
            title=""
            resource="/programmes"
            bulkConfig={{
              deleteEndpoint: '/programmes/bulk-delete',
              updateEndpoint: '/programmes/bulk-update',
              // La classe et la discipline désignent le programme ; l'année et
              // le nombre de séances prévues se posent en commun.
              champs: ['annee_scolaire', 'nb_seances_prevues'],
            }}
            columns={[
              { key: "classe", label: "Classe", render: (r) => r.classe?.nom },
              {
                key: "discipline",
                label: "Discipline",
                render: (r) => r.discipline?.nom,
              },
              { key: "annee_scolaire", label: "Année" },
              { key: "nb_seances_prevues", label: "Séances prévues" },
            ]}
            fields={[
              {
                key: "classe_id",
                label: "Classe",
                type: "select",
                optionsUrl: "/classes",
                required: true,
              },
              {
                key: "discipline_id",
                label: "Discipline",
                type: "select",
                optionsUrl: "/disciplines",
                required: true,
              },
              {
                key: "annee_scolaire",
                label: "Année scolaire (ex. 2026-2027)",
                required: true,
              },
              {
                key: "nb_seances_prevues",
                label: "Séances prévues",
                type: "number",
                required: true,
              },
            ]}
          />
        </>
      )}
    </div>
  );
}
