import Link from "next/link";
import Badge from "@/components/ui/Badge";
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
      className={cn("group relative flex flex-col overflow-hidden rounded-2xl border border-slate-200/80 bg-white shadow-card transition-all duration-300 hover:-translate-y-1 hover:border-gold-300 hover:shadow-xl", className)}
      style={style}
    >
      <div className="absolute inset-x-0 top-0 h-1 bg-gradient-to-r from-navy-700 via-gold-400 to-navy-700 opacity-0 transition-opacity group-hover:opacity-100" />
      <div className="flex items-start gap-4 p-5">
        <ParticipantLogo participant={p} size="lg" />
        <div className="min-w-0 flex-1">
          <div className="flex items-center justify-between gap-2">
            <Badge tone="navy">{p.category.name}</Badge>
            <RankBadge rank={p.rank} votes={p.votes ?? 1} />
          </div>
          <h3 className="mt-2 truncate font-sans text-base font-bold text-navy-950" title={p.name}>
            <Link href={`/participants/${p.slug}`} className="after:absolute after:inset-0 focus:outline-none">{p.name}</Link>
          </h3>
          {!p.voting_enabled && <p className="mt-1 text-xs font-medium text-amber-700">Voting disabled for this participant</p>}
        </div>
      </div>
      {showCounts && (
        <div className="mx-5 mb-4">
          <div className="flex items-baseline justify-between text-sm">
            <span className="font-semibold text-navy-900">{formatNumber(p.votes)} <span className="font-normal text-slate-500">{p.votes === 1 ? "vote" : "votes"}</span></span>
            <span className="flex items-center gap-2 text-slate-500">
              <RankChange value={p.rank_change} />
              {formatPercent(p.percentage)}
            </span>
          </div>
          <VoteBar className="mt-2" votes={p.votes} leaderVotes={leaderVotes} rank={p.rank} label={`${p.name}: ${p.votes} votes`} />
        </div>
      )}
      <div className="relative z-10 mt-auto border-t border-slate-100 p-4">
        <Button href={canVote ? `/vote/${p.slug}` : undefined} disabled={!canVote} variant={canVote ? "gold" : "outline"} className="w-full">
          {canVote ? "Vote" : p.voting_enabled ? "Voting closed" : "Voting unavailable"}
        </Button>
      </div>
    </article>
  );
}

export function ParticipantCardSkeleton() {
  return (
    <div className="rounded-2xl border border-slate-200/80 bg-white p-5 shadow-card">
      <div className="flex gap-4">
        <div className="skeleton h-20 w-20 rounded-xl" />
        <div className="flex-1 space-y-2">
          <div className="skeleton h-4 w-20" />
          <div className="skeleton h-5 w-36" />
        </div>
      </div>
      <div className="skeleton mt-5 h-2 w-full" />
      <div className="skeleton mt-5 h-10 w-full" />
    </div>
  );
}
