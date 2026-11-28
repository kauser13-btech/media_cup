"use client";

import { useState } from "react";
import PageHeader from "@/components/admin/PageHeader";
import { RankChange } from "@/components/public/ParticipantCard";
import ParticipantLogo from "@/components/public/ParticipantLogo";
import VoteBar from "@/components/public/VoteBar";
import Badge from "@/components/ui/Badge";
import Button from "@/components/ui/Button";
import Card from "@/components/ui/Card";
import DataTable from "@/components/ui/DataTable";
import { useToast } from "@/components/ui/Toast";
import { useAdminApi, useAdminAuth } from "@/lib/adminAuth";
import { cn, formatDateTime, formatNumber, formatPercent } from "@/lib/format";
import { useAsync } from "@/lib/hooks";

export default function AdminLeaderboardView() {
  const api = useAdminApi();
  const { can } = useAdminAuth();
  const toast = useToast();
  const [category, setCategory] = useState("");
  const categories = useAsync(() => api.get("/categories"), [api]);
  const board = useAsync(() => api.get("/leaderboard", { category }), [api, category], { interval: 15000 });
  const [busy, setBusy] = useState(null);

  const action = async (kind) => {
    setBusy(kind);
    try {
      const res = await api.post(`/leaderboard/${kind}`);
      toast.success(res.message);
      board.refresh();
    } catch (e) {
      toast.error(e.message);
    } finally {
      setBusy(null);
    }
  };

  return (
    <>
      <PageHeader
        title="Leaderboard"
        subtitle={board.data ? `${formatNumber(board.data.total_votes)} valid votes · computed live ${formatDateTime(board.data.generated_at, { second: "2-digit" })}` : "Live rankings (valid votes only)"}
        actions={can("voting.control") && (
          <>
            <Button size="sm" variant="outline" loading={busy === "snapshot"} onClick={() => action("snapshot")} title="Store current ranks so rank changes are measured from now">Save rank snapshot</Button>
            <Button size="sm" variant="outline" loading={busy === "recount"} onClick={() => action("recount")} title="Recalculate counters from the votes table">Recount votes</Button>
          </>
        )}
      />
      <div className="mb-4 flex gap-2 overflow-x-auto">
        {[{ slug: "", name: "Overall" }, ...(categories.data ?? [])].map((c) => (
          <button key={c.slug || "all"} onClick={() => setCategory(c.slug)} className={cn("h-9 whitespace-nowrap rounded-full px-4 text-sm font-medium", category === c.slug ? "bg-navy-800 text-white" : "bg-white text-slate-700 ring-1 ring-slate-200 hover:bg-slate-50")}>{c.name}</button>
        ))}
      </div>
      <Card>
        <DataTable
          rows={board.data?.entries?.map((e) => ({ ...e, id: e.participant.id }))} loading={board.loading} error={board.error} onRetry={board.reload}
          columns={[
            { key: "rank", header: "Rank", render: (e) => <span className="font-bold text-navy-900">{e.votes ? `#${e.rank}` : "—"}</span> },
            { key: "change", header: "Δ", render: (e) => <RankChange value={e.rank_change} /> },
            { key: "p", header: "Participant", render: (e) => <div className="flex items-center gap-3"><ParticipantLogo participant={e.participant} size="sm" /><span className="font-semibold text-navy-900">{e.participant.name}</span></div> },
            { key: "c", header: "Category", render: (e) => e.participant.category.name },
            { key: "votes", header: "Votes", className: "tabular-nums font-semibold", render: (e) => formatNumber(e.votes) },
            { key: "pct", header: "Share", render: (e) => (
              <div className="flex items-center gap-2"><VoteBar className="w-28" votes={e.votes} leaderVotes={board.data.entries[0]?.votes} rank={e.rank} label={`${e.participant.name}: ${e.votes} votes`} /><span className="text-xs tabular-nums">{formatPercent(e.percentage)}</span></div>
            ) },
            { key: "v", header: "Voting", render: (e) => (e.voting_enabled ? <Badge tone="green">Enabled</Badge> : <Badge tone="amber">Disabled</Badge>) },
          ]}
        />
      </Card>
    </>
  );
}
