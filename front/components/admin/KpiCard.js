import { cn, formatNumber } from "@/lib/format";

export default function KpiCard({ label, value, hint, icon, accent = false, children }) {
  return (
    <div className={cn("relative overflow-hidden rounded-2xl border bg-white p-5 shadow-card", accent ? "border-gold-300" : "border-slate-200/80")}>
      {accent && <div className="absolute inset-x-0 top-0 h-1 bg-gradient-to-r from-gold-300 to-gold-600" />}
      <div className="flex items-start justify-between">
        <p className="text-xs font-semibold uppercase tracking-wider text-slate-500">{label}</p>
        {icon && <span className="flex h-9 w-9 items-center justify-center rounded-lg bg-navy-50 text-navy-600" aria-hidden="true">{icon}</span>}
      </div>
      <div className="mt-2 font-display text-3xl font-bold tabular-nums text-navy-950">{children ?? (value === undefined ? <span className="skeleton block h-9 w-24" /> : typeof value === "number" ? formatNumber(value) : value)}</div>
      {hint && <p className="mt-1 text-xs text-slate-500">{hint}</p>}
    </div>
  );
}
