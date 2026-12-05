"use client";

import Link from "next/link";
import { useParams } from "next/navigation";
import Badge from "@/components/ui/Badge";
import Button from "@/components/ui/Button";
import { ErrorState, LoadingState } from "@/components/ui/States";
import { publicApi } from "@/lib/api";
import { COMPETITION_SLUG } from "@/lib/config";
import { formatNumber, formatPercent } from "@/lib/format";
import { useAsync } from "@/lib/hooks";
import { useCompetition } from "./CompetitionProvider";
import { RankChange } from "./ParticipantCard";
import ParticipantLogo from "./ParticipantLogo";
import VotingStatus from "./VotingStatus";

export default function ParticipantDetailView({ initialResponse = null }) {
  const { slug } = useParams();
  const { competition } = useCompetition();
  const { data, loading, error, reload } = useAsync(
    () => publicApi.participant(slug, COMPETITION_SLUG),
    [slug],
    { interval: 20000, initialData: initialResponse?.data ?? null },
  );
  const showCounts = competition?.leaderboard?.show_vote_counts ?? true;

  if (loading && !data) return <LoadingState className="pt-40" label="Loading participant…" />;
  if (error) {
    return (
      <div className="pt-32">
        <ErrorState title={error.status === 404 ? "Participant not found" : "Could not load participant"} error={error} onRetry={error.status === 404 ? undefined : reload} />
        <div className="mb-20 text-center"><Button href="/participants" variant="outline">Back to participants</Button></div>
      </div>
    );
  }

  const p = data.participant;
  const voting = data.competition.voting;
  const canVote = voting.is_open && p.can_vote;

  return (
    <>
      <section className="bg-navy-radial pb-24 pt-28 text-white sm:pt-36">
        <div className="container-page">
          <nav className="text-sm text-white/60" aria-label="Breadcrumb">
            <Link href="/participants" className="hover:text-gold-300">Participants</Link> <span aria-hidden="true">/</span> <span className="text-white">{p.name}</span>
          </nav>
          <div className="mt-8 flex flex-col items-start gap-6 sm:flex-row sm:items-center">
            <ParticipantLogo participant={p} size="xl" className="ring-4 ring-gold-400/50" />
            <div>
              <div className="flex flex-wrap items-center gap-2">
                <Badge tone="gold">{p.category.name}</Badge>
                <VotingStatus state={voting.state} className="!bg-white/10 !text-white !ring-white/20" />
              </div>
              <h1 className="mt-3 font-display text-4xl font-bold sm:text-5xl">{p.name}</h1>
              {p.website_url && (
                <a href={p.website_url} target="_blank" rel="noopener noreferrer nofollow" className="mt-2 inline-block text-sm text-gold-300 hover:underline">
                  {p.website_url.replace(/^https?:\/\//, "")} ↗
                </a>
              )}
            </div>
          </div>
        </div>
      </section>
      <section className="container-page -mt-14 pb-20">
        <div className="grid gap-6 lg:grid-cols-[1fr_360px]">
          <div className="rounded-2xl border border-slate-200 bg-white p-6 shadow-card sm:p-8">
            <h2 className="font-sans text-lg font-bold text-navy-900">About {p.name}</h2>
            <p className="mt-3 whitespace-pre-line leading-relaxed text-slate-600">{p.description || "No description has been provided yet."}</p>
          </div>
          <aside className="rounded-2xl border border-gold-200 bg-white p-6 shadow-card">
            <dl className="grid grid-cols-2 gap-4">
              <div className="rounded-xl bg-navy-50 p-4 text-center">
                <dt className="text-xs font-semibold uppercase tracking-wider text-slate-500">Current rank</dt>
                <dd className="mt-1 font-display text-3xl font-bold text-navy-900">{p.rank && (p.votes ?? 1) > 0 ? `#${p.rank}` : "—"}</dd>
                <dd className="mt-1"><RankChange value={p.rank_change} /></dd>
              </div>
              <div className="rounded-xl bg-gold-50 p-4 text-center">
                <dt className="text-xs font-semibold uppercase tracking-wider text-slate-500">Total votes</dt>
                <dd className="mt-1 font-display text-3xl font-bold text-navy-900">{showCounts ? formatNumber(p.votes) : "—"}</dd>
                {showCounts && <dd className="mt-1 text-xs text-slate-500">{formatPercent(p.percentage)} of all votes</dd>}
              </div>
            </dl>
            <div className="mt-6">
              {canVote ? (
                <Button href={`/vote/${p.slug}`} variant="gold" size="lg" className="w-full">Vote for {p.name}</Button>
              ) : (
                <>
                  <Button disabled variant="outline" size="lg" className="w-full">Voting unavailable</Button>
                  <p className="mt-3 text-center text-sm text-slate-500">
                    {!p.voting_enabled ? "Voting has been disabled for this participant. Existing votes remain counted." : voting.message || "Voting is currently closed."}
                  </p>
                </>
              )}
            </div>
            <Button href="/leaderboard" variant="ghost" className="mt-3 w-full">See the full leaderboard →</Button>
          </aside>
        </div>
      </section>
    </>
  );
}
