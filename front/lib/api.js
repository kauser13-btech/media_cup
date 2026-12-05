import { API_URL, CACHE_SECONDS } from "./config";

const responseCache = new Map();

/** Clears the client-side in-memory GET cache (e.g. after submitting a vote). */
export function clearApiCache() {
  responseCache.clear();
}

/** Error thrown for any non-2xx API response, carrying the backend's error contract. */
export class ApiError extends Error {
  constructor(message, { status = 0, code = "network_error", errors = null, meta = null } = {}) {
    super(message);
    this.name = "ApiError";
    this.status = status;
    this.code = code;
    this.errors = errors;
    this.meta = meta;
  }

  /** First validation message for a field, if any. */
  field(name) {
    return this.errors?.[name]?.[0] ?? null;
  }
}

let unauthorizedHandler = null;
/** Registered by the admin auth provider so an expired token logs the user out. */
export function onUnauthorized(handler) {
  unauthorizedHandler = handler;
}

function buildUrl(path, query) {
  const url = new URL(API_URL + (path.startsWith("/") ? path : `/${path}`));
  if (query) {
    Object.entries(query).forEach(([k, v]) => {
      if (v !== undefined && v !== null && v !== "") url.searchParams.set(k, String(v));
    });
  }
  return url.toString();
}

/**
 * Thin fetch wrapper with optional in-memory TTL caching for public GET requests.
 * @returns {Promise<{data: any, meta?: object, message?: string}>}
 */
export async function apiFetch(
  path,
  { method = "GET", body, query, token, headers = {}, signal, cacheSeconds = 0, bypassCache = false } = {},
) {
  const url = buildUrl(path, query);
  const canCache = method === "GET" && !token && cacheSeconds > 0 && !bypassCache;
  if (canCache) {
    const cached = responseCache.get(url);
    if (cached && cached.expiresAt > Date.now()) {
      return cached.value;
    }
    if (cached) responseCache.delete(url);
  }

  const isForm = typeof FormData !== "undefined" && body instanceof FormData;
  const init = {
    method,
    signal,
    cache: "no-store",
    headers: {
      Accept: "application/json",
      ...(body && !isForm ? { "Content-Type": "application/json" } : {}),
      ...(token ? { Authorization: `Bearer ${token}` } : {}),
      ...headers,
    },
    body: body ? (isForm ? body : JSON.stringify(body)) : undefined,
  };

  let response;
  try {
    response = await fetch(url, init);
  } catch (e) {
    if (e?.name === "AbortError") throw e;
    throw new ApiError("Unable to reach the server. Please check your connection and try again.");
  }

  const json = await response.json().catch(() => null);
  if (!response.ok || json?.success === false) {
    if (response.status === 401 && token && unauthorizedHandler) unauthorizedHandler();
    throw new ApiError(json?.message || `Request failed (${response.status})`, {
      status: response.status,
      code: json?.code || "http_error",
      errors: json?.errors || null,
      meta: json?.meta || null,
    });
  }
  const result = json ?? { data: null };
  if (canCache) {
    responseCache.set(url, { value: result, expiresAt: Date.now() + cacheSeconds * 1000 });
  }
  return result;
}

/** Downloads a file (CSV/XLSX export) with the admin token. */
export async function apiDownload(path, { query, token }) {
  const response = await fetch(buildUrl(path, query), { headers: { Authorization: `Bearer ${token}` } });
  if (!response.ok) {
    const json = await response.json().catch(() => null);
    throw new ApiError(json?.message || "Export failed", { status: response.status, code: json?.code });
  }
  const disposition = response.headers.get("Content-Disposition") || "";
  const match = disposition.match(/filename="?([^";]+)"?/);
  const blob = await response.blob();
  const url = URL.createObjectURL(blob);
  const a = document.createElement("a");
  a.href = url;
  a.download = match?.[1] || "export";
  document.body.appendChild(a);
  a.click();
  a.remove();
  URL.revokeObjectURL(url);
}

// ---------------- Public API ----------------
export const publicApi = {
  competition: (slug, opts) => apiFetch(`/competitions/${slug}`, { cacheSeconds: CACHE_SECONDS, ...opts }),
  participants: (slug, query, opts) => apiFetch(`/competitions/${slug}/participants`, { query, cacheSeconds: CACHE_SECONDS, ...opts }),
  participant: (slug, competition, opts) => apiFetch(`/participants/${slug}`, { query: { competition }, cacheSeconds: CACHE_SECONDS, ...opts }),
  leaderboard: (slug, query, opts) => apiFetch(`/competitions/${slug}/leaderboard`, { query, cacheSeconds: CACHE_SECONDS, ...opts }),
  voteStatus: (competition, receipt) => apiFetch("/votes/status", { query: { competition, receipt } }),
  captcha: () => apiFetch("/votes/captcha"),
  requestOtp: (payload) => apiFetch("/votes/request-otp", { method: "POST", body: payload }),
  resendOtp: (verificationId) => apiFetch("/votes/resend-otp", { method: "POST", body: { verification_id: verificationId } }),
  verifyOtp: (verificationId, otp) => apiFetch("/votes/verify-otp", { method: "POST", body: { verification_id: verificationId, otp } }),
  submitVote: async (voteToken, idempotencyKey) => {
    const res = await apiFetch("/votes/submit", { method: "POST", body: { vote_token: voteToken }, headers: { "Idempotency-Key": idempotencyKey } });
    clearApiCache();
    return res;
  },
};
