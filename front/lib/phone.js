/**
 * Client-side mirror of the backend phone normaliser — for instant feedback only.
 * The server is always the authority.
 */
export function normalizeBdPhone(input) {
  if (!input) return null;
  let digits = String(input).replace(/\D+/g, "");
  if (digits.startsWith("00")) digits = digits.slice(2);
  let m = digits.match(/^(?:880)?(1[3-9]\d{8})$/);
  if (m) return `+880${m[1]}`;
  m = digits.match(/^0(1[3-9]\d{8})$/);
  if (m) return `+880${m[1]}`;
  return null;
}

export function isValidEmail(email) {
  return /^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/.test(String(email || "").trim());
}
