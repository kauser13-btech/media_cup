"use client";

import { useCompetition } from "./CompetitionProvider";

export default function RulesSummary() {
  const { competition } = useCompetition();
  const r = competition?.rules;
  if (!r) return null;
  const items = [
    ["Vote limit", r.vote_mode === "per_participant" ? "One vote per mobile number for each participant" : "One vote per mobile number for the whole competition"],
    ["Mobile verification", r.otp_required ? `Required — ${r.otp_length}-digit SMS code` : "Not required"],
    ["Security check", r.number_captcha_enabled ? `Type the ${r.number_captcha_length}-digit number shown in an image` : r.captcha_enabled ? "Cloudflare Turnstile" : "None"],
    ["Email address", r.email_required ? "Required" : "Optional"],
    ["Voting window", competition.starts_at || competition.ends_at ? `${competition.starts_at ? new Date(competition.starts_at).toLocaleString("en-GB", { timeZone: "Asia/Dhaka" }) : "Open"} → ${competition.ends_at ? new Date(competition.ends_at).toLocaleString("en-GB", { timeZone: "Asia/Dhaka" }) : "Until further notice"} (Dhaka time)` : "Until further notice"],
  ];
  return (
    <dl className="grid gap-3 sm:grid-cols-2">
      {items.map(([k, v]) => (
        <div key={k} className="rounded-xl border border-gold-200 bg-gold-50/50 p-4">
          <dt className="text-xs font-semibold uppercase tracking-wider text-gold-800">{k}</dt>
          <dd className="mt-1 text-sm font-medium text-navy-900">{v}</dd>
        </div>
      ))}
    </dl>
  );
}
