"use client";

import Link from "next/link";
import { useState } from "react";
import { EmptyState, ErrorState, LoadingState } from "@/components/ui/States";
import { publicApi } from "@/lib/api";
import { COMPETITION_SLUG } from "@/lib/config";
import { cn, formatDateTime, formatNumber, formatPercent } from "@/lib/format";
import { useAsync, useDebounced } from "@/lib/hooks";
import { useCompetition } from "./CompetitionProvider";
import PageHero from "./PageHero";
import { RankBadge, RankChange } from "./ParticipantCard";
import ParticipantLogo from "./ParticipantLogo";
import Podium from "./Podium";
import VoteBar from "./VoteBar";
import VotingStatus from "./VotingStatus";

export default function LeaderboardView({ initialResponse = null }) {
  const { competition } = useCompetition();
  const [search, setSearch] = useState("");
  const q = useDebounced(search);
  const refreshMs = (competition?.leaderboard?.refresh_seconds ?? 15) * 1000;

  const { data, loading, error, reload } = useAsync(
    () => publicApi.leaderboard(COMPETITION_SLUG, { search: q }),
    [q],
    { interval: refreshMs, initialData: initialResponse?.data ?? null },
  );
  const showCounts = competition?.leaderboard?.show_vote_counts ?? true;

  const hidden = error?.code === "leaderboard_hidden";
  return (
    <>
      <PageHero eyebrow="Live" title="Leaderboard" subtitle="Real-time rankings based on verified, valid votes only.">
        <div className="mt-6 flex flex-wrap items-center gap-3 text-sm text-white/70">
          {data?.voting && <VotingStatus state={data.voting.state} className="!bg-white/10 !text-white !ring-white/20" />}
          {showCounts && data && <span>Total votes: <strong className="text-white">{formatNumber(data.total_votes)}</strong></span>}
          {data && (
            <span className="flex items-center gap-1.5">
              <span className="h-2 w-2 animate-pulse rounded-full bg-emerald-400" aria-hidden="true" /> Updated {formatDateTime(data.generated_at, { day: undefined, month: undefined, year: undefined, second: "2-digit" })} · refreshes every {Math.round(refreshMs / 1000)}s
            </span>
          )}
        </div>
      </PageHero>

      <section className="container-page py-10">
        {hidden ? (
          <EmptyState title="Leaderboard hidden" message={error.message} icon="🔒" />
        ) : (
          <>
            {error && !hidden ? (
              <ErrorState error={error} onRetry={reload} />
            ) : loading && !data ? (
              <LoadingState label="Loading rankings…" />
            ) : (
              <>
                <div className="bg-navy-radial mt-6 rounded-3xl px-4 pb-0 pt-12 sm:px-10">
                  <h2 className="mb-10 text-center font-display text-2xl font-bold text-white">Top three</h2>
                  <Podium entries={data.podium} showCounts={showCounts} />
                </div>

                <div className="mt-10 flex flex-col justify-between gap-3 sm:flex-row sm:items-center">
                  <h2 className="font-display text-2xl font-bold text-navy-950">Complete ranking</h2>
                  <div className="relative sm:w-72">
                    <label htmlFor="lb-search" className="sr-only">Search the leaderboard</label>
                    <input id="lb-search" type="search" value={search} onChange={(e) => setSearch(e.target.value)} placeholder="Search participant…" className="h-11 w-full rounded-lg border border-slate-300 px-3 text-sm focus:border-navy-500 focus:outline-none focus:ring-2 focus:ring-navy-100" />
                  </div>
                </div>

                {data.entries.length === 0 ? (
                  <EmptyState title="No matching participants" />
                ) : (
                  <ol className="mt-5 space-y-2">
                    {data.entries.map((e) => (
                      <li key={e.participant.id}>
                        <Link
                          href={`/participants/${e.participant.slug}`}
                          className={cn(
                            "flex items-center gap-3 rounded-xl border bg-white px-3 py-3 shadow-sm transition hover:border-gold-300 hover:shadow-md sm:gap-4 sm:px-5",
                            e.rank <= 10 && e.votes !== 0 ? "border-gold-200/70" : "border-slate-200",
                          )}
                        >
                          <span className="w-10 shrink-0 text-center"><RankBadge rank={e.rank} votes={e.votes ?? 1} /></span>
                          <ParticipantLogo participant={e.participant} size="sm" />
                          <span className="min-w-0 flex-1">
                            <span className="block truncate font-semibold text-navy-950">{e.participant.name}</span>
                            <span className="flex items-center gap-2 text-xs text-slate-500">
                              {e.participant.category.name}
                              {!e.voting_enabled && <span className="text-amber-700">· voting disabled</span>}
                            </span>
                          </span>
                          <span className="hidden w-12 text-center sm:block"><RankChange value={e.rank_change} /></span>
                          {showCounts && (
                            <span className="w-24 text-right sm:w-40">
                              <span className="block font-semibold tabular-nums text-navy-900">{formatNumber(e.votes)}</span>
                              <VoteBar className="mt-1 hidden sm:block" votes={e.votes} leaderVotes={data.podium[0]?.votes} rank={e.rank} label={`${e.participant.name}: ${e.votes} votes`} />
                              <span className="text-xs text-slate-500">{formatPercent(e.percentage)}</span>
                            </span>
                          )}
                        </Link>
                      </li>
                    ))}
                  </ol>
                )}
              </>
            )}
          </>
        )}
      </section>
    </>
  );
}
