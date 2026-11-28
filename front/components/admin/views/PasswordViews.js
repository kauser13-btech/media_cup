"use client";

import Link from "next/link";
import { useRouter, useSearchParams } from "next/navigation";
import { useState } from "react";
import AuthCard from "@/components/admin/AuthCard";
import Button from "@/components/ui/Button";
import { Input } from "@/components/ui/Field";
import { useToast } from "@/components/ui/Toast";
import { apiFetch } from "@/lib/api";

export function ForgotPasswordView() {
  const [email, setEmail] = useState("");
  const [done, setDone] = useState(null);
  const [error, setError] = useState(null);
  const [busy, setBusy] = useState(false);

  const submit = async (e) => {
    e.preventDefault();
    setBusy(true);
    setError(null);
    try {
      const res = await apiFetch("/admin/forgot-password", { method: "POST", body: { email } });
      setDone(res.message);
    } catch (err) {
      setError(err.message);
    } finally {
      setBusy(false);
    }
  };

  return (
    <AuthCard title="Reset your password" subtitle="We will email you a secure reset link.">
      {done ? (
        <div className="space-y-4">
          <p className="rounded-lg bg-emerald-50 px-3 py-2 text-sm text-emerald-800 ring-1 ring-emerald-200" role="status">{done}</p>
          <Link href="/admin/login" className="text-sm text-navy-700 hover:underline">← Back to sign in</Link>
        </div>
      ) : (
        <form onSubmit={submit} className="space-y-4">
          {error && <p className="rounded-lg bg-red-50 px-3 py-2 text-sm text-red-700" role="alert">{error}</p>}
          <Input id="email" label="Email" type="email" value={email} onChange={(e) => setEmail(e.target.value)} required autoFocus />
          <Button type="submit" size="lg" className="w-full" loading={busy}>Send reset link</Button>
          <Link href="/admin/login" className="block text-sm text-slate-500 hover:text-navy-800">← Back to sign in</Link>
        </form>
      )}
    </AuthCard>
  );
}

export function ResetPasswordView() {
  const params = useSearchParams();
  const router = useRouter();
  const toast = useToast();
  const [form, setForm] = useState({ password: "", password_confirmation: "" });
  const [errors, setErrors] = useState({});
  const [busy, setBusy] = useState(false);

  const submit = async (e) => {
    e.preventDefault();
    setBusy(true);
    setErrors({});
    try {
      await apiFetch("/admin/reset-password", { method: "POST", body: { ...form, token: params.get("token"), email: params.get("email") } });
      toast.success("Password reset. Please sign in.");
      router.replace("/admin/login");
    } catch (err) {
      setErrors({ password: err.field("password"), general: err.field("email") || (!err.errors ? err.message : null) });
    } finally {
      setBusy(false);
    }
  };

  return (
    <AuthCard title="Choose a new password" subtitle="At least 12 characters with upper and lower case letters, a number and a symbol.">
      <form onSubmit={submit} className="space-y-4">
        {errors.general && <p className="rounded-lg bg-red-50 px-3 py-2 text-sm text-red-700" role="alert">{errors.general}</p>}
        <Input id="password" label="New password" type="password" autoComplete="new-password" value={form.password} error={errors.password} onChange={(e) => setForm({ ...form, password: e.target.value })} required />
        <Input id="password_confirmation" label="Confirm password" type="password" autoComplete="new-password" value={form.password_confirmation} onChange={(e) => setForm({ ...form, password_confirmation: e.target.value })} required />
        <Button type="submit" size="lg" className="w-full" loading={busy}>Reset password</Button>
      </form>
    </AuthCard>
  );
}
