"use client";

import Link from "next/link";
import { HorizontalBarChart, VotesByDateChart, VotesByHourChart } from "@/components/admin/Charts";
import KpiCard from "@/components/admin/KpiCard";
import PageHeader from "@/components/admin/PageHeader";
import VotingStatus from "@/components/public/VotingStatus";
import Badge from "@/components/ui/Badge";
import Button from "@/components/ui/Button";
import Card, { CardHeader } from "@/components/ui/Card";
import { EmptyState, ErrorState, LoadingState } from "@/components/ui/States";
import { useAdminApi, useAdminAuth } from "@/lib/adminAuth";
import { formatDateTime, formatNumber, timeAgo } from "@/lib/format";
import { useAsync } from "@/lib/hooks";

export default function DashboardView() {
  const api = useAdminApi();
  const { can } = useAdminAuth();
  const { data, loading, error, reload } = useAsync(() => api.get("/dashboard"), [api], { interval: 30000 });

  if (loading && !data) return <LoadingState label="Loading dashboard…" />;
  if (error) return <ErrorState error={error} onRetry={reload} />;
  const k = data.kpis;

  return (
    <>
      <PageHeader
        title="Dashboard"
        subtitle={`Live overview · updated ${formatDateTime(data.generated_at, { day: undefined, month: undefined, year: undefined, second: "2-digit" })}`}
        actions={
          <>
            <VotingStatus state={k.voting.state} />
            {can("voting.control") && <Button href="/admin/settings" variant="outline" size="sm">Voting controls</Button>}
          </>
        }
      />
      {k.voting.message && <p className="mb-6 rounded-xl bg-amber-50 px-4 py-3 text-sm text-amber-800 ring-1 ring-amber-200">{k.voting.message}</p>}

      <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-3 2xl:grid-cols-6">
        <KpiCard label="Total valid votes" value={k.total_votes} icon="✓" accent hint={`${formatNumber(k.invalidated_votes)} invalidated`} />
        <KpiCard label="Verified voters" value={k.total_verified_voters} icon="☺" />
        <KpiCard label="Participants" value={k.total_participants} icon="◈" />
        <KpiCard label="Votes today" value={k.votes_today} icon="◷" />
        <KpiCard label="Votes this week" value={k.votes_this_week} icon="▤" />
        <KpiCard label="Voting status"><span className="font-sans text-xl capitalize">{k.voting.state.replace("_", " ")}</span></KpiCard>
      </div>

      <div className="mt-6 grid gap-6 xl:grid-cols-2">
        <Card>
          <CardHeader title="Votes by date" subtitle="Last 14 days (Dhaka time)" />
          <div className="p-4"><VotesByDateChart data={data.votes_by_date} /></div>
        </Card>
        <Card>
          <CardHeader title="Votes by hour" subtitle="Today (Dhaka time)" />
          <div className="p-4"><VotesByHourChart data={data.votes_by_hour} /></div>
        </Card>
        <Card>
          <CardHeader title="Votes by category" />
          <div className="p-4">
            {data.votes_by_category.some((c) => c.votes > 0) ? <HorizontalBarChart data={data.votes_by_category} labelKey="category" /> : <EmptyState title="No votes yet" />}
          </div>
        </Card>
        <Card>
          <CardHeader title="Top 10 participants" actions={<Link href="/admin/leaderboard" className="text-sm font-medium text-navy-700 hover:underline">Full leaderboard →</Link>} />
          <div className="p-4">
            {data.top_participants.some((p) => p.valid_votes > 0) ? (
              <HorizontalBarChart data={data.top_participants} labelKey="name" valueKey="valid_votes" />
            ) : (
              <EmptyState title="No votes yet" />
            )}
          </div>
        </Card>
      </div>

      {data.recent_activity && (
        <Card className="mt-6">
          <CardHeader title="Recent voting activity" actions={<Link href="/admin/votes" className="text-sm font-medium text-navy-700 hover:underline">All votes →</Link>} />
          {data.recent_activity.length === 0 ? (
            <EmptyState title="No votes yet" message="Votes will appear here in real time." />
          ) : (
            <ul className="divide-y divide-slate-100">
              {data.recent_activity.map((a) => (
                <li key={a.id}>
                  <Link href={`/admin/votes/${a.id}`} className="flex items-center justify-between gap-4 px-5 py-3 text-sm hover:bg-slate-50">
                    <span className="min-w-0">
                      <span className="block truncate font-medium text-navy-900">{a.voter} <span className="font-normal text-slate-400">({a.phone})</span></span>
                      <span className="block truncate text-slate-500">voted for <strong className="text-navy-800">{a.participant}</strong></span>
                    </span>
                    <span className="flex shrink-0 items-center gap-3">
                      <Badge tone={a.status === "valid" ? "green" : "red"}>{a.status}</Badge>
                      <span className="w-16 text-right text-xs text-slate-400">{timeAgo(a.voted_at)}</span>
                    </span>
                  </Link>
                </li>
              ))}
            </ul>
          )}
        </Card>
      )}
    </>
  );
}
