"use client";

import Link from "next/link";
import { useState } from "react";
import ExportMenu from "@/components/admin/ExportMenu";
import PageHeader from "@/components/admin/PageHeader";
import Badge from "@/components/ui/Badge";
import Button from "@/components/ui/Button";
import Card, { CardHeader } from "@/components/ui/Card";
import DataTable from "@/components/ui/DataTable";
import { Input, Select, Textarea } from "@/components/ui/Field";
import Modal, { ConfirmDialog } from "@/components/ui/Modal";
import Pagination from "@/components/ui/Pagination";
import { ErrorState, LoadingState } from "@/components/ui/States";
import { useToast } from "@/components/ui/Toast";
import { useAdminApi, useAdminAuth } from "@/lib/adminAuth";
import { cn, formatDateTime } from "@/lib/format";
import { useAsync, useDebounced } from "@/lib/hooks";

function VoterDrawer({ voterId, onClose, onBlock }) {
  const api = useAdminApi();
  const { can } = useAdminAuth();
  const { data, loading, error, reload } = useAsync(() => api.get(`/voters/${voterId}`), [api, voterId]);
  const v = data?.voter;
  return (
    <Modal open onClose={onClose} title="Voter details" size="lg" footer={
      <>
        {can("voters.block") && v && !v.is_blocked && <Button variant="danger" onClick={() => onBlock(v)}>Block phone number</Button>}
        <Button variant="outline" onClick={onClose}>Close</Button>
      </>
    }>
      {loading && !data ? <LoadingState /> : error ? <ErrorState error={error} onRetry={reload} /> : (
        <div className="space-y-5">
          <dl className="grid gap-3 sm:grid-cols-2">
            {[
              ["Name", v.name], ["Phone", v.phone], ["Email", v.email || "—"],
              ["Phone verified", v.phone_verified ? `Yes · ${formatDateTime(v.phone_verified_at)}` : "No"],
              ["Registered", formatDateTime(v.created_at)], ["Registration IP", v.registration_ip || "—"],
              ["OTP requests", data.verification_summary.requests], ["Failed OTP attempts", Math.max(0, data.verification_summary.otp_attempts - data.verification_summary.verified)],
            ].map(([k, val]) => (
              <div key={k} className="rounded-lg bg-slate-50 px-3 py-2">
                <dt className="text-xs text-slate-500">{k}</dt>
                <dd className="text-sm font-medium text-navy-900">{val}</dd>
              </div>
            ))}
          </dl>
          {v.is_blocked && <Badge tone="red">This phone number is blocked</Badge>}
          <div>
            <h3 className="mb-2 text-sm font-semibold text-navy-900">Vote history</h3>
            <ul className="divide-y divide-slate-100 rounded-lg border border-slate-200">
              {v.votes.map((vote) => (
                <li key={vote.id} className="flex items-center justify-between px-3 py-2 text-sm">
                  <span><Link href={`/admin/votes/${vote.id}`} className="font-medium text-navy-800 hover:underline">{vote.participant?.name}</Link> <span className="text-slate-400">· {formatDateTime(vote.voted_at)}</span></span>
                  <Badge tone={vote.status === "valid" ? "green" : "red"}>{vote.status}</Badge>
                </li>
              ))}
            </ul>
          </div>
        </div>
      )}
    </Modal>
  );
}

function BlockedNumbers({ refreshKey }) {
  const api = useAdminApi();
  const { can } = useAdminAuth();
  const toast = useToast();
  const [page, setPage] = useState(1);
  const list = useAsync(() => api.get("/blocked-phones", { page }), [api, page, refreshKey]);
  const [unblock, setUnblock] = useState(null);
  const [busy, setBusy] = useState(false);

  return (
    <Card className="mt-6">
      <CardHeader title="Blocked phone numbers" subtitle="Blocked numbers cannot request codes or submit votes." />
      <DataTable
        rows={list.data} loading={list.loading} error={list.error} onRetry={list.reload}
        columns={[
          { key: "phone", header: "Phone", className: "font-mono" },
          { key: "reason", header: "Reason", className: "max-w-xs truncate whitespace-normal" },
          { key: "blocked_by", header: "Blocked by" },
          { key: "expires_at", header: "Expires", render: (b) => (b.expires_at ? formatDateTime(b.expires_at) : "Never") },
          { key: "active", header: "", render: (b) => (b.is_active ? <Badge tone="red">Active</Badge> : <Badge>Expired</Badge>) },
          { key: "x", header: "", className: "text-right", render: (b) => can("voters.block") && <Button size="sm" variant="ghost" onClick={() => setUnblock(b)}>Unblock</Button> },
        ]}
      />
      <div className="p-4"><Pagination meta={list.meta} onPage={setPage} /></div>
      <ConfirmDialog
        open={!!unblock} onClose={() => setUnblock(null)} loading={busy} tone="navy" confirmLabel="Unblock"
        title="Unblock this number?" message={`${unblock?.phone} will be able to vote again (subject to voting rules).`}
        onConfirm={async () => {
          setBusy(true);
          try { await api.del(`/blocked-phones/${unblock.id}`); toast.success("Phone number unblocked."); setUnblock(null); list.refresh(); }
          catch (e) { toast.error(e.message); } finally { setBusy(false); }
        }}
      />
    </Card>
  );
}

