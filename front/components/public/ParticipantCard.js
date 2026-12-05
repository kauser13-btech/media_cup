import Link from "next/link";
import Button from "@/components/ui/Button";
import { cn, formatNumber, formatPercent } from "@/lib/format";
import ParticipantLogo from "./ParticipantLogo";
import VoteBar from "./VoteBar";

export function RankChange({ value, light = false }) {
  if (!value) return <span className={cn("text-xs", light ? "text-white/40" : "text-slate-400")} aria-label="No rank change">—</span>;
  const up = value > 0;
  return (
    <span className={cn("inline-flex items-center gap-0.5 text-xs font-semibold", up ? "text-emerald-600" : "text-red-500")} aria-label={`${up ? "Up" : "Down"} ${Math.abs(value)} places`}>
      {up ? "▲" : "▼"} {Math.abs(value)}
    </span>
  );
}

export function RankBadge({ rank, votes }) {
  if (!rank || !votes) return <span className="text-xs font-medium text-slate-400">Unranked</span>;
  const medal = rank === 1 ? "from-gold-200 to-gold-500 text-navy-950" : rank === 2 ? "from-slate-100 to-slate-300 text-navy-900" : rank === 3 ? "from-[#e8b98b] to-[#a8683a] text-navy-950" : "from-navy-700 to-navy-900 text-white";
  return (
    <span className={cn("inline-flex h-7 min-w-7 items-center justify-center rounded-full bg-gradient-to-b px-2 text-xs font-bold shadow-sm", medal)}>#{rank}</span>
  );
}

export default function ParticipantCard({ participant: p, votingOpen, showCounts = true, leaderVotes, className, style }) {
  const canVote = votingOpen && p.can_vote;
  return (
    <article
      className={cn("group relative flex flex-col overflow-hidden rounded-xl border border-slate-200/80 bg-white shadow-card transition-all duration-300 hover:-translate-y-0.5 hover:border-gold-300 hover:shadow-lg", className)}
      style={style}
    >
      <div className="absolute inset-x-0 top-0 h-0.5 bg-gradient-to-r from-navy-700 via-gold-400 to-navy-700 opacity-0 transition-opacity group-hover:opacity-100" />
      <div className="flex items-center gap-3 p-3.5">
        <ParticipantLogo participant={p} size="md" />
        <div className="min-w-0 flex-1">
          <div className="flex items-center justify-between gap-2">
            <h3 className="truncate font-sans text-sm font-bold text-navy-950" title={p.name}>
              <Link href={`/participants/${p.slug}`} className="after:absolute after:inset-0 focus:outline-none">{p.name}</Link>
            </h3>
            <RankBadge rank={p.rank} votes={p.votes ?? 1} />
          </div>
          {!p.voting_enabled && <p className="mt-1 text-xs font-medium text-amber-700">Voting disabled for this participant</p>}
        </div>
      </div>
      {showCounts && (
        <div className="mx-3.5 mb-3">
          <div className="flex items-baseline justify-between text-xs">
            <span className="font-semibold text-navy-900">{formatNumber(p.votes)} <span className="font-normal text-slate-500">{p.votes === 1 ? "vote" : "votes"}</span></span>
            <span className="flex items-center gap-1.5 text-slate-500">
              <RankChange value={p.rank_change} />
              {formatPercent(p.percentage)}
            </span>
          </div>
          <VoteBar className="mt-1.5" votes={p.votes} leaderVotes={leaderVotes} rank={p.rank} label={`${p.name}: ${p.votes} votes`} />
        </div>
      )}
      <div className="relative z-10 mt-auto border-t border-slate-100 p-2.5">
        <Button href={canVote ? `/vote/${p.slug}` : undefined} disabled={!canVote} variant={canVote ? "gold" : "outline"} size="sm" className="w-full">
          {canVote ? "Vote" : p.voting_enabled ? "Voting closed" : "Voting unavailable"}
        </Button>
      </div>
    </article>
  );
}

export function ParticipantCardSkeleton() {
  return (
    <div className="rounded-xl border border-slate-200/80 bg-white p-3.5 shadow-card">
      <div className="flex items-center gap-3">
        <div className="skeleton h-14 w-14 shrink-0 rounded-xl" />
        <div className="flex-1 space-y-2">
          <div className="skeleton h-4 w-32" />
        </div>
      </div>
      <div className="skeleton mt-3 h-2 w-full" />
      <div className="skeleton mt-3 h-8 w-full" />
    </div>
  );
}
