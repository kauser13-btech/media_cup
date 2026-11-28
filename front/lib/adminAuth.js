"use client";

import { createContext, useCallback, useContext, useEffect, useMemo, useState } from "react";
import { apiDownload, apiFetch, onUnauthorized } from "./api";

const STORAGE_KEY = "abg_admin_session";
const AuthContext = createContext(null);

function readSession() {
  try {
    const s = JSON.parse(window.localStorage.getItem(STORAGE_KEY) || "null");
    if (s?.token && (!s.expires_at || new Date(s.expires_at) > new Date())) return s;
  } catch {
    /* storage unavailable */
  }
  return null;
}

function writeSession(s) {
  try {
    if (s) window.localStorage.setItem(STORAGE_KEY, JSON.stringify(s));
    else window.localStorage.removeItem(STORAGE_KEY);
  } catch {
    /* storage unavailable */
  }
}

/**
 * Admin session: a Sanctum bearer token with a server-side expiry. The token is
 * validated with /admin/me on load and discarded on any 401.
 */
export function AdminAuthProvider({ children }) {
  const [state, setState] = useState({ status: "loading", token: null, admin: null });

  const clear = useCallback(() => {
    writeSession(null);
    setState({ status: "guest", token: null, admin: null });
  }, []);

  useEffect(() => {
    onUnauthorized(clear);
    const session = readSession();
    (session ? apiFetch("/admin/me", { token: session.token }) : Promise.reject(new Error("no session")))
      .then((res) => setState({ status: "authenticated", token: session.token, admin: res.data }))
      .catch(() => clear());
  }, [clear]);

  const establish = useCallback((data) => {
    writeSession({ token: data.token, expires_at: data.expires_at });
    setState({ status: "authenticated", token: data.token, admin: data.admin });
  }, []);

  const login = useCallback(
    async (email, password) => {
      const res = await apiFetch("/admin/login", { method: "POST", body: { email, password } });
      if (res.data.two_factor_required) return { twoFactor: true, challengeToken: res.data.challenge_token };
      establish(res.data);
      return { twoFactor: false };
    },
    [establish],
  );

  const completeTwoFactor = useCallback(
    async (challengeToken, code) => {
      const res = await apiFetch("/admin/two-factor-challenge", { method: "POST", body: { code }, token: challengeToken });
      establish(res.data);
    },
    [establish],
  );

  const logout = useCallback(async () => {
    try {
      if (state.token) await apiFetch("/admin/logout", { method: "POST", token: state.token });
    } catch {
      /* token may already be invalid */
    }
    clear();
  }, [state.token, clear]);

  const refreshMe = useCallback(async () => {
    if (!state.token) return;
    const res = await apiFetch("/admin/me", { token: state.token });
    setState((s) => ({ ...s, admin: res.data }));
  }, [state.token]);

  const value = useMemo(() => {
    const perms = new Set(state.admin?.permissions ?? []);
    return {
      ...state,
      can: (...p) => p.every((x) => perms.has(x)),
      canAny: (...p) => p.some((x) => perms.has(x)),
      login,
      completeTwoFactor,
      logout,
      refreshMe,
    };
  }, [state, login, completeTwoFactor, logout, refreshMe]);

  return <AuthContext.Provider value={value}>{children}</AuthContext.Provider>;
}

export function useAdminAuth() {
  const ctx = useContext(AuthContext);
  if (!ctx) throw new Error("useAdminAuth must be used inside <AdminAuthProvider>");
  return ctx;
}

/** API helpers bound to the current admin token. */
export function useAdminApi() {
  const { token } = useAdminAuth();
  return useMemo(
    () => ({
      get: (path, query) => apiFetch(`/admin${path}`, { token, query }),
      post: (path, body) => apiFetch(`/admin${path}`, { method: "POST", token, body }),
      put: (path, body) => apiFetch(`/admin${path}`, { method: body instanceof FormData ? "POST" : "PUT", token, body: withMethod(body, "PUT") }),
      patch: (path, body) => apiFetch(`/admin${path}`, { method: "PATCH", token, body }),
      del: (path, body) => apiFetch(`/admin${path}`, { method: "DELETE", token, body }),
      download: (path, query) => apiDownload(`/admin${path}`, { token, query }),
    }),
    [token],
  );
}

/** Multipart PUT is not parsed by PHP — send POST with Laravel method spoofing instead. */
function withMethod(body, method) {
  if (typeof FormData !== "undefined" && body instanceof FormData) {
    body.set("_method", method);
  }
  return body;
}