export default function VotersView() {
  const api = useAdminApi();
  const { can } = useAdminAuth();
  const toast = useToast();
  const [f, setF] = useState({ search: "", verified: "", blocked: "", from: "", to: "", page: 1 });
  const search = useDebounced(f.search);
  const list = useAsync(() => api.get("/voters", { ...f, search, per_page: 25 }), [api, search, f.verified, f.blocked, f.from, f.to, f.page]);
  const [viewing, setViewing] = useState(null);
  const [blocking, setBlocking] = useState(null);
  const [blockForm, setBlockForm] = useState({ reason: "", expires_at: "" });
  const [blockKey, setBlockKey] = useState(0);
  const [busy, setBusy] = useState(false);
  const [manual, setManual] = useState(false);
  const set = (patch) => setF((x) => ({ ...x, ...patch, page: patch.page ?? 1 }));

  const submitBlock = async () => {
    setBusy(true);
    try {
      await api.post("/blocked-phones", { voter_id: blocking?.id, phone: blocking?.id ? undefined : blockForm.phone, reason: blockForm.reason, expires_at: blockForm.expires_at || null });
      toast.success("Phone number blocked.");
      setBlocking(null);
      setViewing(null);
      setManual(false);
      setBlockForm({ reason: "", expires_at: "" });
      setBlockKey((k) => k + 1);
      list.refresh();
    } catch (e) {
      toast.error(e.field?.("reason") || e.field?.("phone") || e.message);
    } finally {
      setBusy(false);
    }
  };

  return (
    <>
      <PageHeader
        title="Voters"
        subtitle={can("voters.view_sensitive") ? "Full contact details visible to your role. Access is audited." : "Contact details are masked for your role."}
        actions={
          <>
            {can("voters.block") && <Button size="sm" variant="outline" onClick={() => { setManual(true); setBlocking({}); }}>Block a number</Button>}
            {can("voters.export") && <ExportMenu path="/voters/export" label="Export voters" />}
          </>
        }
      />
      <Card>
        <div className="grid gap-3 border-b border-slate-100 p-4 sm:grid-cols-2 lg:grid-cols-5">
          <input type="search" value={f.search} onChange={(e) => set({ search: e.target.value })} placeholder="Search name, phone or email…" aria-label="Search voters" className="h-10 rounded-lg border border-slate-300 px-3 text-sm focus:border-navy-500 focus:outline-none lg:col-span-2" />
          <Select id="v-verified" aria-label="Verification" value={f.verified} onChange={(e) => set({ verified: e.target.value })}>
            <option value="">Any verification</option>
            <option value="1">Phone verified</option>
            <option value="0">Not verified</option>
          </Select>
          <input type="date" aria-label="Registered from" value={f.from} onChange={(e) => set({ from: e.target.value })} className="h-10 rounded-lg border border-slate-300 px-3 text-sm" />
          <input type="date" aria-label="Registered to" value={f.to} onChange={(e) => set({ to: e.target.value })} className="h-10 rounded-lg border border-slate-300 px-3 text-sm" />
        </div>
        <DataTable
          rows={list.data} loading={list.loading} error={list.error} onRetry={list.reload} onRowClick={(v) => setViewing(v.id)}
          columns={[
            { key: "name", header: "Name", render: (v) => <span className="font-semibold text-navy-900">{v.name}</span> },
            { key: "phone", header: "Phone", className: "font-mono text-xs" },
            { key: "email", header: "Email", render: (v) => v.email || "—" },
            { key: "verified", header: "Verified", render: (v) => (v.phone_verified ? <Badge tone="green">Verified</Badge> : <Badge tone="amber">Unverified</Badge>) },
            { key: "vote", header: "Selected participant", render: (v) => v.latest_vote ? <span className={cn(v.latest_vote.status !== "valid" && "line-through text-slate-400")}>{v.latest_vote.participant}</span> : "—" },
            { key: "votes_count", header: "Votes", className: "tabular-nums" },
            { key: "blocked", header: "", render: (v) => v.is_blocked && <Badge tone="red">Blocked</Badge> },
            { key: "created_at", header: "Registered", render: (v) => formatDateTime(v.created_at) },
          ]}
        />
        <div className="p-4"><Pagination meta={list.meta} onPage={(page) => set({ page })} /></div>
      </Card>

      <BlockedNumbers refreshKey={blockKey} />

      {viewing && <VoterDrawer voterId={viewing} onClose={() => setViewing(null)} onBlock={(v) => setBlocking(v)} />}

      <Modal open={!!blocking} onClose={() => { setBlocking(null); setManual(false); }} title={manual ? "Block a phone number" : `Block ${blocking?.phone}`} size="sm"
        footer={<><Button variant="outline" onClick={() => { setBlocking(null); setManual(false); }}>Cancel</Button><Button variant="danger" loading={busy} onClick={submitBlock}>Block</Button></>}>
        <div className="space-y-4">
          {manual && <Input id="b-phone" label="Mobile number" value={blockForm.phone || ""} onChange={(e) => setBlockForm({ ...blockForm, phone: e.target.value })} placeholder="01XXXXXXXXX" />}
          <Textarea id="b-reason" label="Reason" required rows={3} value={blockForm.reason} onChange={(e) => setBlockForm({ ...blockForm, reason: e.target.value })} />
          <Input id="b-exp" label="Expires (optional)" type="datetime-local" value={blockForm.expires_at} onChange={(e) => setBlockForm({ ...blockForm, expires_at: e.target.value })} hint="Leave empty to block permanently. Existing votes are not changed — invalidate them separately." />
        </div>
      </Modal>
    </>
  );
}
