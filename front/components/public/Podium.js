import Link from "next/link";
import { cn, formatNumber, formatPercent } from "@/lib/format";
import ParticipantLogo from "./ParticipantLogo";

const STYLES = {
  1: { height: "h-40 sm:h-48", ring: "ring-gold-300", medal: "from-gold-200 via-gold-400 to-gold-600", label: "Champion", order: "order-2" },
  2: { height: "h-28 sm:h-36", ring: "ring-slate-300", medal: "from-slate-100 via-slate-300 to-slate-400", label: "2nd", order: "order-1" },
  3: { height: "h-20 sm:h-28", ring: "ring-[#c98b55]", medal: "from-[#ecc49c] via-[#c48a52] to-[#8c5a2e]", label: "3rd", order: "order-3" },
};

/** Lets long domain-style names (e.g. BANGLANEWS24.COM) wrap after the dot rather than mid-word. */
const breakable = (name) => name.replace(/\./g, ".\u200B");

/** Premium top-three podium. entries: leaderboard entries (first 3). */
export default function Podium({ entries = [], showCounts = true }) {
  const top = entries.slice(0, 3).filter((e) => e.votes === null || e.votes > 0);
  if (top.length === 0) {
    return (
      <div className="rounded-2xl border border-white/10 bg-white/5 px-6 py-12 text-center text-white/70">
        <p className="font-display text-2xl text-white">The podium awaits its champions</p>
        <p className="mt-2 text-sm">Be among the first to vote — rankings appear as soon as votes are counted.</p>
      </div>
    );
  }
  return (
    <div className="grid grid-cols-3 items-end gap-2 sm:gap-6">
      {top.map((e, i) => {
        const place = i + 1;
        const s = STYLES[place];
        return (
          <div key={e.participant.id} className={cn("flex flex-col items-center animate-fade-up", s.order)} style={{ animationDelay: `${(3 - place) * 120}ms` }}>
            <Link href={`/participants/${e.participant.slug}`} className="group flex flex-col items-center text-center">
              <div className={cn("relative rounded-2xl ring-4", s.ring, place === 1 && "animate-float")}>
                {place === 1 && <span className="absolute -top-6 left-1/2 -translate-x-1/2 text-2xl" aria-hidden="true">👑</span>}
                <ParticipantLogo participant={e.participant} size={place === 1 ? "xl" : "lg"} />
              </div>
              <p className="mt-3 line-clamp-2 max-w-[10rem] text-xs font-bold text-white [overflow-wrap:anywhere] group-hover:text-gold-300 sm:text-sm">{breakable(e.participant.name)}</p>
              <p className="text-[11px] text-white/60">{e.participant.category.name}</p>
              {showCounts && (
                <p className="mt-1 text-sm font-semibold text-gold-300">
                  {formatNumber(e.votes)} <span className="text-xs font-normal text-white/60">· {formatPercent(e.percentage)}</span>
                </p>
              )}
            </Link>
            <div className={cn("mt-3 flex w-full items-start justify-center rounded-t-xl bg-gradient-to-b pt-3 shadow-inner", s.height, s.medal)}>
              <span className="font-display text-3xl font-extrabold text-navy-950/80 sm:text-5xl">{place}</span>
            </div>
          </div>
        );
      })}
    </div>
  );
}
