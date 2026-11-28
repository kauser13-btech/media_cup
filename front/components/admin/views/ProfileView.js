"use client";

import { useState } from "react";
import PageHeader from "@/components/admin/PageHeader";
import Badge from "@/components/ui/Badge";
import Button from "@/components/ui/Button";
import Card, { CardHeader } from "@/components/ui/Card";
import { Input } from "@/components/ui/Field";
import { useToast } from "@/components/ui/Toast";
import { useAdminApi, useAdminAuth } from "@/lib/adminAuth";

export default function ProfileView() {
  const api = useAdminApi();
  const { admin, refreshMe } = useAdminAuth();
  const toast = useToast();
  const [pw, setPw] = useState({ current_password: "", password: "", password_confirmation: "" });
  const [pwErrors, setPwErrors] = useState({});
  const [setup, setSetup] = useState(null);
  const [code, setCode] = useState("");
  const [disablePw, setDisablePw] = useState("");
  const [busy, setBusy] = useState(null);

  const run = async (key, fn) => {
    setBusy(key);
    try {
      await fn();
    } catch (e) {
      if (key === "pw" && e.errors) setPwErrors(Object.fromEntries(Object.entries(e.errors).map(([k, v]) => [k, v[0]])));
      else toast.error(e.field?.("code") || e.field?.("password") || e.message);
    } finally {
      setBusy(null);
    }
  };

  return (
    <>
      <PageHeader title="Profile & security" subtitle={`${admin.name} · ${admin.email} · ${admin.role?.display_name}`} />
      <div className="grid gap-6 lg:grid-cols-2">
        <Card>
          <CardHeader title="Change password" />
          <form className="space-y-4 p-5" onSubmit={(e) => { e.preventDefault(); setPwErrors({}); run("pw", async () => { const r = await api.put("/profile/password", pw); toast.success(r.message); setPw({ current_password: "", password: "", password_confirmation: "" }); }); }}>
            <Input id="cur" label="Current password" type="password" autoComplete="current-password" value={pw.current_password} error={pwErrors.current_password} onChange={(e) => setPw({ ...pw, current_password: e.target.value })} required />
            <Input id="np" label="New password" type="password" autoComplete="new-password" value={pw.password} error={pwErrors.password} onChange={(e) => setPw({ ...pw, password: e.target.value })} required hint="Min. 12 characters, mixed case, number and symbol." />
            <Input id="npc" label="Confirm new password" type="password" autoComplete="new-password" value={pw.password_confirmation} onChange={(e) => setPw({ ...pw, password_confirmation: e.target.value })} required />
            <Button type="submit" loading={busy === "pw"}>Update password</Button>
          </form>
        </Card>

        <Card>
          <CardHeader title="Two-factor authentication" actions={admin.two_factor_enabled ? <Badge tone="green">Enabled</Badge> : <Badge>Disabled</Badge>} />
          <div className="space-y-4 p-5 text-sm">
            {admin.two_factor_enabled ? (
              <>
                <p className="text-slate-600">Sign-ins require a code from your authenticator app.</p>
                <Input id="dpw" label="Confirm your password to disable" type="password" value={disablePw} onChange={(e) => setDisablePw(e.target.value)} />
                <Button variant="danger" loading={busy === "dis"} onClick={() => run("dis", async () => { await api.del("/profile/two-factor", { password: disablePw }); toast.success("Two-factor authentication disabled."); setDisablePw(""); await refreshMe(); })}>Disable 2FA</Button>
              </>
            ) : setup ? (
              <>
                <p className="text-slate-600">Add this key to Google Authenticator, Microsoft Authenticator, 1Password or similar, then enter the 6-digit code.</p>
                <div className="rounded-xl bg-navy-50 p-4">
                  <p className="text-xs font-semibold uppercase tracking-wider text-slate-500">Secret key</p>
                  <p className="mt-1 break-all font-mono text-base font-bold tracking-wider text-navy-900">{setup.secret.match(/.{1,4}/g).join(" ")}</p>
                  <a href={setup.otpauth_url} className="mt-2 inline-block text-xs font-semibold text-navy-700 underline">Open in authenticator app (mobile)</a>
                </div>
                <Input id="tfa" label="Authentication code" inputMode="numeric" value={code} onChange={(e) => setCode(e.target.value.replace(/\D/g, "").slice(0, 6))} />
                <div className="flex gap-2">
                  <Button loading={busy === "conf"} onClick={() => run("conf", async () => { await api.post("/profile/two-factor/confirm", { code }); toast.success("Two-factor authentication enabled."); setSetup(null); setCode(""); await refreshMe(); })}>Confirm & enable</Button>
                  <Button variant="outline" onClick={() => setSetup(null)}>Cancel</Button>
                </div>
              </>
            ) : (
              <>
                <p className="text-slate-600">Protect your account with a time-based one-time code (TOTP) in addition to your password.</p>
                <Button variant="gold" loading={busy === "en"} onClick={() => run("en", async () => { const r = await api.post("/profile/two-factor"); setSetup(r.data); })}>Set up 2FA</Button>
              </>
            )}
          </div>
        </Card>
      </div>
    </>
  );
}
