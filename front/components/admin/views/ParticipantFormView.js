"use client";

import Link from "next/link";
import { useParams, useRouter } from "next/navigation";
import { useEffect, useState } from "react";
import { VotesByDateChart } from "@/components/admin/Charts";
import KpiCard from "@/components/admin/KpiCard";
import PageHeader from "@/components/admin/PageHeader";
import ParticipantLogo from "@/components/public/ParticipantLogo";
import Button from "@/components/ui/Button";
import Card, { CardHeader } from "@/components/ui/Card";
import { Input, Label, Select, Textarea, Toggle } from "@/components/ui/Field";
import { ErrorState, LoadingState } from "@/components/ui/States";
import { useToast } from "@/components/ui/Toast";
import { useAdminApi, useAdminAuth } from "@/lib/adminAuth";
import { formatDateTime } from "@/lib/format";
import { useAsync } from "@/lib/hooks";

const EMPTY = { name: "", slug: "", category_id: "", description: "", website_url: "", display_order: "", is_active: true, voting_enabled: true, is_featured: false };

export default function ParticipantFormView({ mode }) {
  const { id } = useParams();
  const editing = mode === "edit";
  const api = useAdminApi();
  const { can } = useAdminAuth();
  const router = useRouter();
  const toast = useToast();
  const readOnly = !can("participants.manage");

  const categories = useAsync(() => api.get("/categories"), [api]);
  const existing = useAsync(() => (editing ? api.get(`/participants/${id}`) : Promise.resolve({ data: null })), [api, id, editing]);

  const [form, setForm] = useState(EMPTY);
  const [logo, setLogo] = useState(null);
  const [preview, setPreview] = useState(null);
  const [removeLogo, setRemoveLogo] = useState(false);
  const [errors, setErrors] = useState({});
  const [busy, setBusy] = useState(false);
  const [loadedId, setLoadedId] = useState(null);

  const p = existing.data?.participant;
  if (p && loadedId !== p.id) {
    setLoadedId(p.id);
    setForm({
      name: p.name, slug: p.slug, category_id: String(p.category_id), description: p.description ?? "", website_url: p.website_url ?? "",
      display_order: String(p.display_order ?? ""), is_active: p.is_active,
      voting_enabled: p.competition?.voting_enabled ?? true, is_featured: p.competition?.is_featured ?? false,
    });
  }

  // Revoke the object URL when it is replaced or the page unmounts.
  useEffect(() => () => preview && URL.revokeObjectURL(preview), [preview]);

  const pickLogo = (file) => {
    setLogo(file);
    setRemoveLogo(false);
    setPreview(file ? URL.createObjectURL(file) : null);
  };

  const submit = async (e) => {
    e.preventDefault();
    setBusy(true);
    setErrors({});
    const fd = new FormData();
    Object.entries(form).forEach(([k, v]) => {
      if (k === "slug" && !v) return;
      if (k === "display_order" && v === "") return;
      fd.append(k, typeof v === "boolean" ? (v ? "1" : "0") : v);
    });
    if (logo) fd.append("logo", logo);
    if (removeLogo) fd.append("remove_logo", "1");
    try {
      const res = editing ? await api.put(`/participants/${id}`, fd) : await api.post("/participants", fd);
      toast.success(res.message);
      if (editing) {
        existing.refresh();
        pickLogo(null);
      } else router.push(`/admin/participants/${res.data.id}/edit`);
    } catch (err) {
      if (err.errors) setErrors(Object.fromEntries(Object.entries(err.errors).map(([k, v]) => [k, v[0]])));
      toast.error(err.message);
    } finally {
      setBusy(false);
    }
  };

  if (categories.loading || (editing && existing.loading && !p)) return <LoadingState />;
  if (existing.error) return <ErrorState error={existing.error} onRetry={existing.reload} />;

  const stats = existing.data?.stats;
  const shownLogo = preview ? { name: form.name, logo_url: preview } : removeLogo ? { name: form.name } : p ? p : { name: form.name || "New" };

  return (
    <>
      <PageHeader
        breadcrumb={<Link href="/admin/participants" className="hover:underline">Participants</Link>}
        title={editing ? p?.name : "New participant"}
        subtitle={editing ? `Last updated ${formatDateTime(p?.updated_at)}` : "Add a new media organisation to the competition."}
        actions={editing && <Button href={`/participants/${p?.slug}`} target="_blank" variant="outline" size="sm">View public page ↗</Button>}
      />

      {editing && stats && (
        <div className="mb-6 grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
          <KpiCard label="Valid votes" value={stats.valid_votes} accent hint={p.competition?.rank ? `Rank #${p.competition.rank}` : undefined} />
          <KpiCard label="Invalidated" value={stats.invalidated_votes} />
          <KpiCard label="Votes today" value={stats.votes_today} />
          <KpiCard label="Last vote"><span className="font-sans text-base">{stats.last_vote_at ? formatDateTime(stats.last_vote_at) : "—"}</span></KpiCard>
        </div>
      )}

      <form onSubmit={submit} className="grid gap-6 lg:grid-cols-[1fr_340px]">
        <Card>
          <CardHeader title="Details" />
          <fieldset disabled={readOnly} className="grid gap-5 p-5 sm:grid-cols-2">
            <Input id="name" label="Name" required value={form.name} error={errors.name} onChange={(e) => setForm({ ...form, name: e.target.value })} className="sm:col-span-2" />
            <Select id="category_id" label="Category" required value={form.category_id} error={errors.category_id} onChange={(e) => setForm({ ...form, category_id: e.target.value })}>
              <option value="">Select a category…</option>
              {categories.data?.map((c) => <option key={c.id} value={c.id}>{c.name}</option>)}
            </Select>
            <Input id="slug" label="URL slug" value={form.slug} error={errors.slug} onChange={(e) => setForm({ ...form, slug: e.target.value })} hint="Leave blank to generate from the name." />
            <Textarea id="description" label="Description" rows={5} value={form.description} error={errors.description} onChange={(e) => setForm({ ...form, description: e.target.value })} className="sm:col-span-2" />
            <Input id="website_url" label="Website" type="url" placeholder="https://" value={form.website_url} error={errors.website_url} onChange={(e) => setForm({ ...form, website_url: e.target.value })} />
            <Input id="display_order" label="Display order" type="number" min="0" value={form.display_order} error={errors.display_order} onChange={(e) => setForm({ ...form, display_order: e.target.value })} hint="Lower numbers appear first." />
          </fieldset>
        </Card>

        <div className="space-y-6">
          <Card>
            <CardHeader title="Logo" subtitle="PNG, JPG or WebP, up to 2 MB." />
            <div className="flex flex-col items-center gap-4 p-5">
              <ParticipantLogo participant={shownLogo} size="xl" />
              {!readOnly && (
                <>
                  <Label htmlFor="logo" className="sr-only">Upload logo</Label>
                  <input id="logo" type="file" accept="image/png,image/jpeg,image/webp" onChange={(e) => pickLogo(e.target.files?.[0] ?? null)} className="block w-full text-sm text-slate-600 file:mr-3 file:rounded-lg file:border-0 file:bg-navy-50 file:px-3 file:py-2 file:text-sm file:font-semibold file:text-navy-700 hover:file:bg-navy-100" />
                  {errors.logo && <p className="text-xs text-red-600">{errors.logo}</p>}
                  {(p?.logo_url || logo) && !removeLogo && (
                    <button type="button" className="text-xs font-medium text-red-600 hover:underline" onClick={() => { pickLogo(null); setRemoveLogo(true); }}>Remove logo</button>
                  )}
                </>
              )}
            </div>
          </Card>
          <Card>
            <CardHeader title="Visibility & voting" />
            <div className="space-y-5 p-5">
              <Toggle id="is_active" label="Active" description="Inactive participants are hidden from the public site." checked={form.is_active} disabled={readOnly} onChange={(v) => setForm({ ...form, is_active: v })} />
              <Toggle id="voting_enabled" label="Voting enabled" description="When off, the participant stays visible but cannot receive votes." checked={form.voting_enabled} disabled={readOnly} onChange={(v) => setForm({ ...form, voting_enabled: v })} />
              <Toggle id="is_featured" label="Featured on homepage" checked={form.is_featured} disabled={readOnly} onChange={(v) => setForm({ ...form, is_featured: v })} />
            </div>
          </Card>
          {!readOnly && (
            <div className="flex gap-3">
              <Button type="submit" variant="gold" loading={busy} className="flex-1">{editing ? "Save changes" : "Create participant"}</Button>
              <Button href="/admin/participants" variant="outline">Cancel</Button>
            </div>
          )}
        </div>
      </form>

      {editing && stats?.daily?.length > 0 && (
        <Card className="mt-6">
          <CardHeader title="Daily votes" subtitle="Last 14 days" />
          <div className="p-4"><VotesByDateChart data={stats.daily} showInvalid={false} /></div>
        </Card>
      )}
    </>
  );
}
