"use client";

import { useState } from "react";
import { HorizontalBarChart, VotesByDateChart, VotesByHourChart } from "@/components/admin/Charts";
import ExportMenu from "@/components/admin/ExportMenu";
import KpiCard from "@/components/admin/KpiCard";
import PageHeader from "@/components/admin/PageHeader";
import Badge from "@/components/ui/Badge";
import Card, { CardHeader } from "@/components/ui/Card";
import DataTable from "@/components/ui/DataTable";
import { ErrorState, LoadingState } from "@/components/ui/States";
import { useAdminApi, useAdminAuth } from "@/lib/adminAuth";
import { formatNumber, formatPercent, shortDate } from "@/lib/format";
import { useAsync } from "@/lib/hooks";

function todayDhaka() {
  return new Intl.DateTimeFormat("en-CA", { timeZone: "Asia/Dhaka" }).format(new Date());
}

export default function ReportsView() {
  const api = useAdminApi();
  const { can } = useAdminAuth();
  const [range, setRange] = useState({ from: "", to: "" });
  const [hourDate, setHourDate] = useState(todayDhaka);
  const overview = useAsync(() => api.get("/reports/overview"), [api]);
  const votes = useAsync(() => api.get("/reports/votes", { from: range.from, to: range.to, date: hourDate }), [api, range.from, range.to, hourDate]);
  const participants = useAsync(() => api.get("/reports/participants"), [api]);

  if (overview.loading && !overview.data) return <LoadingState />;
  if (overview.error) return <ErrorState error={overview.error} onRetry={overview.reload} />;
  const k = overview.data.kpis;
  const canExport = can("reports.export");
  const totalDays = votes.data?.daily ?? [];
  const peak = totalDays.reduce((m, d) => (d.votes > (m?.votes ?? -1) ? d : m), null);

  return (
    <>
      <PageHeader title="Reports & analytics" subtitle="All figures count valid votes unless stated otherwise. Times are in Dhaka time (UTC+6)." />

      <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <KpiCard label="Valid votes" value={k.total_votes} accent />
        <KpiCard label="Invalidated votes" value={k.invalidated_votes} hint={k.total_votes + k.invalidated_votes ? `${formatPercent((k.invalidated_votes / (k.total_votes + k.invalidated_votes)) * 100)} of all votes` : undefined} />
        <KpiCard label="Verified voters" value={k.total_verified_voters} />
        <KpiCard label="Peak day" value={peak && peak.votes ? `${shortDate(peak.date)}` : "—"} hint={peak?.votes ? `${formatNumber(peak.votes)} votes` : undefined} />
      </div>

      <Card className="mt-6">
        <CardHeader
          title="Voting trend"
          subtitle="Daily valid and invalidated votes"
          actions={
            <>
              <input type="date" aria-label="From" value={range.from} onChange={(e) => setRange({ ...range, from: e.target.value })} className="h-8 rounded-lg border border-slate-300 px-2 text-xs" />
              <input type="date" aria-label="To" value={range.to} onChange={(e) => setRange({ ...range, to: e.target.value })} className="h-8 rounded-lg border border-slate-300 px-2 text-xs" />
              {canExport && <ExportMenu query={{ type: "daily", ...range }} label="Daily" />}
            </>
          }
        />
        <div className="p-4">{votes.error ? <ErrorState error={votes.error} /> : votes.data ? <VotesByDateChart data={votes.data.daily} /> : <LoadingState />}</div>
      </Card>

      <div className="mt-6 grid gap-6 xl:grid-cols-2">
        <Card>
          <CardHeader title="Hourly activity" actions={<input type="date" aria-label="Day" value={hourDate} onChange={(e) => setHourDate(e.target.value)} className="h-8 rounded-lg border border-slate-300 px-2 text-xs" />} />
          <div className="p-4">{votes.data ? <VotesByHourChart data={votes.data.hourly} /> : <LoadingState />}</div>
        </Card>
        <Card>
          <CardHeader title="Votes by category" actions={canExport && <ExportMenu query={{ type: "categories" }} label="Categories" />} />
          <div className="p-4"><HorizontalBarChart data={overview.data.votes_by_category} labelKey="category" /></div>
        </Card>
        <Card className="xl:col-span-2">
          <CardHeader title="Newly verified voters" subtitle="Last 14 days" />
          <div className="p-4">
            <VotesByDateChart data={overview.data.verified_voters_by_date.map((d) => ({ date: d.date, votes: d.verified_voters }))} showInvalid={false} height={200} />
          </div>
        </Card>
      </div>

      <Card className="mt-6">
        <CardHeader title="Votes by participant" actions={canExport && <ExportMenu query={{ type: "participants" }} label="Participants" />} />
        <DataTable
          rows={participants.data?.map((r) => ({ ...r, id: r.participant_id }))} loading={participants.loading} error={participants.error} onRetry={participants.reload}
          columns={[
            { key: "rank", header: "Rank", render: (r) => (r.valid_votes ? `#${r.rank}` : "—") },
            { key: "name", header: "Participant", render: (r) => <span className="font-semibold text-navy-900">{r.name}</span> },
            { key: "category", header: "Category" },
            { key: "valid_votes", header: "Valid", className: "tabular-nums font-semibold", render: (r) => formatNumber(r.valid_votes) },
            { key: "invalidated_votes", header: "Invalidated", className: "tabular-nums", render: (r) => formatNumber(r.invalidated_votes) },
            { key: "votes_today", header: "Today", className: "tabular-nums", render: (r) => formatNumber(r.votes_today) },
            { key: "percentage", header: "Share", render: (r) => formatPercent(r.percentage) },
            { key: "status", header: "", render: (r) => (!r.is_active ? <Badge>Inactive</Badge> : !r.voting_enabled ? <Badge tone="amber">Voting off</Badge> : null) },
          ]}
        />
      </Card>
    </>
  );
}
