import { cacheLife, cacheTag } from "next/cache";
import { API_URL, CACHE_SECONDS, COMPETITION_SLUG } from "./config";

function buildServerUrl(path, query) {
  const url = new URL(API_URL + (path.startsWith("/") ? path : `/${path}`));
  if (query) {
    Object.entries(query)
      .filter(([, v]) => v !== undefined && v !== null && v !== "")
      .sort(([a], [b]) => a.localeCompare(b))
      .forEach(([k, v]) => url.searchParams.set(k, String(v)));
  }
  return url.toString();
}

async function rawServerFetch(url, { noStore = false } = {}) {
  const response = await fetch(url, {
    ...(noStore ? { cache: "no-store" } : {}),
    headers: { Accept: "application/json" },
  });
  const json = await response.json().catch(() => null);
  if (!response.ok || json?.success === false) {
    throw new Error(json?.message || `Server fetch failed (${response.status})`);
  }
  return json ?? { data: null };
}

async function cachedServerFetch(url, tag, ttl) {
  "use cache";
  cacheLife({
    stale: ttl,
    revalidate: ttl,
    expire: Math.max(ttl * 10, 3600),
  });
  if (tag) cacheTag(tag);
  return rawServerFetch(url);
}

/**
 * Fetches a public endpoint on the server using the cache TTL from .env.local
 * (NEXT_PUBLIC_CACHE_SECONDS / CACHE_SECONDS). Returns null on error so pages
 * gracefully fall back to client-side loading/error states.
 */
async function safeServerFetch(path, { query, tag } = {}) {
  const url = buildServerUrl(path, query);
  try {
    if (CACHE_SECONDS <= 0) {
      return await rawServerFetch(url, { noStore: true });
    }
    return await cachedServerFetch(url, tag, CACHE_SECONDS);
  } catch {
    return null;
  }
}

export const serverPublicApi = {
  competition: (slug = COMPETITION_SLUG) =>
    safeServerFetch(`/competitions/${slug}`, { tag: `competition:${slug}` }),
  participants: (slug = COMPETITION_SLUG, query) =>
    safeServerFetch(`/competitions/${slug}/participants`, { query, tag: `participants:${slug}` }),
  participant: (slug, competition = COMPETITION_SLUG) =>
    safeServerFetch(`/participants/${slug}`, { query: { competition }, tag: `participant:${slug}` }),
  leaderboard: (slug = COMPETITION_SLUG, query) =>
    safeServerFetch(`/competitions/${slug}/leaderboard`, { query, tag: `leaderboard:${slug}` }),
};
