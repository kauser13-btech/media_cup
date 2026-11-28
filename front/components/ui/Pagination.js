import { cn } from "@/lib/format";

/** meta: { current_page, last_page, total, per_page } */
export default function Pagination({ meta, onPage, className, dark = false }) {
  if (!meta || meta.last_page <= 1) return null;
  const { current_page: page, last_page: last, total, per_page: per } = meta;
  const from = (page - 1) * per + 1;
  const to = Math.min(page * per, total);

  const pages = [];
  for (let p = Math.max(1, page - 2); p <= Math.min(last, page + 2); p++) pages.push(p);

  const btn = (active) =>
    cn(
      "inline-flex h-9 min-w-9 items-center justify-center rounded-lg px-3 text-sm font-medium transition disabled:opacity-40",
      active
        ? "bg-navy-800 text-white"
        : dark
          ? "text-white/80 hover:bg-white/10"
          : "text-navy-700 hover:bg-navy-50",
    );

  return (
    <nav className={cn("flex flex-col items-center justify-between gap-3 sm:flex-row", className)} aria-label="Pagination">
      <p className={cn("text-sm", dark ? "text-white/60" : "text-slate-500")}>
        Showing <span className="font-medium">{from}</span>–<span className="font-medium">{to}</span> of <span className="font-medium">{total}</span>
      </p>
      <div className="flex items-center gap-1">
        <button className={btn(false)} onClick={() => onPage(page - 1)} disabled={page <= 1} aria-label="Previous page">‹</button>
        {pages[0] > 1 && <span className="px-1 text-slate-400">…</span>}
        {pages.map((p) => (
          <button key={p} className={btn(p === page)} onClick={() => onPage(p)} aria-current={p === page ? "page" : undefined}>{p}</button>
        ))}
        {pages[pages.length - 1] < last && <span className="px-1 text-slate-400">…</span>}
        <button className={btn(false)} onClick={() => onPage(page + 1)} disabled={page >= last} aria-label="Next page">›</button>
      </div>
    </nav>
  );
}
