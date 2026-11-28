"use client";

import { useState } from "react";
import PageHeader from "@/components/admin/PageHeader";
import Badge from "@/components/ui/Badge";
import Card from "@/components/ui/Card";
import DataTable from "@/components/ui/DataTable";
import Modal from "@/components/ui/Modal";
import Pagination from "@/components/ui/Pagination";
import { useAdminApi } from "@/lib/adminAuth";
import { formatDateTime } from "@/lib/format";
import { useAsync, useDebounced } from "@/lib/hooks";

function Diff({ oldValues, newValues }) {
  const keys = [...new Set([...Object.keys(oldValues ?? {}), ...Object.keys(newValues ?? {})])];
  if (!keys.length) return <p className="text-sm text-slate-500">No field changes recorded.</p>;
  return (
    <table className="w-full text-xs">
      <thead><tr className="text-left text-slate-500"><th className="py-1 pr-2">Field</th><th className="py-1 pr-2">Before</th><th className="py-1">After</th></tr></thead>
      <tbody className="divide-y divide-slate-100">
        {keys.map((k) => (
          <tr key={k} className="align-top">
            <td className="py-1.5 pr-2 font-mono text-navy-900">{k}</td>
            <td className="break-all py-1.5 pr-2 text-red-700">{JSON.stringify(oldValues?.[k] ?? null)}</td>
            <td className="break-all py-1.5 text-emerald-700">{JSON.stringify(newValues?.[k] ?? null)}</td>
          </tr>
        ))}
      </tbody>
    </table>
  );
}

export default function AuditLogsView() {
  const api = useAdminApi();
  const [f, setF] = useState({ action: "", from: "", to: "", page: 1 });
  const action = useDebounced(f.action);
  const list = useAsync(() => api.get("/audit-logs", { ...f, action, per_page: 50 }), [api, action, f.from, f.to, f.page]);
  const [open, setOpen] = useState(null);
  const set = (patch) => setF((x) => ({ ...x, ...patch, page: patch.page ?? 1 }));

  return (
    <>
      <PageHeader title="Audit logs" subtitle="Append-only record of every administrative action." />
      <Card>
        <div className="grid gap-3 border-b border-slate-100 p-4 sm:grid-cols-3">
          <input type="search" placeholder="Action prefix, e.g. vote. or participant." aria-label="Filter by action" value={f.action} onChange={(e) => set({ action: e.target.value })} className="h-10 rounded-lg border border-slate-300 px-3 text-sm" />
          <input type="date" aria-label="From" value={f.from} onChange={(e) => set({ from: e.target.value })} className="h-10 rounded-lg border border-slate-300 px-3 text-sm" />
          <input type="date" aria-label="To" value={f.to} onChange={(e) => set({ to: e.target.value })} className="h-10 rounded-lg border border-slate-300 px-3 text-sm" />
        </div>
        <DataTable
          rows={list.data} loading={list.loading} error={list.error} onRetry={list.reload} onRowClick={setOpen}
          columns={[
            { key: "created_at", header: "Time", render: (l) => formatDateTime(l.created_at, { second: "2-digit" }) },
            { key: "admin", header: "Admin", render: (l) => l.admin?.name ?? "System" },
            { key: "action", header: "Action", render: (l) => <Badge tone={l.action.includes("invalidat") || l.action.includes("fail") || l.action.includes("archiv") ? "red" : "navy"}>{l.action}</Badge> },
            { key: "subject", header: "Subject", render: (l) => (l.subject_type ? `${l.subject_type} #${l.subject_id}` : "—") },
            { key: "ip_address", header: "IP", className: "font-mono text-xs" },
          ]}
        />
        <div className="p-4"><Pagination meta={list.meta} onPage={(page) => set({ page })} /></div>
      </Card>
      <Modal open={!!open} onClose={() => setOpen(null)} title={open?.action} size="lg">
        {open && (
          <div className="space-y-4">
            <dl className="grid grid-cols-2 gap-3 text-sm">
              <div><dt className="text-xs text-slate-500">Admin</dt><dd>{open.admin ? `${open.admin.name} (${open.admin.email})` : "System"}</dd></div>
              <div><dt className="text-xs text-slate-500">Time</dt><dd>{formatDateTime(open.created_at, { second: "2-digit" })}</dd></div>
              <div><dt className="text-xs text-slate-500">Subject</dt><dd>{open.subject_type ? `${open.subject_type} #${open.subject_id}` : "—"}</dd></div>
              <div><dt className="text-xs text-slate-500">IP</dt><dd className="font-mono">{open.ip_address}</dd></div>
              <div className="col-span-2"><dt className="text-xs text-slate-500">User agent</dt><dd className="break-all text-xs">{open.user_agent}</dd></div>
            </dl>
            <Diff oldValues={open.old_values} newValues={open.new_values} />
          </div>
        )}
      </Modal>
    </>
  );
}
