import { cn } from "@/lib/format";

/*
 * Vote progress bar, scaled relative to the leader (first place = full bar) so the
 * differences between participants are actually visible. The percentage label next to
 * it still shows the share of all votes.
 *
 * Colours: navy-500 (#2f53a0, validated ≥3:1 on white) for the field, metallic tones
 * for the top three to echo the podium.
 */
const FILLS = {
  1: "from-gold-400 to-gold-600",
  2: "from-slate-400 to-slate-500",
  3: "from-[#c98b55] to-[#9a5f30]",
  default: "from-navy-400 to-navy-600",
};

export function barWidth(votes, leaderVotes) {
  if (!votes || !leaderVotes) return 0;
  return Math.max(3, Math.min(100, Math.round((votes / leaderVotes) * 100)));
}

export default function VoteBar({ votes, leaderVotes, rank, className, label }) {
  const width = barWidth(votes, leaderVotes);
  const fill = votes ? FILLS[rank] ?? FILLS.default : FILLS.default;
  return (
    <div
      className={cn("h-2 overflow-hidden rounded-full bg-slate-200", className)}
      role="meter"
      aria-valuemin={0}
      aria-valuemax={leaderVotes || 0}
      aria-valuenow={votes || 0}
      aria-label={label ?? `${votes ?? 0} votes, relative to the leader`}
    >
      <div className={cn("h-full rounded-full bg-gradient-to-r transition-[width] duration-700 ease-out", fill)} style={{ width: `${width}%` }} />
    </div>
  );
}
