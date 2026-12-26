import { useState } from "react";
import { Link, Navigate, useNavigate, useSearchParams } from "react-router-dom";
import PasswordInput from "../components/PasswordInput";
import SelecteurEtablissement from "../components/SelecteurEtablissement";
import { useAuth } from "../context/AuthContext";
import { useTenant } from "../context/TenantContext";

const ATOUTS = ["Accès sécurisé", "Français & anglais", "Hors ligne sur mobile"];

/**
 * Connexion — écran scindé : à gauche la marque (fond vert, filigrane, slogan),
 * à droite le choix d'établissement puis le formulaire. Sur petit écran, seul
 * le panneau de droite s'affiche.
 */
export default function LoginPage() {
  const { user, login } = useAuth();
  const { code, branding, choisir, changerEtablissement } = useTenant();
  const navigate = useNavigate();
  const [parametres] = useSearchParams();
  const [identifier, setIdentifier] = useState("");
  const [password, setPassword] = useState("");
  const [remember, setRemember] = useState(true);
  const [error, setError] = useState(null);
  const [submitting, setSubmitting] = useState(false);

  if (user) return <Navigate to={user.nom ? "/enseignant" : "/"} replace />;

  const motif = parametres.get("motif");

  async function handleSubmit(e) {
    e.preventDefault();
    setError(null);
    setSubmitting(true);
    try {
      const authenticatedUser = await login(identifier, password, remember);
      navigate(authenticatedUser.nom ? "/enseignant" : "/");
    } catch {
      setError("Identifiants invalides.");
    } finally {
      setSubmitting(false);
    }
  }

  return (
    <div className="min-h-screen bg-white lg:grid lg:grid-cols-2">
      {/* Panneau de marque (masqué sous lg). */}
      <aside className="relative hidden overflow-hidden bg-gradient-to-br from-brand-800 via-brand-700 to-brand-900 p-12 text-white lg:flex lg:flex-col lg:justify-between">
        <div
          aria-hidden="true"
          className="pointer-events-none absolute inset-0 opacity-10"
          style={{ backgroundImage: "url(/logo-inverse.png?v=ax1)", backgroundRepeat: "no-repeat", backgroundPosition: "120% -10%", backgroundSize: "70%" }}
        />
        <div className="relative z-10">
          <img src="/logo-complet-inverse.svg" alt="Auditron-X" className="h-10 w-auto" />
        </div>
        <div className="relative z-10 max-w-lg">
          <p className="mb-3 inline-flex items-center gap-2 text-xs font-bold uppercase tracking-[0.2em] text-gold-300">
            <span className="h-1.5 w-1.5 rounded-full bg-gold-400" />
            Un établissement connecté
          </p>
          <h2 className="text-4xl font-black leading-tight sm:text-5xl">
            Gérez l’établissement.
            <br />
            Gardez tout le monde relié.
          </h2>
          <p className="mt-4 text-base text-white/80">
            Administration, enseignants et surveillance travaillent sur les mêmes données,
            chacun depuis son espace.
          </p>
          <div className="mt-6 flex flex-wrap gap-x-6 gap-y-2">
            {ATOUTS.map((a) => (
              <span key={a} className="inline-flex items-center gap-1.5 text-sm font-medium text-white/90">
                <span aria-hidden="true" className="material-symbols-rounded text-[18px] text-gold-300">check</span>
                {a}
              </span>
            ))}
          </div>
        </div>
        <p className="relative z-10 text-sm text-white/60">
          Gestion numérisée des établissements et des services.
        </p>
      </aside>

      {/* Panneau de connexion. */}
      <main className="flex items-center justify-center p-6 sm:p-10">
        <div className="w-full max-w-sm">
          {/* Logo visible sur petit écran (le panneau de gauche est masqué). */}
          <div className="mb-8 flex items-center gap-3 lg:hidden">
            <img src={branding?.logo_url || "/logo.png?v=ax1"} alt="" className="h-10 w-10 object-contain" />
            <span className="text-xl font-black tracking-tight text-ink-900">
              {branding?.nom_court || "Auditron-X"}
            </span>
          </div>

          <p className="text-xs font-bold uppercase tracking-[0.2em] text-brand-700">
            {code ? "Espace administration" : "Bienvenue"}
          </p>
          <h1 className="mt-1 text-3xl font-black tracking-tight text-ink-900">
            {code ? "Bon retour" : "Votre établissement"}
          </h1>
          <p className="mt-1.5 text-sm text-ink-500">
            {code ? (branding?.nom || "Connectez-vous pour continuer.") : "Saisissez votre code établissement pour commencer."}
          </p>

          {motif && (
            <div role="status" className="mt-5 flex items-start gap-2 rounded-xl border border-amber-200 bg-amber-50 px-3 py-2 text-sm text-amber-800">
              <span aria-hidden="true" className="material-symbols-rounded mt-px text-[18px]">info</span>
              <span>{motif}</span>
            </div>
          )}

          <div className="mt-6">
            {!code ? (
              <SelecteurEtablissement onChoisir={choisir} />
            ) : (
              <form onSubmit={handleSubmit}>
                {error && (
                  <div role="alert" className="mb-4 flex items-center gap-2 rounded-xl bg-red-50 px-3 py-2 text-sm font-medium text-red-700 ring-1 ring-red-200">
                    <span aria-hidden="true" className="material-symbols-rounded text-[18px]">error</span>
                    {error}
                  </div>
                )}

                <label className="mb-3 block text-sm">
                  <span className="field-label">Email ou téléphone</span>
                  <input
                    type="text"
                    required
                    autoComplete="username"
                    autoFocus
                    placeholder="nom@etablissement.cm"
                    value={identifier}
                    onChange={(e) => setIdentifier(e.target.value)}
                    className="field w-full"
                  />
                </label>

                <label className="mb-4 block text-sm">
                  <span className="field-label">Mot de passe</span>
                  <PasswordInput
                    required
                    autoComplete="current-password"
                    value={password}
                    onChange={(e) => setPassword(e.target.value)}
                    className="field w-full"
                  />
                </label>

                <label className="mb-6 flex cursor-pointer items-center gap-2 text-sm text-ink-600">
                  <input
                    type="checkbox"
                    checked={remember}
                    onChange={(e) => setRemember(e.target.checked)}
                    className="h-4 w-4 rounded border-ink-300 text-brand-700 accent-brand-700"
                  />
                  Se souvenir de moi
                </label>

                <button type="submit" disabled={submitting} className="btn-primary w-full py-3">
                  {submitting && (
                    <span aria-hidden="true" className="h-4 w-4 animate-spin rounded-full border-2 border-white/40 border-t-white" />
                  )}
                  {submitting ? "Connexion…" : "Se connecter"}
                </button>

                <button
                  type="button"
                  onClick={changerEtablissement}
                  className="mt-3 w-full text-center text-xs font-medium text-ink-500 underline decoration-ink-300 underline-offset-4 transition hover:text-brand-700"
                >
                  Changer d’établissement ({code})
                </button>
              </form>
            )}
          </div>

          <p className="mt-8 border-t border-ink-100 pt-5 text-center text-xs text-ink-400">
            <Link to="/plateforme/connexion" className="font-semibold text-brand-700 underline-offset-4 hover:underline">
              Espace Auditron
            </Link>
          </p>
        </div>
      </main>
    </div>
  );
}
