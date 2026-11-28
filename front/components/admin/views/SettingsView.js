"use client";

import { useMemo, useState } from "react";
import PageHeader from "@/components/admin/PageHeader";
import VotingStatus from "@/components/public/VotingStatus";
import Badge from "@/components/ui/Badge";
import Button from "@/components/ui/Button";
import Card, { CardHeader } from "@/components/ui/Card";
import { Input, Select, Textarea, Toggle } from "@/components/ui/Field";
import { ConfirmDialog } from "@/components/ui/Modal";
import { ErrorState, LoadingState } from "@/components/ui/States";
import { useToast } from "@/components/ui/Toast";
import { useAdminApi, useAdminAuth } from "@/lib/adminAuth";
import { cn, formatDateTime, fromLocalInput, toLocalInput } from "@/lib/format";
import { useAsync } from "@/lib/hooks";

const CONTROL_ACTIONS = {
  open: { label: "Open voting", tone: "success", message: "Voting will be enabled and the competition set to active. Start/end dates still apply." },
  pause: { label: "Pause voting", tone: "navy", message: "Voting will be temporarily paused. The paused message is shown to visitors." },
  resume: { label: "Resume voting", tone: "success", message: "The competition returns to active." },
  close: { label: "Disable voting", tone: "danger", message: "The global voting switch will be turned off. Existing votes are unchanged and the leaderboard stays public." },
  end: { label: "End competition", tone: "danger", message: "The competition will be marked as ended and voting disabled." },
};

function buildForm(d) {
  return {
    name: d.competition.name, tagline: d.competition.tagline ?? "", description: d.competition.description ?? "",
    status: d.competition.status, voting_enabled: d.competition.voting_enabled,
    starts_at: toLocalInput(d.competition.starts_at), ends_at: toLocalInput(d.competition.ends_at),
    ...d.settings,
  };
}

