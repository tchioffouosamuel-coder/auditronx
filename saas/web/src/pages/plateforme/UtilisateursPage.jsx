import SelectField from '../../components/SelectField'
import { useEffect, useState } from "react";
import DataTable from "../../components/DataTable";
import LoadingState from "../../components/LoadingState";
import Modal from "../../components/Modal";
import { usePlatformAuth } from "../../context/PlatformAuthContext";
import apiCentral from "../../lib/apiCentral";

const ROLES = [
  { value: "super_admin", label: "Super-administrateur" },
  { value: "support", label: "Support" },
  { value: "commercial", label: "Commercial" },
];

export default function UtilisateursPage() {
  const { compte } = usePlatformAuth();
  const [utilisateurs, setUtilisateurs] = useState(null);
  const [erreur, setErreur] = useState("");
  const [edition, setEdition] = useState(null);
  const [identifiants, setIdentifiants] = useState(null);
  const [enCours, setEnCours] = useState(false);

  async function chargerUtilisateurs() {
    const { data } = await apiCentral.get("/utilisateurs");
    return data.data;
  }

  async function recharger() {
    setUtilisateurs(await chargerUtilisateurs());
  }

  useEffect(() => {
    chargerUtilisateurs()
      .then(setUtilisateurs)
      .catch(() => setErreur("Impossible de charger les comptes Auditron."));
  }, []);

  async function enregistrer(event) {
    event.preventDefault();
    setErreur("");
    setEnCours(true);
    try {
      if (edition.id) {
        const { password, ...compteModifie } = edition;
        const payload = password ? { ...compteModifie, password } : compteModifie;
        await apiCentral.put(`/utilisateurs/${edition.id}`, payload);
        setEdition(null);
        await recharger();
      } else {
        const { data } = await apiCentral.post("/utilisateurs", edition);
        setEdition(null);
        setIdentifiants({ utilisateur: data.data, password: data.password_initial });
        await recharger();
      }
    } catch (error) {
      setErreur(error.response?.data?.message ?? "Enregistrement impossible.");
    } finally {
      setEnCours(false);
    }
  }

  async function changerActif(utilisateur) {
    setErreur("");
    try {
      await apiCentral.put(`/utilisateurs/${utilisateur.id}`, { actif: !utilisateur.actif });
      await recharger();
    } catch (error) {
      setErreur(error.response?.data?.message ?? "Modification impossible.");
    }
  }

  if (!utilisateurs) return <LoadingState />;

  const estMoi = (utilisateur) => String(utilisateur.id) === String(compte?.id);

  return (
    <div className="space-y-4">
      <div className="flex flex-wrap items-center justify-between gap-3">
        <div>
          <h1 className="page-title">Équipe Auditron</h1>
          <p className="page-subtitle">Comptes autorisés à accéder au portail central.</p>
        </div>
        <button type="button" onClick={() => setEdition({ role: "support", actif: true })} className="btn bg-ink-900 text-white">
          Ajouter un compte
        </button>
      </div>

      {erreur && <div role="alert" className="rounded-xl border border-red-200 bg-red-50 px-3 py-2 text-sm text-red-700">{erreur}</div>}

      <DataTable
        idKey="id"
        rows={utilisateurs}
        searchPlaceholder="Rechercher un compte…"
        emptyMessage="Aucun compte."
        columns={[
          {
            key: "name",
            label: "Nom",
            searchValue: (u) => u.name,
            render: (u) => (
              <span className="font-medium text-ink-800">
                {u.name}
                {estMoi(u) && <span className="ml-2 text-xs text-ink-400">Vous</span>}
              </span>
            ),
          },
          { key: "email", label: "E-mail" },
          {
            key: "role",
            label: "Rôle",
            render: (u) => ROLES.find((role) => role.value === u.role)?.label ?? u.role,
          },
          {
            key: "actif",
            label: "Statut",
            sortValue: (u) => (u.actif ? 1 : 0),
            render: (u) => (u.actif ? "Actif" : "Désactivé"),
          },
          {
            key: "tokens_max_last_used_at",
            label: "Dernière activité",
            sortValue: (u) => (u.tokens_max_last_used_at ? new Date(u.tokens_max_last_used_at).getTime() : 0),
            render: (u) =>
              u.tokens_max_last_used_at ? new Date(u.tokens_max_last_used_at).toLocaleString("fr-FR") : "—",
          },
        ]}
        actionsLabel="Actions"
        renderActions={(utilisateur) => (
          <div className="flex flex-wrap gap-3">
            <button type="button" onClick={() => setEdition({ ...utilisateur, password: "" })} className="text-brand-800 hover:underline">
              Modifier
            </button>
            <button
              type="button"
              disabled={estMoi(utilisateur) || (utilisateur.actif && utilisateur.role === "super_admin" && utilisateurs.filter((u) => u.actif && u.role === "super_admin").length === 1)}
              onClick={() => changerActif(utilisateur)}
              className="text-red-700 hover:underline disabled:cursor-not-allowed disabled:opacity-40"
              title={estMoi(utilisateur) ? "Vous ne pouvez pas désactiver votre propre compte" : undefined}
            >
              {utilisateur.actif ? "Désactiver" : "Réactiver"}
            </button>
          </div>
        )}
      />

      {edition && (
        <Modal title={edition.id ? "Modifier un compte Auditron" : "Créer un compte Auditron"} onClose={() => setEdition(null)}>
          <form onSubmit={enregistrer} className="space-y-3">
            <label className="block text-sm">
              <span className="mb-1 block font-medium text-ink-700">Nom</span>
              <input required maxLength={255} value={edition.name ?? ""} onChange={(event) => setEdition({ ...edition, name: event.target.value })} className="field w-full" />
            </label>
            <label className="block text-sm">
              <span className="mb-1 block font-medium text-ink-700">E-mail</span>
              <input required type="email" value={edition.email ?? ""} onChange={(event) => setEdition({ ...edition, email: event.target.value })} className="field w-full" />
            </label>
            <label className="block text-sm">
              <span className="mb-1 block font-medium text-ink-700">Rôle</span>
              <SelectField value={edition.role ?? "support"} onChange={(event) => setEdition({ ...edition, role: event.target.value })} className="field w-full">
                {ROLES.map((role) => <option key={role.value} value={role.value}>{role.label}</option>)}
              </SelectField>
            </label>
            <label className="block text-sm">
              <span className="mb-1 block font-medium text-ink-700">
                {edition.id ? "Nouveau mot de passe (facultatif)" : "Mot de passe (vide : généré automatiquement)"}
              </span>
              <input
                type="password"
                minLength={12}
                autoComplete="new-password"
                value={edition.password ?? ""}
                onChange={(event) => setEdition({ ...edition, password: event.target.value })}
                className="field w-full"
              />
              <span className="mt-1 block text-xs text-ink-500">Minimum 12 caractères.</span>
            </label>
            <label className="flex items-center gap-2 text-sm text-ink-700">
              <input type="checkbox" checked={Boolean(edition.actif)} onChange={(event) => setEdition({ ...edition, actif: event.target.checked })} />
              Compte actif
            </label>
            <button type="submit" disabled={enCours} className="btn w-full bg-ink-900 text-white">
              {enCours ? "Enregistrement…" : "Enregistrer"}
            </button>
          </form>
        </Modal>
      )}

      {identifiants && (
        <Modal title="Compte créé" onClose={() => setIdentifiants(null)}>
          <p className="mb-3 text-sm text-ink-700">Transmettez ces identifiants à {identifiants.utilisateur.name}. Le mot de passe n’est affiché qu’une fois.</p>
          <dl className="space-y-1 rounded-lg bg-ink-50 p-3 font-mono text-sm">
            <div>{identifiants.utilisateur.email}</div>
            <div>{identifiants.password}</div>
          </dl>
        </Modal>
      )}
    </div>
  );
}