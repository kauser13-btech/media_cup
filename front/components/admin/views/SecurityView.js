"use client";

import Link from "next/link";
import PageHeader from "@/components/admin/PageHeader";
import Badge from "@/components/ui/Badge";
import Card, { CardHeader } from "@/components/ui/Card";
import DataTable from "@/components/ui/DataTable";
import { EmptyState, ErrorState, LoadingState } from "@/components/ui/States";
import { useAdminApi } from "@/lib/adminAuth";
import { formatDateTime } from "@/lib/format";
import { useAsync } from "@/lib/hooks";

const LABELS = {
  otp_failed: "Incorrect OTP",
  otp_locked: "OTP locked (max attempts)",
  rate_limited: "Rate limit hit",
  blocked_phone_attempt: "Blocked number attempt",
  duplicate_vote_attempt: "Duplicate vote attempt",
  captcha_failed: "CAPTCHA failed",
  high_ip_vote_volume: "High vote volume from one IP",
  admin_login_failed: "Failed admin login",
};
const severityTone = { low: "gray", medium: "amber", high: "red" };

export default function SecurityView() {
  const api = useAdminApi();
  const { data, loading, error, reload } = useAsync(() => api.get("/reports/suspicious"), [api], { interval: 30000 });
  if (loading && !data) return <LoadingState />;
  if (error) return <ErrorState error={error} onRetry={reload} />;

  return (
    <>
      <PageHeader title="Suspicious activity" subtitle="Automatically recorded security events from the last 7 days. Investigate, then block numbers or invalidate votes as needed." />
      <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        {data.events_by_type.length === 0 ? (
          <Card className="sm:col-span-2 xl:col-span-4"><EmptyState title="No suspicious activity" message="Nothing has been flagged in the last 7 days." icon="✓" /></Card>
        ) : (
          data.events_by_type.map((e) => (
            <div key={e.type} className="rounded-2xl border border-slate-200 bg-white p-5 shadow-card">
              <p className="text-xs font-semibold uppercase tracking-wider text-slate-500">{LABELS[e.type] ?? e.type}</p>
              <p className="mt-2 font-display text-3xl font-bold text-navy-950">{e.count}</p>
            </div>
          ))
        )}
      </div>

      <Card className="mt-6">
        <CardHeader title="IP addresses with multiple votes" subtitle="Shared networks (offices, mobile carriers) can be legitimate — review patterns before acting." />
        <DataTable
          rows={data.top_vote_ips.map((r) => ({ ...r, id: r.ip_address }))}
          empty={<EmptyState title="No repeated IP addresses" />}
          columns={[
            { key: "ip_address", header: "IP address", className: "font-mono", render: (r) => <Link className="text-navy-700 hover:underline" href={`/admin/votes?ip=${r.ip_address}`}>{r.ip_address}</Link> },
            { key: "votes", header: "Votes (7d)", className: "tabular-nums font-semibold" },
            { key: "participants", header: "Distinct participants", className: "tabular-nums" },
            { key: "last_vote_at", header: "Last vote", render: (r) => formatDateTime(r.last_vote_at) },
          ]}
        />
      </Card>

      <Card className="mt-6">
        <CardHeader title="Recent events" />
        <DataTable
          rows={data.recent_events}
          empty={<EmptyState title="No events" />}
          columns={[
            { key: "created_at", header: "Time", render: (e) => formatDateTime(e.created_at, { second: "2-digit" }) },
            { key: "type", header: "Event", render: (e) => LABELS[e.type] ?? e.type },
            { key: "severity", header: "Severity", render: (e) => <Badge tone={severityTone[e.severity]}>{e.severity}</Badge> },
            { key: "phone", header: "Phone", className: "font-mono text-xs", render: (e) => e.phone || "—" },
            { key: "ip_address", header: "IP", className: "font-mono text-xs" },
            { key: "context", header: "Details", className: "max-w-xs truncate text-xs text-slate-500", render: (e) => (e.context ? JSON.stringify(e.context) : "") },
          ]}
        />
      </Card>
    </>
  );
}
