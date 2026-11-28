import { DISPLAY_TIMEZONE } from "./config";

const nf = new Intl.NumberFormat("en-US");

export function formatNumber(n) {
  if (n === null || n === undefined) return "—";
  return nf.format(n);
}

export function compactNumber(n) {
  if (n === null || n === undefined) return "—";
  return new Intl.NumberFormat("en-US", { notation: "compact", maximumFractionDigits: 1 }).format(n);
}

export function formatPercent(p, digits = 1) {
  if (p === null || p === undefined) return "—";
  return `${Number(p).toFixed(digits)}%`;
}

export function formatDateTime(iso, opts = {}) {
  if (!iso) return "—";
  return new Intl.DateTimeFormat("en-GB", {
    timeZone: DISPLAY_TIMEZONE,
    day: "2-digit",
    month: "short",
    year: "numeric",
    hour: "2-digit",
    minute: "2-digit",
    ...opts,
  }).format(new Date(iso));
}

export function formatDate(iso) {
  if (!iso) return "—";
  return new Intl.DateTimeFormat("en-GB", { timeZone: DISPLAY_TIMEZONE, day: "2-digit", month: "short", year: "numeric" }).format(new Date(iso));
}

export function shortDate(isoDate) {
  // "2026-11-28" -> "28 Nov"
  const [y, m, d] = isoDate.split("-").map(Number);
  return new Intl.DateTimeFormat("en-GB", { day: "2-digit", month: "short", timeZone: "UTC" }).format(Date.UTC(y, m - 1, d));
}

export function timeAgo(iso) {
  if (!iso) return "—";
  const s = Math.round((Date.now() - new Date(iso).getTime()) / 1000);
  if (s < 60) return `${Math.max(s, 0)}s ago`;
  if (s < 3600) return `${Math.floor(s / 60)}m ago`;
  if (s < 86400) return `${Math.floor(s / 3600)}h ago`;
  return `${Math.floor(s / 86400)}d ago`;
}

/** Converts an ISO timestamp to the value expected by <input type="datetime-local"> in Dhaka time. */
export function toLocalInput(iso) {
  if (!iso) return "";
  const parts = new Intl.DateTimeFormat("en-CA", {
    timeZone: DISPLAY_TIMEZONE, year: "numeric", month: "2-digit", day: "2-digit", hour: "2-digit", minute: "2-digit", hour12: false,
  }).formatToParts(new Date(iso));
  const get = (t) => parts.find((p) => p.type === t)?.value;
  return `${get("year")}-${get("month")}-${get("day")}T${get("hour") === "24" ? "00" : get("hour")}:${get("minute")}`;
}

/** Converts a datetime-local value (Dhaka time, UTC+6) to ISO-8601 with offset. */
export function fromLocalInput(value) {
  return value ? `${value}:00+06:00` : null;
}

export function initials(name = "") {
  const words = name.replace(/[^\p{L}\p{N}\s]/gu, " ").split(/\s+/).filter(Boolean);
  if (words.length === 0) return "?";
  if (words.length === 1) return words[0].slice(0, 2).toUpperCase();
  return (words[0][0] + words[words.length - 1][0]).toUpperCase();
}

export function cn(...classes) {
  return classes.filter(Boolean).join(" ");
}
