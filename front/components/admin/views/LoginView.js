"use client";

import Link from "next/link";
import { useRouter, useSearchParams } from "next/navigation";
import { useEffect, useState } from "react";
import AuthCard from "@/components/admin/AuthCard";
import Button from "@/components/ui/Button";
import { Input } from "@/components/ui/Field";
import { useAdminAuth } from "@/lib/adminAuth";

export default function LoginView() {
  const { status, login, completeTwoFactor } = useAdminAuth();
  const router = useRouter();
  const params = useSearchParams();
  const next = params.get("next")?.startsWith("/admin") ? params.get("next") : "/admin/dashboard";
  const [form, setForm] = useState({ email: "", password: "" });
  const [challenge, setChallenge] = useState(null);
  const [code, setCode] = useState("");
  const [error, setError] = useState(null);
  const [busy, setBusy] = useState(false);

  useEffect(() => {
    if (status === "authenticated") router.replace(next);
  }, [status, router, next]);

  const submit = async (e) => {
    e.preventDefault();
    setBusy(true);
    setError(null);
    try {
      if (challenge) {
        await completeTwoFactor(challenge, code);
      } else {
        const r = await login(form.email, form.password);
        if (r.twoFactor) setChallenge(r.challengeToken);
      }
    } catch (err) {
      setError(err.code === "rate_limited" ? "Too many attempts. Please wait a minute and try again." : err.field?.("code") || err.message);
    } finally {
      setBusy(false);
    }
  };

  return (
    <AuthCard title={challenge ? "Two-factor verification" : "Sign in"} subtitle={challenge ? "Enter the 6-digit code from your authenticator app." : "Authorised administrators only."}>
      <form onSubmit={submit} className="space-y-4" noValidate>
        {error && <p className="rounded-lg bg-red-50 px-3 py-2 text-sm text-red-700 ring-1 ring-red-200" role="alert">{error}</p>}
        {challenge ? (
          <Input id="code" label="Authentication code" inputMode="numeric" autoComplete="one-time-code" value={code} onChange={(e) => setCode(e.target.value.replace(/\D/g, "").slice(0, 6))} required autoFocus />
        ) : (
          <>
            <Input id="email" label="Email" type="email" autoComplete="username" value={form.email} onChange={(e) => setForm({ ...form, email: e.target.value })} required autoFocus />
            <Input id="password" label="Password" type="password" autoComplete="current-password" value={form.password} onChange={(e) => setForm({ ...form, password: e.target.value })} required />
          </>
        )}
        <Button type="submit" variant="navy" size="lg" className="w-full" loading={busy}>{challenge ? "Verify" : "Sign in"}</Button>
        <div className="flex justify-between text-sm">
          {challenge ? (
            <button type="button" className="text-slate-500 hover:text-navy-800" onClick={() => { setChallenge(null); setCode(""); }}>← Back</button>
          ) : (
            <Link href="/admin/forgot-password" className="text-navy-700 hover:underline">Forgot password?</Link>
          )}
          <Link href="/" className="text-slate-500 hover:text-navy-800">Public site</Link>
        </div>
      </form>
    </AuthCard>
  );
}
