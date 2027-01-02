import SelectField from '../../components/SelectField'
import { useEffect, useState } from "react";
import DataTable from "../../components/DataTable";
import LoadingState from "../../components/LoadingState";
import Modal from "../../components/Modal";
import { usePlatformAuth } from "../../context/PlatformAuthContext";
import apiCentral from "../../lib/apiCentral";

const STATUTS = ["en_attente", "actif", "suspendu", "archive"];

const CHAMPS_CREATION = [
  { key: "code", label: "Code (en-tête X-Tenant, suffixe de base)", requis: true },
  { key: "nom", label: "Nom complet", requis: true },
  { key: "nom_court", label: "Nom court (app mobile)" },
  { key: "ville", label: "Ville" },
  { key: "couleur_primaire", label: "Couleur primaire (#0F766E)" },
  { key: "contact_nom", label: "Contact — nom" },
  { key: "contact_email", label: "Contact — email", type: "email" },
  { key: "contact_tel", label: "Contact — téléphone" },
  { key: "direction_email", label: "E-mail du compte de direction à créer", type: "email" },
];

const CHAMPS_EDITION = [
  { key: "nom", label: "Nom complet", requis: true },
  { key: "nom_court", label: "Nom court" },
  { key: "ville", label: "Ville" },
  { key: "pays", label: "Pays" },
  { key: "fuseau", label: "Fuseau horaire" },
  { key: "contact_nom", label: "Contact — nom" },
  { key: "contact_email", label: "Contact — e-mail", type: "email" },
  { key: "contact_tel", label: "Contact — téléphone" },
  { key: "couleur_primaire", label: "Couleur primaire" },
  { key: "couleur_secondaire", label: "Couleur secondaire" },
  { key: "db_username", label: "Utilisateur de base (facultatif)" },
  { key: "db_password", label: "Nouveau mot de passe base (laisser vide pour ne pas changer)", type: "password" },
];

