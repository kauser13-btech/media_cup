"use client";

import Link from "next/link";
import { useParams } from "next/navigation";
import { useState } from "react";
import PageHeader from "@/components/admin/PageHeader";
import Badge from "@/components/ui/Badge";
import Button from "@/components/ui/Button";
import Card, { CardHeader } from "@/components/ui/Card";
import { Textarea } from "@/components/ui/Field";
import { ConfirmDialog } from "@/components/ui/Modal";
import { ErrorState, LoadingState } from "@/components/ui/States";
import { useToast } from "@/components/ui/Toast";
import { useAdminApi, useAdminAuth } from "@/lib/adminAuth";
import { formatDateTime } from "@/lib/format";
import { useAsync } from "@/lib/hooks";

export default function VoteDetailView() {
  const { id } = useParams();
  const api = useAdminApi();
  const { can } = useAdminAuth();
  const toast = useToast();
  const { data: v, loading, error, reload, setData } = useAsync(() => api.get(`/votes/${id}`), [api, id]);
  const [open, setOpen] = useState(false);
  const [reason, setReason] = useState("");
  const [reasonError, setReasonError] = useState(null);
  const [busy, setBusy] = useState(false);

  if (loading && !v) return <LoadingState />;
  if (error) return <ErrorState error={error} onRetry={reload} />;

  const invalidate = async () => {
    if (reason.trim().length < 5) {
      setReasonError("Please give a reason of at least 5 characters.");
      return;
    }
    setBusy(true);
    try {
      const res = await api.patch(`/votes/${id}/invalidate`, { reason });
      setData(res.data);
      toast.success("Vote invalidated and removed from the leaderboard.");
      setOpen(false);
    } catch (e) {
      setReasonError(e.field?.("reason") || e.message);
    } finally {
      setBusy(false);
    }
  };

  const rows = [
    ["Receipt", <span key="r" className="font-mono text-xs">{v.uuid}</span>],
    ["Participant", v.participant?.name],
    ["Voted at", formatDateTime(v.voted_at, { second: "2-digit" })],
    ["Voter", v.voter ? <Link key="v" className="text-navy-700 hover:underline" href={`/admin/voters?search=${encodeURIComponent(v.voter.name)}`}>{v.voter.name}</Link> : "—"],
    ["Phone", <span key="p" className="font-mono">{v.voter?.phone}</span>],
    ["Email", v.voter?.email || "—"],
    ["Phone verified", v.voter?.phone_verified ? "Yes (OTP)" : "No"],
    ["IP address", v.ip_address || "Hidden for your role"],
    ["User agent", <span key="ua" className="break-all text-xs">{v.user_agent || "Hidden for your role"}</span>],
  ];

  return (
    <>
      <PageHeader
        breadcrumb={<Link href="/admin/votes" className="hover:underline">Votes</Link>}
        title={`Vote #${v.id}`}
        actions={
          <>
            <Badge tone={v.status === "valid" ? "green" : "red"} dot>{v.status}</Badge>
            {can("votes.invalidate") && v.status === "valid" && <Button variant="danger" size="sm" onClick={() => setOpen(true)}>Invalidate vote</Button>}
          </>
        }
      />
      {v.status === "invalidated" && (
        <div className="mb-6 rounded-xl bg-red-50 px-4 py-3 text-sm text-red-800 ring-1 ring-red-200">
          Invalidated {formatDateTime(v.invalidated_at)} by <strong>{v.invalidated_by?.name ?? "system"}</strong>: “{v.invalidation_reason}”
        </div>
      )}
      <div className="grid gap-6 lg:grid-cols-2">
        <Card>
          <CardHeader title="Vote details" />
          <dl className="divide-y divide-slate-100">
            {rows.map(([k, val]) => (
              <div key={k} className="grid grid-cols-3 gap-4 px-5 py-3 text-sm">
                <dt className="text-slate-500">{k}</dt>
                <dd className="col-span-2 font-medium text-navy-900">{val}</dd>
              </div>
            ))}
          </dl>
        </Card>
        <Card>
          <CardHeader title="Audit history" subtitle="Every status change is recorded permanently." />
          <ol className="space-y-4 p-5">
            {v.audit_logs?.map((l) => (
              <li key={l.id} className="relative border-l-2 border-gold-300 pl-4">
                <p className="text-sm font-semibold capitalize text-navy-900">{l.action}</p>
                <p className="text-xs text-slate-500">{formatDateTime(l.created_at, { second: "2-digit" })} · {l.admin?.name ?? "Public voter"}</p>
                <p className="mt-1 text-xs text-slate-600">{l.previous_status ?? "—"} → <strong>{l.new_status}</strong></p>
                {l.reason && <p className="mt-1 text-sm text-slate-700">“{l.reason}”</p>}
              </li>
            ))}
          </ol>
        </Card>
      </div>

      <ConfirmDialog open={open} onClose={() => setOpen(false)} onConfirm={invalidate} loading={busy} title="Invalidate this vote?" confirmLabel="Invalidate" message="The vote will be excluded from the leaderboard. It is not deleted, and the action is recorded in the audit log.">
        <Textarea id="reason" label="Reason" required rows={3} className="mt-4" value={reason} error={reasonError} onChange={(e) => { setReason(e.target.value); setReasonError(null); }} placeholder="e.g. Multiple votes from the same device fingerprint" />
      </ConfirmDialog>
    </>
  );
}
