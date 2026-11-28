"use client";

import { useState } from "react";
import PageHeader from "@/components/admin/PageHeader";
import ParticipantLogo from "@/components/public/ParticipantLogo";
import Badge from "@/components/ui/Badge";
import Button from "@/components/ui/Button";
import Card from "@/components/ui/Card";
import DataTable from "@/components/ui/DataTable";
import { Select, Toggle } from "@/components/ui/Field";
import { ConfirmDialog } from "@/components/ui/Modal";
import { useToast } from "@/components/ui/Toast";
import { useAdminApi, useAdminAuth } from "@/lib/adminAuth";
import { formatNumber, formatPercent } from "@/lib/format";
import { useAsync, useDebounced } from "@/lib/hooks";

export default function ParticipantsAdminView() {
  const api = useAdminApi();
  const { can } = useAdminAuth();
  const toast = useToast();
  const [filters, setFilters] = useState({ search: "", category_id: "", status: "all", voting: "", sort: "order" });
  const search = useDebounced(filters.search);
  const [confirm, setConfirm] = useState(null);
  const [busy, setBusy] = useState(false);

  const categories = useAsync(() => api.get("/categories"), [api]);
  const list = useAsync(
    () => api.get("/participants", { ...filters, search }),
    [api, search, filters.category_id, filters.status, filters.voting, filters.sort],
  );

  const set = (patch) => setFilters((f) => ({ ...f, ...patch }));

  const toggleVoting = async (p, enabled) => {
    try {
      await api.patch(`/participants/${p.id}/voting-status`, { voting_enabled: enabled });
      toast.success(`Voting ${enabled ? "enabled" : "disabled"} for ${p.name}.`);
      list.refresh();
    } catch (e) {
      toast.error(e.message);
    }
  };

  const runConfirm = async () => {
    setBusy(true);
    try {
      if (confirm.type === "archive") await api.del(`/participants/${confirm.p.id}`);
      else await api.post(`/participants/${confirm.p.id}/restore`);
      toast.success(confirm.type === "archive" ? `${confirm.p.name} archived. Votes are preserved.` : `${confirm.p.name} restored.`);
      setConfirm(null);
      list.refresh();
    } catch (e) {
      toast.error(e.message);
    } finally {
      setBusy(false);
    }
  };

  const columns = [
    {
      key: "name",
      header: "Participant",
      render: (p) => (
        <div className="flex items-center gap-3">
          <ParticipantLogo participant={p} size="sm" />
          <div>
            <p className="font-semibold text-navy-900">{p.name}</p>
            <p className="text-xs text-slate-500">/{p.slug}</p>
          </div>
        </div>
      ),
    },
    { key: "category", header: "Category", render: (p) => <Badge tone="navy">{p.category?.name}</Badge> },
    { key: "votes", header: "Votes", className: "tabular-nums", render: (p) => formatNumber(p.competition?.votes ?? 0) },
    { key: "rank", header: "Rank", render: (p) => (p.competition?.votes ? `#${p.competition.rank} · ${formatPercent(p.competition.percentage)}` : "—") },
    {
      key: "status",
      header: "Status",
      render: (p) => (p.archived ? <Badge tone="gray">Archived</Badge> : p.is_active ? <Badge tone="green" dot>Active</Badge> : <Badge tone="amber" dot>Inactive</Badge>),
    },
    {
      key: "voting",
      header: "Voting",
      render: (p) =>
        p.competition ? (
          <Toggle checked={p.competition.voting_enabled} disabled={!can("voting.control") || p.archived} onChange={(v) => toggleVoting(p, v)} label={<span className="sr-only">Voting for {p.name}</span>} />
        ) : "—",
    },
    { key: "featured", header: "Featured", render: (p) => (p.competition?.is_featured ? <span className="text-gold-600" aria-label="Featured">★</span> : <span className="text-slate-300">☆</span>) },
    {
      key: "actions",
      header: "",
      className: "text-right",
      render: (p) => (
        <div className="flex justify-end gap-1">
          <Button href={`/admin/participants/${p.id}/edit`} size="sm" variant="ghost">{can("participants.manage") ? "Edit" : "View"}</Button>
          {can("participants.delete") &&
            (p.archived ? (
              <Button size="sm" variant="ghost" onClick={() => setConfirm({ type: "restore", p })}>Restore</Button>
            ) : (
              <Button size="sm" variant="ghost" className="!text-red-600" onClick={() => setConfirm({ type: "archive", p })}>Archive</Button>
            ))}
        </div>
      ),
    },
  ];

  return (
    <>
      <PageHeader
        title="Participants"
        subtitle="Manage participating media organisations, logos and voting availability."
        actions={can("participants.manage") && <Button href="/admin/participants/create" variant="gold">+ New participant</Button>}
      />
      <Card>
        <div className="grid gap-3 border-b border-slate-100 p-4 sm:grid-cols-2 lg:grid-cols-5">
          <input type="search" value={filters.search} onChange={(e) => set({ search: e.target.value })} placeholder="Search participants…" aria-label="Search participants" className="h-10 rounded-lg border border-slate-300 px-3 text-sm focus:border-navy-500 focus:outline-none lg:col-span-2" />
          <Select id="f-cat" aria-label="Category" value={filters.category_id} onChange={(e) => set({ category_id: e.target.value })}>
            <option value="">All categories</option>
            {categories.data?.map((c) => <option key={c.id} value={c.id}>{c.name}</option>)}
          </Select>
          <Select id="f-status" aria-label="Status" value={filters.status} onChange={(e) => set({ status: e.target.value })}>
            <option value="all">All statuses</option>
            <option value="active">Active</option>
            <option value="inactive">Inactive</option>
            <option value="archived">Archived</option>
          </Select>
          <Select id="f-sort" aria-label="Sort" value={filters.sort} onChange={(e) => set({ sort: e.target.value })}>
            <option value="order">Display order</option>
            <option value="name">Name A–Z</option>
            <option value="-votes">Most votes</option>
            <option value="votes">Fewest votes</option>
            <option value="created">Newest</option>
          </Select>
        </div>
        <DataTable columns={columns} rows={list.data} loading={list.loading} error={list.error} onRetry={list.reload} />
        {list.meta?.total !== undefined && <p className="border-t border-slate-100 px-4 py-3 text-sm text-slate-500">{list.meta.total} participant{list.meta.total === 1 ? "" : "s"}</p>}
      </Card>

      <ConfirmDialog
        open={!!confirm}
        onClose={() => setConfirm(null)}
        onConfirm={runConfirm}
        loading={busy}
        tone={confirm?.type === "archive" ? "danger" : "navy"}
        title={confirm?.type === "archive" ? `Archive ${confirm?.p.name}?` : `Restore ${confirm?.p.name}?`}
        confirmLabel={confirm?.type === "archive" ? "Archive" : "Restore"}
        message={confirm?.type === "archive" ? "The participant will be hidden from the public site. All historical votes are preserved and the participant can be restored later." : "The participant will be visible on the public site again."}
      />
    </>
  );
}