export default function SettingsView() {
  const api = useAdminApi();
  const { can } = useAdminAuth();
  const toast = useToast();
  const { data, loading, error, reload, setData } = useAsync(() => api.get("/settings"), [api]);
  const [form, setForm] = useState(null);
  const [errors, setErrors] = useState({});
  const [busy, setBusy] = useState(false);
  const [confirm, setConfirm] = useState(null);
  const [loadedAt, setLoadedAt] = useState(null);

  if (data && loadedAt !== data) {
    setLoadedAt(data);
    setForm(buildForm(data));
  }

  const initial = useMemo(() => (data ? buildForm(data) : null), [data]);
  const canControl = can("voting.control");
  const canManage = can("settings.manage");

  if (loading && !data) return <LoadingState />;
  if (error) return <ErrorState error={error} onRetry={reload} />;
  if (!form) return null;

  const set = (patch) => setForm((f) => ({ ...f, ...patch }));
  const changed = Object.keys(form).filter((k) => JSON.stringify(form[k]) !== JSON.stringify(initial[k]));

  const save = async () => {
    setBusy(true);
    setErrors({});
    const payload = {};
    changed.forEach((k) => {
      payload[k] = k === "starts_at" || k === "ends_at" ? fromLocalInput(form[k]) : form[k];
    });
    try {
      const res = await api.put("/settings", payload);
      setData(res.data);
      toast.success("Settings saved.");
    } catch (e) {
      if (e.errors) setErrors(Object.fromEntries(Object.entries(e.errors).map(([k, v]) => [k, v[0]])));
      toast.error(e.message);
    } finally {
      setBusy(false);
    }
  };

  const runControl = async () => {
    setBusy(true);
    try {
      const res = await api.patch("/settings/voting", { action: confirm });
      setData(res.data);
      toast.success(`${CONTROL_ACTIONS[confirm].label}: done.`);
      setConfirm(null);
    } catch (e) {
      toast.error(e.message);
    } finally {
      setBusy(false);
    }
  };

  const voting = data.public.voting;
  const status = data.competition.status;
  const env = data.environment;

  return (
    <>
      <PageHeader
        title="Settings & voting control"
        subtitle={`${data.competition.name} · all times in ${env.display_timezone}`}
        actions={changed.length > 0 && (
          <>
            <span className="text-sm text-slate-500">{changed.length} unsaved change{changed.length > 1 ? "s" : ""}</span>
            <Button variant="outline" size="sm" onClick={() => setForm(buildForm(data))}>Discard</Button>
            <Button variant="gold" size="sm" loading={busy} onClick={save}>Save changes</Button>
          </>
        )}
      />

      <Card className="overflow-hidden">
        <div className="bg-navy-radial flex flex-col gap-4 p-6 text-white sm:flex-row sm:items-center sm:justify-between">
          <div>
            <p className="text-xs font-semibold uppercase tracking-[0.25em] text-gold-300">Live voting status</p>
            <div className="mt-2 flex items-center gap-3">
              <VotingStatus state={voting.state} className="!bg-white/10 !text-white !ring-white/20" />
              <Badge tone="gold">Competition: {status}</Badge>
              <Badge tone={data.competition.voting_enabled ? "green" : "red"}>Global switch {data.competition.voting_enabled ? "ON" : "OFF"}</Badge>
            </div>
            {voting.message && <p className="mt-3 max-w-xl text-sm text-white/70">Visitors see: “{voting.message}”</p>}
          </div>
          {canControl && (
            <div className="flex flex-wrap gap-2">
              {(status === "paused" ? ["resume"] : ["pause"]).map((a) => <Button key={a} variant="ghostLight" size="sm" onClick={() => setConfirm(a)}>{CONTROL_ACTIONS[a].label}</Button>)}
              {data.competition.voting_enabled && status !== "ended" ? (
                <Button variant="danger" size="sm" onClick={() => setConfirm("close")}>Disable voting</Button>
              ) : (
                <Button variant="success" size="sm" onClick={() => setConfirm("open")}>Open voting</Button>
              )}
              {status !== "ended" && <Button variant="ghostLight" size="sm" onClick={() => setConfirm("end")}>End competition</Button>}
            </div>
          )}
        </div>
        <fieldset disabled={!canControl} className="grid gap-5 p-6 sm:grid-cols-2 lg:grid-cols-4">
          <Select id="status" label="Competition status" value={form.status} error={errors.status} onChange={(e) => set({ status: e.target.value })}>
            {["draft", "active", "paused", "ended", "archived"].map((s) => <option key={s} value={s}>{s[0].toUpperCase() + s.slice(1)}</option>)}
          </Select>
          <Input id="starts_at" label="Voting starts (Dhaka)" type="datetime-local" value={form.starts_at} error={errors.starts_at} onChange={(e) => set({ starts_at: e.target.value })} hint={data.competition.starts_at ? formatDateTime(data.competition.starts_at) : "Starts immediately"} />
          <Input id="ends_at" label="Voting ends (Dhaka)" type="datetime-local" value={form.ends_at} error={errors.ends_at} onChange={(e) => set({ ends_at: e.target.value })} hint={data.competition.ends_at ? formatDateTime(data.competition.ends_at) : "No end date"} />
          <div className="flex items-end pb-2">
            <Toggle id="voting_enabled" label="Global voting switch" checked={form.voting_enabled} onChange={(v) => set({ voting_enabled: v })} />
          </div>
        </fieldset>
        {!canControl && <p className="px-6 pb-4 text-xs text-slate-500">Your role cannot change voting controls.</p>}
      </Card>

      <fieldset disabled={!canManage} className="mt-6 grid gap-6 xl:grid-cols-2">
        <Card>
          <CardHeader title="Voting rules" subtitle="Enforced on the server for every vote." />
          <div className="space-y-5 p-5">
            <div>
              <p className="mb-2 text-sm font-medium text-navy-900">Vote limit</p>
              {[
                ["per_competition", "One vote per phone number per competition", "A verified number can vote for only one participant."],
                ["per_participant", "One vote per phone number per participant", "A verified number can vote once for each participant."],
              ].map(([v, t, d]) => (
                <label key={v} className={cn("mb-2 flex cursor-pointer items-start gap-3 rounded-xl border p-3", form.vote_mode === v ? "border-navy-400 bg-navy-50" : "border-slate-200")}>
                  <input type="radio" name="vote_mode" value={v} checked={form.vote_mode === v} onChange={() => set({ vote_mode: v })} className="mt-1 accent-navy-700" />
                  <span><span className="block text-sm font-semibold text-navy-900">{t}</span><span className="text-xs text-slate-500">{d}</span></span>
                </label>
              ))}
              {form.vote_mode !== initial.vote_mode && <p className="text-xs text-amber-700">Changing the rule mid-competition never deletes votes. Voters who already voted remain subject to the stricter of the two rules.</p>}
            </div>
            <Toggle id="otp_required" label="Require SMS OTP verification" description={`SMS driver: ${env.sms_driver}${env.sms_driver === "log" ? " (development — no real SMS sent)" : ""}. Codes expire after ${Math.round(env.otp_ttl_seconds / 60)} min, ${env.otp_max_attempts} attempts.`} checked={form.otp_required} onChange={(v) => set({ otp_required: v })} />
            {!form.otp_required && <p className="rounded-lg bg-red-50 px-3 py-2 text-xs text-red-700">Warning: without OTP, phone numbers are not verified and fraud protection is significantly weaker.</p>}
            <Toggle id="email_required" label="Require email address" checked={form.email_required} onChange={(v) => set({ email_required: v })} />
            <Toggle id="number_captcha_enabled" label="Number CAPTCHA" description="Voters type a 4-digit number shown as a distorted image. Built in, no external service." checked={form.number_captcha_enabled} onChange={(v) => set({ number_captcha_enabled: v })} />
            {!form.otp_required && !form.number_captcha_enabled && !form.captcha_enabled && <p className="rounded-lg bg-red-50 px-3 py-2 text-xs text-red-700">Warning: with OTP and every CAPTCHA off, the voting form has no bot protection beyond rate limits.</p>}
            <Toggle id="captcha_enabled" label="Cloudflare Turnstile CAPTCHA" description={env.captcha_configured ? "Turnstile keys are configured." : "Set TURNSTILE_SITE_KEY / TURNSTILE_SECRET_KEY on the server to activate."} checked={form.captcha_enabled} onChange={(v) => set({ captcha_enabled: v })} />
          </div>
        </Card>

        <Card>
          <CardHeader title="Leaderboard" />
          <div className="space-y-5 p-5">
            <Toggle id="leaderboard_public" label="Public leaderboard" description="When off, only administrators can see rankings." checked={form.leaderboard_public} onChange={(v) => set({ leaderboard_public: v })} />
            <Toggle id="show_vote_counts" label="Show vote counts publicly" description="When off, the public sees rank order without totals or percentages." checked={form.show_vote_counts} onChange={(v) => set({ show_vote_counts: v })} />
            <Input id="leaderboard_refresh_seconds" label="Live refresh interval (seconds)" type="number" min="5" max="3600" value={form.leaderboard_refresh_seconds} error={errors.leaderboard_refresh_seconds} onChange={(e) => set({ leaderboard_refresh_seconds: Number(e.target.value) })} />
          </div>
          <CardHeader title="Competition details" className="border-t" />
          <div className="space-y-4 p-5">
            <Input id="name" label="Competition name" value={form.name} error={errors.name} onChange={(e) => set({ name: e.target.value })} />
            <Input id="tagline" label="Tagline" value={form.tagline} error={errors.tagline} onChange={(e) => set({ tagline: e.target.value })} />
            <Textarea id="description" label="Description" rows={3} value={form.description} error={errors.description} onChange={(e) => set({ description: e.target.value })} />
          </div>
        </Card>

        <Card>
          <CardHeader title="Public messages" />
          <div className="space-y-4 p-5">
            <Textarea id="closed_message" label="Voting closed message" rows={2} value={form.closed_message} error={errors.closed_message} onChange={(e) => set({ closed_message: e.target.value })} />
            <Textarea id="paused_message" label="Voting paused message" rows={2} value={form.paused_message} onChange={(e) => set({ paused_message: e.target.value })} />
            <Textarea id="not_started_message" label="Not yet started message" rows={2} value={form.not_started_message} onChange={(e) => set({ not_started_message: e.target.value })} />
            <Textarea id="success_message" label="Vote success message" rows={2} value={form.success_message} onChange={(e) => set({ success_message: e.target.value })} />
          </div>
        </Card>

        <Card>
          <CardHeader title="Public content" subtitle="Plain text; one paragraph per line." />
          <div className="space-y-4 p-5">
            <Textarea id="voting_rules" label="Voting rules" rows={7} value={form.voting_rules} error={errors.voting_rules} onChange={(e) => set({ voting_rules: e.target.value })} />
            <Textarea id="terms_and_conditions" label="Terms and conditions" rows={9} value={form.terms_and_conditions} error={errors.terms_and_conditions} onChange={(e) => set({ terms_and_conditions: e.target.value })} />
          </div>
        </Card>
      </fieldset>

      {changed.length > 0 && (
        <div className="sticky bottom-4 z-20 mt-6 flex justify-end">
          <div className="flex items-center gap-3 rounded-xl border border-gold-300 bg-white px-4 py-3 shadow-xl">
            <span className="text-sm text-slate-600">{changed.length} unsaved change{changed.length > 1 ? "s" : ""}</span>
            <Button variant="gold" loading={busy} onClick={save}>Save changes</Button>
          </div>
        </div>
      )}

      <ConfirmDialog
        open={!!confirm} onClose={() => setConfirm(null)} onConfirm={runControl} loading={busy}
        tone={CONTROL_ACTIONS[confirm]?.tone === "danger" ? "danger" : "navy"}
        title={`${CONTROL_ACTIONS[confirm]?.label}?`} confirmLabel={CONTROL_ACTIONS[confirm]?.label} message={CONTROL_ACTIONS[confirm]?.message}
      />
    </>
  );
}