export default function EtablissementsPage() {
  const { estSuperAdmin } = usePlatformAuth();
  const [etablissements, setEtablissements] = useState(null);
  const [erreur, setErreur] = useState(null);
  const [creation, setCreation] = useState(null);
  const [identifiants, setIdentifiants] = useState(null);
  const [enCours, setEnCours] = useState(false);
  const [suppression, setSuppression] = useState(null);
  const [confirmation, setConfirmation] = useState("");
  const [details, setDetails] = useState(null);
  const [editionDetails, setEditionDetails] = useState(false);
  const [assistantParametres, setAssistantParametres] = useState(null);
  // Conventions de l'hébergeur : préfixes imposés aux bases et aux comptes
  // MySQL. Elles pilotent les valeurs proposées à l'ouverture d'un compte.
  const [hebergement, setHebergement] = useState(null);
  // Clonage de structuration : { ...cible }, source choisie, périmètre coché, rapport retourné.
  const [clonage, setClonage] = useState(null);
  const [clonageSource, setClonageSource] = useState("");
  const [perimetre, setPerimetre] = useState({ structure: true, classes: true, acces: true, config: true });
  const [rapportClonage, setRapportClonage] = useState(null);
  // Vidage : { ...cible }, re-saisie du code, options d'effacement, rapport.
  const [vidage, setVidage] = useState(null);
  const [vidageConfirm, setVidageConfirm] = useState("");
  const [vidageOptions, setVidageOptions] = useState({ emplois: true, appareils: true, audit: true, personnel: true });
  const [rapportVidage, setRapportVidage] = useState(null);

  function recharger() {
    return apiCentral
      .get("/etablissements")
      .then(({ data }) => setEtablissements(data.data))
      .catch(() => setErreur("Chargement impossible."));
  }

  useEffect(() => {
    recharger();
    apiCentral
      .get("/etablissements/hebergement")
      .then(({ data }) => setHebergement(data))
      .catch(() => setHebergement(null));
  }, []);

  /* Suffixe proposé pour la base et le compte : le code, en minuscules. */
  function suffixeParDefaut(code) {
    return (code ?? "").toLowerCase().replace(/[^a-z0-9_]/g, "");
  }

  function ouvrirCreation() {
    setCreation({ creer_la_base: hebergement?.cree_la_base ?? true });
  }

  async function creer(e) {
    e.preventDefault();
    setErreur(null);
    setEnCours(true);

    try {
      const { db_suffixe, user_suffixe, ...champs } = creation;
      const defaut = suffixeParDefaut(creation.code);
      const prefixeBase = hebergement?.prefixe_base ?? "";
      const prefixeUser = hebergement?.prefixe_utilisateur ?? "";

      const { data } = await apiCentral.post("/etablissements", {
        ...champs,
        // Nom de base et compte MySQL explicites dès l'ouverture : laissés
        // vides, la connexion locataire retomberait sur le compte central,
        // qui n'a aucun droit sur la base du client en mutualisé.
        db_name: prefixeBase + (db_suffixe || defaut),
        db_username: prefixeUser + (user_suffixe || defaut),
      });
      setCreation(null);
      // Mot de passe affiché une seule fois : il n'est stocké que haché dans
      // la base du client, personne ne pourra le relire ensuite.
      setIdentifiants({ ...data.identifiants_direction, code: data.data.code });
      await recharger();
    } catch (e) {
      setErreur(
        e.response?.data?.message ?? "Création impossible : vérifiez le code et le nom.",
      );
    } finally {
      setEnCours(false);
    }
  }

  async function changerStatut(etablissement, statut) {
    setErreur(null);
    try {
      await apiCentral.post(`/etablissements/${etablissement.id}/statut`, { statut });
      await recharger();
    } catch (e) {
      setErreur(e.response?.data?.message ?? "Modification du statut impossible.");
    }
  }

  async function ouvrirDetails(etablissement) {
    setErreur(null);
    setEnCours(true);
    try {
      const { data } = await apiCentral.get(`/etablissements/${etablissement.id}`);
      setDetails(data);
      setEditionDetails(false);
    } catch (e) {
      setErreur(e.response?.data?.message ?? "Chargement de la fiche impossible.");
    } finally {
      setEnCours(false);
    }
  }

  async function enregistrerDetails(e) {
    e.preventDefault();
    setEnCours(true);
    setErreur(null);
    try {
      const { db_password, ...champs } = details.data;
      await apiCentral.put(`/etablissements/${details.data.id}`, {
        ...champs,
        ...(db_password ? { db_password } : {}),
      });
      const { data } = await apiCentral.get(`/etablissements/${details.data.id}`);
      setDetails(data);
      setEditionDetails(false);
      await recharger();
    } catch (e) {
      setErreur(e.response?.data?.message ?? "Modification de la fiche impossible.");
    } finally {
      setEnCours(false);
    }
  }

  async function ouvrirAssistant(etablissement) {
    setDetails(null);
    setAssistantParametres({ etablissement, chargement: true });
    setErreur(null);
    try {
      const { data } = await apiCentral.get(`/etablissements/${etablissement.id}/assistant`);
      setAssistantParametres({ etablissement, ...data, chargement: false });
    } catch (e) {
      setAssistantParametres(null);
      setErreur(e.response?.data?.message ?? 'Réglages de l’assistant indisponibles.');
    }
  }

  function modifierAssistant(champ, valeur) {
    setAssistantParametres((p) => ({ ...p, [champ]: valeur }));
  }

  function modifierLimiteAssistant(champ, valeur) {
    setAssistantParametres((p) => ({
      ...p,
      limites: { ...p.limites, [champ]: Number(valeur) },
    }));
  }

  async function enregistrerAssistant(e) {
    e.preventDefault();
    setEnCours(true);
    setErreur(null);
    try {
      const { etablissement, actif, comptes_autorises, limites } = assistantParametres;
      const { data } = await apiCentral.put(`/etablissements/${etablissement.id}/assistant`, {
        actif, comptes_autorises, limites,
      });
      setAssistantParametres({ etablissement, ...data, chargement: false });
      await recharger();
    } catch (e) {
      setErreur(e.response?.data?.message ?? 'Enregistrement des réglages impossible.');
    } finally {
      setEnCours(false);
    }
  }

  async function provisionner(etablissement) {
    setEnCours(true);
    try {
      const { data } = await apiCentral.post(`/etablissements/${etablissement.id}/provision`, {});
      setIdentifiants({ ...data.identifiants_direction, code: data.data.code });
      await recharger();
    } catch (e) {
      setErreur(e.response?.data?.message ?? "Provisioning impossible.");
    } finally {
      setEnCours(false);
    }
  }

  async function migrer(etablissement) {
    setEnCours(true);
    try {
      await apiCentral.post(`/etablissements/${etablissement.id}/migrate`, {});
    } catch (e) {
      setErreur(e.response?.data?.message ?? "Migrations impossibles.");
    } finally {
      setEnCours(false);
    }
  }

  async function supprimer(e) {
    e.preventDefault();
    setEnCours(true);

    try {
      await apiCentral.delete(`/etablissements/${suppression.id}`, {
        data: { confirmation },
      });
      setSuppression(null);
      setConfirmation("");
      await recharger();
    } catch (e) {
      setErreur(e.response?.data?.message ?? "Suppression refusée.");
    } finally {
      setEnCours(false);
    }
  }

  function ouvrirClonage(etablissement) {
    setClonageSource("");
    setPerimetre({ structure: true, classes: true, acces: true, config: true });
    setRapportClonage(null);
    setClonage(etablissement);
  }

  async function cloner(e) {
    e.preventDefault();
    setEnCours(true);
    setRapportClonage(null);
    try {
      const { data } = await apiCentral.post(`/etablissements/${clonage.id}/cloner`, {
        source: clonageSource,
        perimetre,
      });
      setRapportClonage(data.rapport ?? {});
      await recharger();
    } catch (e) {
      setErreur(e.response?.data?.message ?? "Clonage impossible.");
    } finally {
      setEnCours(false);
    }
  }

  function ouvrirVidage(etablissement) {
    setVidageConfirm("");
    setVidageOptions({ emplois: true, appareils: true, audit: true, personnel: true });
    setRapportVidage(null);
    setVidage(etablissement);
  }

  async function vider(e) {
    e.preventDefault();
    setEnCours(true);
    setRapportVidage(null);
    try {
      const { data } = await apiCentral.post(`/etablissements/${vidage.id}/vider`, {
        confirmation: vidageConfirm,
        options: vidageOptions,
      });
      setRapportVidage(data.rapport ?? {});
    } catch (e) {
      setErreur(e.response?.data?.message ?? "Vidage refusé.");
    } finally {
      setEnCours(false);
    }
  }

  if (!etablissements) return <LoadingState />;

  return (
    <div className="space-y-4">
      <div className="flex flex-wrap items-center justify-between gap-2">
        <h1 className="page-title">
          Établissements abonnés ({etablissements.length})
        </h1>

        {estSuperAdmin && (
          <button
            type="button"
            onClick={ouvrirCreation}
            className="btn bg-ink-900 text-white hover:bg-ink-800"
          >
            Ouvrir un établissement
          </button>
        )}
      </div>

      {erreur && (
        <div className="rounded-2xl border border-red-200 bg-red-50 px-3 py-2 text-sm font-medium text-red-700">{erreur}</div>
      )}

      <DataTable
        idKey="id"
        rows={etablissements}
        searchPlaceholder="Rechercher un établissement…"
        emptyMessage="Aucun établissement."
        columns={[
          {
            key: "nom",
            label: "Établissement",
            searchValue: (e) => `${e.nom} ${e.ville ?? ""}`,
            render: (e) => (
              <span>
                <span className="font-medium text-ink-800">{e.nom}</span>
                {e.ville && <span className="ml-2 text-xs text-ink-400">{e.ville}</span>}
              </span>
            ),
          },
          {
            key: "code",
            label: "Code",
            render: (e) => <span className="font-mono text-xs">{e.code}</span>,
          },
          {
            key: "statut",
            label: "Statut",
            render: (e) =>
              estSuperAdmin ? (
                <SelectField
                  value={e.statut}
                  onChange={(ev) => changerStatut(e, ev.target.value)}
                  className="rounded border border-ink-100 px-2 py-1 text-xs"
                >
                  {STATUTS.map((statut) => (
                    <option key={statut} value={statut}>
                      {statut}
                    </option>
                  ))}
                </SelectField>
              ) : (
                e.statut
              ),
          },
          {
            key: "plan",
            label: "Plan",
            searchValue: (e) => e.abonnement_actif?.plan?.nom ?? "",
            sortValue: (e) => e.abonnement_actif?.plan?.nom ?? "",
            render: (e) => e.abonnement_actif?.plan?.nom ?? "—",
          },
          {
            key: "echeance",
            label: "Échéance",
            sortValue: (e) => e.abonnement_actif?.fin_le ?? "",
            render: (e) => (
              <span className="text-ink-500">{e.abonnement_actif?.fin_le ?? "sans échéance"}</span>
            ),
          },
        ]}
        actionsLabel="Actions"
        renderActions={(etablissement) => (
          <div className="flex flex-wrap gap-2 text-xs">
            <button
              type="button"
              disabled={enCours}
              onClick={() => ouvrirDetails(etablissement)}
              className="rounded border border-brand-200 px-2 py-1 text-brand-800 hover:bg-brand-50"
            >
              Fiche
            </button>
            {estSuperAdmin && etablissement.provisionne_le && (
              <button
                type="button"
                disabled={enCours}
                onClick={() => ouvrirAssistant(etablissement)}
                className="rounded border border-brand-200 bg-brand-50 px-2 py-1 font-semibold text-brand-800 hover:bg-brand-100"
              >
                Gérer l’assistant IA
              </button>
            )}
            {estSuperAdmin && (
              <>
                {!etablissement.provisionne_le && (
                  <button
                    type="button"
                    disabled={enCours}
                    onClick={() => provisionner(etablissement)}
                    className="rounded border border-brand-200 px-2 py-1 text-brand-800 hover:bg-brand-50"
                  >
                    Provisionner
                  </button>
                )}
                <button
                  type="button"
                  disabled={enCours}
                  onClick={() => migrer(etablissement)}
                  className="btn-secondary px-2 py-1 text-xs"
                >
                  Migrer
                </button>
                {etablissement.provisionne_le && (
                  <button
                    type="button"
                    disabled={enCours}
                    onClick={() => ouvrirClonage(etablissement)}
                    className="rounded border border-brand-200 px-2 py-1 text-brand-800 hover:bg-brand-50"
                  >
                    Cloner…
                  </button>
                )}
                {etablissement.provisionne_le && (
                  <button
                    type="button"
                    disabled={enCours}
                    onClick={() => ouvrirVidage(etablissement)}
                    className="rounded border border-amber-300 px-2 py-1 text-amber-700 hover:bg-amber-50"
                  >
                    Vider…
                  </button>
                )}
                <button
                  type="button"
                  onClick={() => setSuppression(etablissement)}
                  className="rounded border border-red-200 px-2 py-1 text-red-700 hover:bg-red-50"
                >
                  Supprimer
                </button>
              </>
            )}
          </div>
        )}
      />

      {creation && (
        <Modal title="Ouvrir un établissement" onClose={() => setCreation(null)}>
          <form onSubmit={creer} className="space-y-3">
            {CHAMPS_CREATION.map((champ) => (
              <label key={champ.key} className="block text-sm">
                <span className="mb-1 block font-medium text-ink-700">{champ.label}</span>
                <input
                  type={champ.type ?? "text"}
                  required={champ.requis}
                  value={creation[champ.key] ?? ""}
                  onChange={(e) => setCreation({ ...creation, [champ.key]: e.target.value })}
                  className="field w-full"
                />
              </label>
            ))}

            {hebergement?.identifiants_requis && (
              <fieldset className="space-y-3 rounded-xl border border-ink-100 p-3">
                <legend className="px-1 text-xs font-semibold uppercase tracking-wide text-ink-500">
                  Base de données de l’établissement
                </legend>

                <ChampPrefixe
                  label="Nom de la base"
                  prefixe={hebergement.prefixe_base}
                  value={creation.db_suffixe ?? suffixeParDefaut(creation.code)}
                  onChange={(v) => setCreation({ ...creation, db_suffixe: v })}
                />

                <ChampPrefixe
                  label="Utilisateur MySQL"
                  prefixe={hebergement.prefixe_utilisateur}
                  value={creation.user_suffixe ?? suffixeParDefaut(creation.code)}
                  onChange={(v) => setCreation({ ...creation, user_suffixe: v })}
                />

                <label className="block text-sm">
                  <span className="mb-1 block font-medium text-ink-700">
                    Mot de passe de cet utilisateur
                  </span>
                  <input
                    type="password"
                    autoComplete="new-password"
                    value={creation.db_password ?? ""}
                    onChange={(e) => setCreation({ ...creation, db_password: e.target.value })}
                    className="field w-full"
                  />
                </label>

                <label className="flex items-start gap-2 text-sm text-ink-700">
                  <input
                    type="checkbox"
                    checked={creation.creer_la_base ?? true}
                    onChange={(e) => setCreation({ ...creation, creer_la_base: e.target.checked })}
                    className="mt-1"
                  />
                  <span>
                    Créer la base automatiquement.
                    <span className="block text-xs text-ink-500">
                      À décocher sur hébergement mutualisé : la base et son utilisateur doivent
                      alors être créés d’abord dans le panneau de l’hébergeur, puis saisis
                      ci-dessus à l’identique.
                    </span>
                  </span>
                </label>

                {!creation.db_password && (
                  <p className="rounded-lg bg-amber-50 px-2 py-1 text-xs text-amber-800">
                    Sans mot de passe, la base sera jointe avec le compte central — qui n’y a
                    généralement aucun droit en mutualisé.
                  </p>
                )}
              </fieldset>
            )}

            <p className="text-xs text-ink-500">
              La base de l’établissement est créée et migrée immédiatement, et un compte de
              direction y est amorcé.
            </p>

            <button
              type="submit"
              disabled={enCours}
              className="btn w-full bg-ink-900 text-white hover:bg-ink-800"
            >
              {enCours ? "Provisioning…" : "Créer et provisionner"}
            </button>
          </form>
        </Modal>
      )}

      {identifiants && (
        <Modal title="Identifiants à transmettre" onClose={() => setIdentifiants(null)}>
          <p className="mb-3 text-sm text-ink-700">
            Compte de direction de <strong>{identifiants.code}</strong>. Le mot de passe n’est
            affiché qu’une fois : il n’est conservé que haché.
          </p>
          <dl className="space-y-1 rounded-lg bg-ink-50 p-3 font-mono text-sm">
            <div>{identifiants.email}</div>
            <div>{identifiants.password}</div>
          </dl>
        </Modal>
      )}

      {suppression && (
        <Modal
          title={`Supprimer ${suppression.code}`}
          onClose={() => {
            setSuppression(null);
            setConfirmation("");
          }}
        >
          <form onSubmit={supprimer} className="space-y-3">
            <p className="text-sm text-red-700">
              Cette action supprime la base de données et les fichiers de{" "}
              <strong>{suppression.nom}</strong>. Elle est irréversible. Pour une suspension
              d’abonnement, utilisez plutôt le statut « suspendu ».
            </p>

            <label className="block text-sm">
              <span className="mb-1 block font-medium text-ink-700">
                Retapez le code {suppression.code} pour confirmer
              </span>
              <input
                type="text"
                value={confirmation}
                onChange={(e) => setConfirmation(e.target.value)}
                className="field w-full uppercase"
              />
            </label>

            <button
              type="submit"
              disabled={enCours || confirmation.toUpperCase() !== suppression.code}
              className="btn w-full bg-red-700 text-white hover:bg-red-800"
            >
              Supprimer définitivement
            </button>
          </form>
        </Modal>
      )}

      {clonage && (
        <Modal
          title={`Cloner la structure vers ${clonage.code}`}
          size="xl"
          onClose={() => setClonage(null)}
        >
          {rapportClonage ? (
            <div className="space-y-3 text-sm">
              <p className="font-medium text-brand-800">Clonage terminé.</p>
              <table className="w-full text-sm">
                <thead className="text-xs font-bold text-ink-500 uppercase">
                  <tr>
                    <th className="py-1 text-left">Entité</th>
                    <th className="py-1 text-right">Créés</th>
                    <th className="py-1 text-right">Mis à jour</th>
                  </tr>
                </thead>
                <tbody className="divide-y divide-ink-100">
                  {Object.entries(rapportClonage).map(([entite, r]) => (
                    <tr key={entite}>
                      <td className="py-1 text-ink-700 capitalize">{entite}</td>
                      <td className="py-1 text-right font-semibold text-brand-800 tabular-nums">{r.crees}</td>
                      <td className="py-1 text-right text-ink-500 tabular-nums">{r.mis_a_jour}</td>
                    </tr>
                  ))}
                </tbody>
              </table>
              <button type="button" className="btn-primary w-full" onClick={() => setClonage(null)}>
                Fermer
              </button>
            </div>
          ) : (
            <form onSubmit={cloner} className="space-y-4">
              <p className="text-sm text-ink-600">
                Copie la structuration d’un autre établissement vers <strong>{clonage.nom}</strong>.
                Fusion sans écrasement ; les élèves, enseignants et données opérationnelles ne sont jamais copiés.
              </p>

              <label className="block text-sm">
                <span className="mb-1 block font-medium text-ink-700">Établissement source</span>
                <SelectField
                  value={clonageSource}
                  onChange={(e) => setClonageSource(e.target.value)}
                  placeholder="Choisir la source…"
                >
                  <option value="">Choisir la source…</option>
                  {etablissements
                    .filter((x) => x.provisionne_le && x.id !== clonage.id)
                    .map((x) => (
                      <option key={x.id} value={x.code}>
                        {x.nom} ({x.code})
                      </option>
                    ))}
                </SelectField>
              </label>

              <fieldset className="space-y-1.5">
                <legend className="mb-1 text-sm font-medium text-ink-700">À copier</legend>
                {[
                  ["structure", "Structure pédagogique (systèmes, sections, spécialités, disciplines, modules, fonctions)"],
                  ["classes", "Classes et maquettes (sans élèves)"],
                  ["acces", "Accréditations et comptes conception/direction"],
                  ["config", "Config (paramètres, grille horaire, jours fériés)"],
                ].map(([cle, libelle]) => (
                  <label key={cle} className="flex items-start gap-2 text-sm text-ink-700">
                    <input
                      type="checkbox"
                      checked={perimetre[cle]}
                      onChange={(ev) => setPerimetre((p) => ({ ...p, [cle]: ev.target.checked }))}
                      className="mt-0.5"
                    />
                    <span>{libelle}</span>
                  </label>
                ))}
              </fieldset>

              <button
                type="submit"
                disabled={enCours || !clonageSource || !Object.values(perimetre).some(Boolean)}
                className="btn w-full bg-ink-900 text-white hover:bg-ink-800"
              >
                {enCours ? "Clonage…" : "Cloner la structure"}
              </button>
            </form>
          )}
        </Modal>
      )}

      {vidage && (
        <Modal
          title={`Vider la base de ${vidage.code}`}
          size="xl"
          onClose={() => setVidage(null)}
        >
          {rapportVidage ? (
            <div className="space-y-3 text-sm">
              <p className="font-medium text-amber-700">Base vidée — structure et comptes conservés.</p>
              {Object.keys(rapportVidage).length === 0 ? (
                <p className="text-ink-500">Aucune donnée à effacer (base déjà vide).</p>
              ) : (
                <table className="w-full text-sm">
                  <thead className="text-xs font-bold text-ink-500 uppercase">
                    <tr>
                      <th className="py-1 text-left">Table</th>
                      <th className="py-1 text-right">Lignes effacées</th>
                    </tr>
                  </thead>
                  <tbody className="divide-y divide-ink-100">
                    {Object.entries(rapportVidage).map(([table, n]) => (
                      <tr key={table}>
                        <td className="py-1 text-ink-700">{table}</td>
                        <td className="py-1 text-right font-semibold text-amber-700 tabular-nums">{n}</td>
                      </tr>
                    ))}
                  </tbody>
                </table>
              )}
              <button
                type="button"
                className="btn-primary w-full"
                onClick={() => {
                  setVidage(null);
                  recharger();
                }}
              >
                Fermer
              </button>
            </div>
          ) : (
            <form onSubmit={vider} className="space-y-4">
              <p className="text-sm text-amber-800">
                Efface les données scolaires de <strong>{vidage.nom}</strong> (élèves, inscriptions,
                notes, bulletins, présences, appels, absences, candidats libres, certificats…).
                La structure pédagogique, les accréditations et les comptes sont conservés.
                Action irréversible (hors restauration de sauvegarde).
              </p>

              <fieldset className="space-y-1.5">
                <legend className="mb-1 text-sm font-medium text-ink-700">Effacer aussi</legend>
                {[
                  ["emplois", "Emplois du temps & programmes de l’année"],
                  ["appareils", "Appareils & bornes (pointage, QR, firmwares, visages)"],
                  ["audit", "Journal d’audit"],
                  ["personnel", "Personnel enseignant"],
                ].map(([cle, libelle]) => (
                  <label key={cle} className="flex items-start gap-2 text-sm text-ink-700">
                    <input
                      type="checkbox"
                      checked={vidageOptions[cle]}
                      onChange={(ev) => setVidageOptions((o) => ({ ...o, [cle]: ev.target.checked }))}
                      className="mt-0.5"
                    />
                    <span>{libelle}</span>
                  </label>
                ))}
              </fieldset>

              <label className="block text-sm">
                <span className="mb-1 block font-medium text-ink-700">
                  Retapez le code {vidage.code} pour confirmer
                </span>
                <input
                  type="text"
                  value={vidageConfirm}
                  onChange={(e) => setVidageConfirm(e.target.value)}
                  className="field w-full uppercase"
                />
              </label>

              <button
                type="submit"
                disabled={enCours || vidageConfirm.toUpperCase() !== vidage.code}
                className="btn w-full bg-amber-600 text-white hover:bg-amber-700"
              >
                {enCours ? "Vidage…" : "Vider la base"}
              </button>
            </form>
          )}
        </Modal>
      )}

      {details && (
        <Modal
          title={`Fiche établissement — ${details.data.nom}`}
          onClose={() => {
            setDetails(null);
            setEditionDetails(false);
          }}
        >
          {editionDetails ? (
            <form onSubmit={enregistrerDetails} className="space-y-3">
              {CHAMPS_EDITION.map((champ) => (
                <label key={champ.key} className="block text-sm">
                  <span className="mb-1 block font-medium text-ink-700">{champ.label}</span>
                  <input
                    type={champ.type ?? "text"}
                    required={champ.requis}
                    value={details.data[champ.key] ?? ""}
                    onChange={(e) => setDetails({
                      ...details,
                      data: { ...details.data, [champ.key]: e.target.value },
                    })}
                    className="field w-full"
                  />
                </label>
              ))}
              <label className="block text-sm">
                <span className="mb-1 block font-medium text-ink-700">Notes internes</span>
                <textarea
                  rows={3}
                  value={details.data.notes ?? ""}
                  onChange={(e) => setDetails({
                    ...details,
                    data: { ...details.data, notes: e.target.value },
                  })}
                  className="field w-full"
                />
              </label>
              <p className="text-xs text-ink-500">
                Code et nom de base immuables. Les identifiants techniques ne sont jamais relus ; seul un nouveau mot de passe peut être enregistré.
              </p>
              <div className="flex gap-2">
                <button type="button" onClick={() => setEditionDetails(false)} className="btn-secondary flex-1">Annuler</button>
                <button type="submit" disabled={enCours} className="btn flex-1 bg-ink-900 text-white">
                  {enCours ? "Enregistrement…" : "Enregistrer"}
                </button>
              </div>
            </form>
          ) : (
            <div className="space-y-4 text-sm">
              <dl className="grid gap-2 sm:grid-cols-2">
                <Detail label="Code" value={details.data.code} />
                <Detail label="Statut" value={details.data.statut} />
                <Detail label="Ville / pays" value={[details.data.ville, details.data.pays].filter(Boolean).join(", ")} />
                <Detail label="Fuseau" value={details.data.fuseau} />
                <Detail label="Contact" value={details.data.contact_nom} />
                <Detail label="E-mail" value={details.data.contact_email} />
                <Detail label="Téléphone" value={details.data.contact_tel} />
                <Detail label="Base configurée" value={details.data.db_name || `auditron_${details.data.code.toLowerCase()}`} />
                <Detail label="Utilisateur de base" value={details.data.db_username || "compte central"} />
                <Detail label="Provisionné le" value={details.data.provisionne_le ? new Date(details.data.provisionne_le).toLocaleString("fr-FR") : "Non provisionné"} />
              </dl>
              {details.data.notes && (
                <div><strong>Notes internes</strong><p className="whitespace-pre-wrap text-ink-600">{details.data.notes}</p></div>
              )}
              {details.usage && (
                <div className="rounded-xl bg-ink-50 p-3">
                  <h3 className="mb-2 font-semibold text-ink-800">Utilisation du compte</h3>
                  {details.usage.injoignable ? (
                    <p className="text-amber-700">Base injoignable — vérifiez la configuration.</p>
                  ) : (
                    <p>{details.usage.personnel} membres du personnel · {details.usage.devices_actifs} appareil(s) actif(s) · {details.usage.presences_30j} pointage(s) sur 30 jours · dernier pointage : {details.usage.derniere_presence ?? "aucun"}</p>
                  )}
                </div>
              )}
              {estSuperAdmin && (
                <div className="space-y-2">
                  <button type="button" onClick={() => setEditionDetails(true)} className="btn w-full bg-ink-900 text-white">
                    Modifier la fiche
                  </button>
                  {details.data.provisionne_le && (
                    <button type="button" onClick={() => ouvrirAssistant(details.data)} className="btn-secondary w-full">
                      Assistant IA et comptes autorisés
                    </button>
                  )}
                </div>
              )}
            </div>
          )}
        </Modal>
      )}
      {assistantParametres && (
        <Modal
          title={`Assistant IA — ${assistantParametres.etablissement.nom}`}
          size="xl"
          onClose={() => setAssistantParametres(null)}
        >
          {assistantParametres.chargement ? (
            <LoadingState />
          ) : (
            <form onSubmit={enregistrerAssistant} className="space-y-4">
              {erreur && <p role="alert" className="rounded-lg bg-red-50 px-3 py-2 text-sm text-red-700">{erreur}</p>}
              <label className="flex items-start gap-3 rounded-xl border border-ink-100 p-3 text-sm">
                <input type="checkbox" checked={assistantParametres.actif} onChange={(e) => modifierAssistant('actif', e.target.checked)} className="mt-0.5" />
                <span><strong>Activer l’assistant pour cet établissement</strong><span className="mt-0.5 block text-xs text-ink-500">Un compte doit aussi être autorisé ci-dessous. L’établissement reste soumis à la disponibilité d’un fournisseur IA configuré.</span></span>
              </label>

              <fieldset>
                <legend className="mb-2 text-sm font-semibold text-ink-800">Comptes autorisés ({assistantParametres.comptes_autorises.length})</legend>
                <div className="max-h-64 space-y-1 overflow-y-auto rounded-xl border border-ink-100 p-2">
                  {assistantParametres.comptes.length === 0 ? (
                    <p className="p-2 text-sm text-ink-500">Aucun compte dans cet établissement.</p>
                  ) : assistantParametres.comptes.map((compte) => {
                    const coche = assistantParametres.comptes_autorises.includes(compte.id);
                    return (
                      <label key={compte.id} className="flex cursor-pointer items-start gap-2 rounded-lg px-2 py-1.5 text-sm hover:bg-ink-50">
                        <input
                          type="checkbox"
                          checked={coche}
                          onChange={() => modifierAssistant('comptes_autorises', coche
                            ? assistantParametres.comptes_autorises.filter((id) => id !== compte.id)
                            : [...assistantParametres.comptes_autorises, compte.id])}
                          className="mt-0.5"
                        />
                        <span className="min-w-0"><span className="block font-medium text-ink-800">{compte.nom}</span><span className="block truncate text-xs text-ink-500">{compte.email}{compte.accreditation ? ` · ${compte.accreditation}` : ''}</span></span>
                      </label>
                    );
                  })}
                </div>
              </fieldset>

              <fieldset className="space-y-3">
                <legend className="mb-2 text-sm font-semibold text-ink-800">Limites des pièces jointes</legend>
                <div className="grid gap-3 sm:grid-cols-2">
                  <LimiteAssistant label="Caractères extraits par fichier" value={assistantParametres.limites.caracteres_fichier} min={1000} max={200000} onChange={(v) => modifierLimiteAssistant('caracteres_fichier', v)} />
                  <LimiteAssistant label="Lignes par feuille XLSX" value={assistantParametres.limites.xlsx_lignes} min={1} max={10000} onChange={(v) => modifierLimiteAssistant('xlsx_lignes', v)} />
                  <LimiteAssistant label="Colonnes par feuille XLSX" value={assistantParametres.limites.xlsx_colonnes} min={1} max={100} onChange={(v) => modifierLimiteAssistant('xlsx_colonnes', v)} />
                  <LimiteAssistant label="Feuilles XLSX" value={assistantParametres.limites.xlsx_feuilles} min={1} max={30} onChange={(v) => modifierLimiteAssistant('xlsx_feuilles', v)} />
                  <LimiteAssistant label="Fichiers par message" value={assistantParametres.limites.fichiers_max} min={1} max={10} onChange={(v) => modifierLimiteAssistant('fichiers_max', v)} />
                  <LimiteAssistant label="Taille maximale par fichier (Ko)" value={assistantParametres.limites.fichier_max_kb} min={128} max={20480} onChange={(v) => modifierLimiteAssistant('fichier_max_kb', v)} />
                </div>
              </fieldset>
              <button type="submit" disabled={enCours} className="btn w-full bg-ink-900 text-white hover:bg-ink-800">
                {enCours ? 'Enregistrement…' : 'Enregistrer les réglages'}
              </button>
            </form>
          )}
        </Modal>
      )}
    </div>
  );
}

