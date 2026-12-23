import { createContext, useContext, useEffect, useState } from "react";
import api from "../lib/api";
import { clearSession, getToken, getUser, setSession, setUser as persistUser } from "../lib/sessionStore";

const AuthContext = createContext(null);

export function AuthProvider({ children }) {
  const [user, setUser] = useState(() => {
    const raw = getUser();
    if (!raw) return null;
    try {
      return JSON.parse(raw);
    } catch {
      // Valeur corrompue (ex: "undefined" littéral stocké par erreur) : on
      // repart d'un état déconnecté plutôt que de faire planter le rendu.
      clearSession();
      return null;
    }
  });
  const [loading, setLoading] = useState(true);

  useEffect(() => {
    const token = getToken();
    if (!token) {
      setLoading(false);
      return;
    }
    api
      .get("/me")
      .then(({ data }) => {
        if (!data) throw new Error("/me a renvoyé une réponse vide");
        setUser(data);
        persistUser(data);
      })
      .catch(() => {
        // `clearAuthToken()` était appelé ici sans exister nulle part : la
        // moindre erreur sur /me (jeton expiré, API injoignable, abonnement
        // suspendu) levait une ReferenceError AVANT setUser(null). La session
        // restait donc ouverte côté interface avec un jeton mort, et toutes
        // les requêtes suivantes partaient en 401.
        clearSession();
        setUser(null);
      })
      .finally(() => setLoading(false));
  }, []);

  // `remember` (défaut vrai) : coché, la session va dans localStorage et
  // survit à la fermeture du navigateur ; décoché, dans sessionStorage et
  // s'efface à la fermeture de l'onglet.
  async function login(identifier, password, remember = true) {
    const { data } = await api.post("/login", { identifier, password });
    if (!data?.token || !data?.user)
      throw new Error("/login a renvoyé une réponse invalide");
    setSession(data.token, data.user, remember);
    setUser(data.user);
    return data.user;
  }

  async function logout() {
    try {
      await api.post("/logout");
    } finally {
      clearSession();
      setUser(null);
    }
  }

  /** Accréditation à périmètre total (groupe '*') — direction/administration. */
  const isAccesTotal =
    !user?.nom && (!user?.accreditation || user.accreditation.groupe === "*");
  const isEnseignant = Boolean(user?.nom);

  return (
    <AuthContext.Provider
      value={{ user, loading, login, logout, isAccesTotal, isEnseignant }}
    >
      {children}
    </AuthContext.Provider>
  );
}

export function useAuth() {
  return useContext(AuthContext);
}
