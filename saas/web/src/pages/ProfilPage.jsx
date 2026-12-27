import { useState } from "react";
import { Link } from "react-router-dom";
import { useAuth } from "../context/AuthContext";
import { useTenant } from "../context/TenantContext";
import api from "../lib/api";

/**
 * Profil de l'utilisateur connecté : son identité et son périmètre, un
 * changement de mot de passe self-service (PUT /me/password, mot de passe
 * actuel exigé) et les actions de session (déconnexion, changement
 * d'établissement). Accessible depuis la topbar.
 */
export default function ProfilPage() {
  const { user, logout } = useAuth();
  const { branding, changerEtablissement } = useTenant();

  const nom = user?.name ?? user?.nom ?? "—";
  const initiale = nom?.[0]?.toUpperCase() ?? "?";

  const [form, setForm] = useState({
    current_password: "",
    password: "",
    password_confirmation: "",
  });
  const [etat, setEtat] = useState({ envoi: false, succes: false, erreur: "" });

  function majChamp(cle, valeur) {
    setForm((f) => ({ ...f, [cle]: valeur }));
    setEtat((e) => ({ ...e, succes: false, erreur: "" }));
  }

  async function changerMotDePasse(e) {
    e.preventDefault();
    if (form.password !== form.password_confirmation) {
      setEtat({ envoi: false, succes: false, erreur: "Les deux mots de passe ne correspondent pas." });
      return;
    }
    setEtat({ envoi: true, succes: false, erreur: "" });
    try {
      await api.put("/me/password", form);
      setForm({ current_password: "", password: "", password_confirmation: "" });
      setEtat({ envoi: false, succes: true, erreur: "" });
    } catch (err) {
      const messages = err?.response?.data?.errors;
      const premier =
        messages && Object.values(messages)[0]?.[0]
          ? Object.values(messages)[0][0]
          : err?.response?.data?.message ?? "Impossible de changer le mot de passe.";
      setEtat({ envoi: false, succes: false, erreur: premier });
    }
  }

  const champsRemplis =
    form.current_password && form.password && form.password_confirmation;

  return (
    <div>
      <h1 className="page-title mb-4">Mon profil</h1>

      <div className="grid gap-5 lg:grid-cols-5">
        {/* Identité & périmètre */}
        <div className="card p-5 lg:col-span-2">
          <div className="flex items-center gap-4">
            <span className="flex h-14 w-14 shrink-0 items-center justify-center rounded-full bg-brand-600 text-xl font-bold text-white">
              {initiale}
            </span>
            <div className="min-w-0">
              <div className="truncate text-lg font-bold text-ink-900">{nom}</div>
              <div className="truncate text-sm text-ink-500">
                {user?.accreditation?.label ?? (user?.nom ? "Enseignant" : "Aucune accréditation")}
              </div>
            </div>
          </div>

          <dl className="mt-5 space-y-3 border-t border-ink-100 pt-5 text-sm">
            {user?.email && (
              <div className="flex justify-between gap-4">
                <dt className="text-ink-400">E-mail</dt>
                <dd className="truncate font-medium text-ink-800">{user.email}</dd>
              </div>
            )}
            {user?.identifiant && (
              <div className="flex justify-between gap-4">
                <dt className="text-ink-400">Identifiant</dt>
                <dd className="truncate font-medium text-ink-800">{user.identifiant}</dd>
              </div>
            )}
            <div className="flex justify-between gap-4">
              <dt className="text-ink-400">Établissement</dt>
              <dd className="truncate font-medium text-ink-800">{branding?.nom ?? "—"}</dd>
            </div>
          </dl>

          <div className="mt-5 flex flex-wrap gap-2 border-t border-ink-100 pt-5">
            <Link to="/configuration" className="btn-secondary">
              <span aria-hidden="true" className="material-symbols-rounded text-[18px]">
                settings
              </span>
              Paramètres
            </Link>
            <button type="button" onClick={changerEtablissement} className="btn-secondary">
              <span aria-hidden="true" className="material-symbols-rounded text-[18px]">
                swap_horiz
              </span>
              Changer d'établissement
            </button>
            <button type="button" onClick={logout} className="btn-secondary text-red-600">
              <span aria-hidden="true" className="material-symbols-rounded text-[18px]">
                logout
              </span>
              Déconnexion
            </button>
          </div>
        </div>

        {/* Changement de mot de passe */}
        <div className="card p-5 lg:col-span-3">
          <h2 className="text-base font-bold text-ink-900">Changer mon mot de passe</h2>
          <p className="mt-1 text-sm text-ink-500">
            Le mot de passe actuel est exigé. Le nouveau doit compter au moins 8 caractères.
          </p>

          <form onSubmit={changerMotDePasse} className="mt-4 max-w-md space-y-3">
            <div>
              <label className="mb-1 block text-sm font-medium text-ink-700">
                Mot de passe actuel
              </label>
              <input
                type="password"
                autoComplete="current-password"
                value={form.current_password}
                onChange={(e) => majChamp("current_password", e.target.value)}
                className="field w-full"
                required
              />
            </div>
            <div>
              <label className="mb-1 block text-sm font-medium text-ink-700">
                Nouveau mot de passe
              </label>
              <input
                type="password"
                autoComplete="new-password"
                value={form.password}
                onChange={(e) => majChamp("password", e.target.value)}
                className="field w-full"
                minLength={8}
                required
              />
            </div>
            <div>
              <label className="mb-1 block text-sm font-medium text-ink-700">
                Confirmer le nouveau mot de passe
              </label>
              <input
                type="password"
                autoComplete="new-password"
                value={form.password_confirmation}
                onChange={(e) => majChamp("password_confirmation", e.target.value)}
                className="field w-full"
                minLength={8}
                required
              />
            </div>

            {etat.erreur && (
              <p className="rounded-lg bg-red-50 px-3 py-2 text-sm text-red-700">{etat.erreur}</p>
            )}
            {etat.succes && (
              <p className="rounded-lg bg-green-50 px-3 py-2 text-sm text-green-700">
                Mot de passe mis à jour.
              </p>
            )}

            <button
              type="submit"
              disabled={etat.envoi || !champsRemplis}
              className="btn-primary disabled:cursor-not-allowed disabled:opacity-50"
            >
              {etat.envoi ? "Enregistrement…" : "Mettre à jour"}
            </button>
          </form>
        </div>
      </div>
    </div>
  );
}