function LimiteAssistant({ label, value, min, max, onChange }) {
  return (
    <label className="block text-sm">
      <span className="mb-1 block font-medium text-ink-700">{label}</span>
      <input type="number" min={min} max={max} value={value} onChange={(e) => onChange(e.target.value)} className="field w-full" />
    </label>
  );
}

/**
 * Champ à préfixe imposé : l’hébergeur mutualisé nomme toutes les bases et
 * tous les comptes `u1339…_xxx`. Le préfixe est affiché mais non modifiable,
 * seule la suite se saisit — c’est ce qui rend la valeur fiable du premier coup.
 */
function ChampPrefixe({ label, prefixe, value, onChange }) {
  return (
    <label className="block text-sm">
      <span className="mb-1 block font-medium text-ink-700">{label}</span>
      <div className="flex items-stretch overflow-hidden rounded-lg border border-ink-100 focus-within:border-brand-400">
        {prefixe && (
          <span className="flex items-center bg-ink-50 px-2 font-mono text-xs text-ink-500">
            {prefixe}
          </span>
        )}
        <input
          type="text"
          value={value}
          onChange={(e) => onChange(e.target.value.toLowerCase().replace(/[^a-z0-9_]/g, ""))}
          className="w-full border-0 px-2 py-2 font-mono text-sm outline-none"
        />
      </div>
    </label>
  );
}

function Detail({ label, value }) {
  return (
    <div>
      <dt className="text-xs uppercase tracking-wide text-ink-400">{label}</dt>
      <dd className="font-medium text-ink-800">{value || "—"}</dd>
    </div>
  );
}
