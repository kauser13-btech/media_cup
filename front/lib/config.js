function parseCacheSeconds(value, fallback = 30) {
  if (value === undefined || value === null || value === "") return fallback;
  const parsed = Number.parseInt(String(value), 10);
  return Number.isFinite(parsed) && parsed >= 0 ? parsed : fallback;
}

export const API_URL = (process.env.NEXT_PUBLIC_API_URL || "http://localhost:8000/api/v1").replace(/\/$/, "");
export const COMPETITION_SLUG = process.env.NEXT_PUBLIC_COMPETITION_SLUG || "abg-media-cup";
export const DISPLAY_TIMEZONE = "Asia/Dhaka";
export const CACHE_SECONDS = parseCacheSeconds(
  process.env.CACHE_SECONDS ?? process.env.NEXT_PUBLIC_CACHE_SECONDS,
  30,
);
