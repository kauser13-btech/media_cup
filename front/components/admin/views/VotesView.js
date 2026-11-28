"use client";

import { useRouter, useSearchParams } from "next/navigation";
import { useState } from "react";
import ExportMenu from "@/components/admin/ExportMenu";
import PageHeader from "@/components/admin/PageHeader";
import Badge from "@/components/ui/Badge";
import Card from "@/components/ui/Card";
import DataTable from "@/components/ui/DataTable";
import { Select } from "@/components/ui/Field";
import Pagination from "@/components/ui/Pagination";
import { useAdminApi, useAdminAuth } from "@/lib/adminAuth";
import { formatDateTime } from "@/lib/format";
import { useAsync, useDebounced } from "@/lib/hooks";

export default function VotesView() {
  const api = useAdminApi();
  const { can } = useAdminAuth();
  const router = useRouter();
  const params = useSearchParams();
  const [f, setF] = useState(() => ({ participant: "", voter: "", status: "", from: "", to: "", ip: params.get("ip") ?? "", page: 1 }));
  const participant = useDebounced(f.participant);
  const voter = useDebounced(f.voter);
  const list = useAsync(() => api.get("/votes", { ...f, participant, voter, per_page: 25 }), [api, participant, voter, f.status, f.from, f.to, f.ip, f.page], { interval: 30000 });
  const set = (patch) => setF((x) => ({ ...x, ...patch, page: patch.page ?? 1 }));

  return (
    <>
      <PageHeader
        title="Votes"
        subtitle="Every vote is preserved. Fraudulent votes are invalidated, never deleted."
        actions={can("reports.export") && <ExportMenu query={{ type: "votes", status: f.status, from: f.from, to: f.to }} label="Export votes" />}
      />
      <Card>
        <div className="grid gap-3 border-b border-slate-100 p-4 sm:grid-cols-2 lg:grid-cols-5">
          <input type="search" value={f.participant} onChange={(e) => set({ participant: e.target.value })} placeholder="Participant…" aria-label="Search by participant" className="h-10 rounded-lg border border-slate-300 px-3 text-sm focus:border-navy-500 focus:outline-none" />
          <input type="search" value={f.voter} onChange={(e) => set({ voter: e.target.value })} placeholder="Voter name, phone, email…" aria-label="Search by voter" className="h-10 rounded-lg border border-slate-300 px-3 text-sm focus:border-navy-500 focus:outline-none" />
          <Select id="vt-status" aria-label="Status" value={f.status} onChange={(e) => set({ status: e.target.value })}>
            <option value="">All statuses</option>
            <option value="valid">Valid</option>
            <option value="invalidated">Invalidated</option>
          </Select>
          <input type="date" aria-label="From date" value={f.from} onChange={(e) => set({ from: e.target.value })} className="h-10 rounded-lg border border-slate-300 px-3 text-sm" />
          <input type="date" aria-label="To date" value={f.to} onChange={(e) => set({ to: e.target.value })} className="h-10 rounded-lg border border-slate-300 px-3 text-sm" />
        </div>
        {f.ip && (
          <div className="flex items-center gap-2 border-b border-slate-100 px-4 py-2 text-sm">
            Filtered by IP <code className="rounded bg-slate-100 px-1.5">{f.ip}</code>
            <button className="text-navy-700 hover:underline" onClick={() => set({ ip: "" })}>Clear</button>
          </div>
        )}
        <DataTable
          rows={list.data} loading={list.loading} error={list.error} onRetry={list.reload}
          onRowClick={(v) => router.push(`/admin/votes/${v.id}`)}
          columns={[
            { key: "id", header: "#", className: "tabular-nums text-slate-400" },
            { key: "participant", header: "Participant", render: (v) => <span className="font-semibold text-navy-900">{v.participant?.name}</span> },
            { key: "voter", header: "Voter", render: (v) => <span>{v.voter?.name} <span className="font-mono text-xs text-slate-400">{v.voter?.phone}</span></span> },
            { key: "verified", header: "OTP", render: (v) => (v.voter?.phone_verified ? <Badge tone="green">Verified</Badge> : <Badge tone="amber">No OTP</Badge>) },
            { key: "status", header: "Status", render: (v) => <Badge tone={v.status === "valid" ? "green" : "red"} dot>{v.status}</Badge> },
            { key: "ip", header: "IP", className: "font-mono text-xs", render: (v) => v.ip_address || "•••" },
            { key: "voted_at", header: "Voted at", render: (v) => formatDateTime(v.voted_at) },
          ]}
        />
        <div className="p-4"><Pagination meta={list.meta} onPage={(page) => set({ page })} /></div>
      </Card>
    </>
  );
}
