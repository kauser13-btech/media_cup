"use client";

import { useState } from "react";
import PageHeader from "@/components/admin/PageHeader";
import Badge from "@/components/ui/Badge";
import Button from "@/components/ui/Button";
import Card, { CardHeader } from "@/components/ui/Card";
import DataTable from "@/components/ui/DataTable";
import { Input, Select, Toggle } from "@/components/ui/Field";
import Modal, { ConfirmDialog } from "@/components/ui/Modal";
import Pagination from "@/components/ui/Pagination";
import { useToast } from "@/components/ui/Toast";
import { useAdminApi, useAdminAuth } from "@/lib/adminAuth";
import { formatDateTime } from "@/lib/format";
import { useAsync } from "@/lib/hooks";

function RolesMatrix({ roles, permissions, onSaved }) {
  const api = useAdminApi();
  const toast = useToast();
  const [draft, setDraft] = useState(() => Object.fromEntries(roles.map((r) => [r.id, new Set(r.permissions)])));
  const [busy, setBusy] = useState(null);
  const groups = permissions.reduce((acc, p) => ({ ...acc, [p.group]: [...(acc[p.group] ?? []), p] }), {});

  const toggle = (roleId, name) => setDraft((d) => {
    const next = new Set(d[roleId]);
    next.has(name) ? next.delete(name) : next.add(name);
    return { ...d, [roleId]: next };
  });

  const save = async (role) => {
    setBusy(role.id);
    try {
      await api.put(`/roles/${role.id}`, { permissions: [...draft[role.id]] });
      toast.success(`${role.display_name} permissions updated.`);
      onSaved();
    } catch (e) {
      toast.error(e.message);
    } finally {
      setBusy(null);
    }
  };

  return (
    <Card className="mt-6">
      <CardHeader title="Roles & permissions" subtitle="Access is granted by permission, not by role name. Super Admin always holds every permission." />
      <div className="overflow-x-auto">
        <table className="min-w-full text-sm">
          <thead className="bg-slate-50">
            <tr>
              <th className="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wide text-slate-500">Permission</th>
              {roles.map((r) => <th key={r.id} className="px-4 py-3 text-center text-xs font-semibold uppercase tracking-wide text-slate-500">{r.display_name}</th>)}
            </tr>
          </thead>
          <tbody className="divide-y divide-slate-100">
            {Object.entries(groups).map(([group, perms]) => (
              <>
                <tr key={`g-${group}`} className="bg-slate-50/50"><td colSpan={roles.length + 1} className="px-4 py-1.5 text-xs font-bold uppercase tracking-widest text-gold-700">{group}</td></tr>
                {perms.map((p) => (
                  <tr key={p.id}>
                    <td className="px-4 py-2"><span className="font-mono text-xs text-navy-900">{p.name}</span><span className="block text-xs text-slate-500">{p.description}</span></td>
                    {roles.map((r) => (
                      <td key={r.id} className="px-4 py-2 text-center">
                        <input type="checkbox" aria-label={`${r.display_name}: ${p.name}`} className="h-4 w-4 accent-navy-700" checked={r.name === "super_admin" || draft[r.id].has(p.name)} disabled={r.name === "super_admin"} onChange={() => toggle(r.id, p.name)} />
                      </td>
                    ))}
                  </tr>
                ))}
              </>
            ))}
          </tbody>
          <tfoot>
            <tr>
              <td />
              {roles.map((r) => <td key={r.id} className="px-4 py-3 text-center">{r.name !== "super_admin" && <Button size="sm" variant="outline" loading={busy === r.id} onClick={() => save(r)}>Save</Button>}</td>)}
            </tr>
          </tfoot>
        </table>
      </div>
    </Card>
  );
}

export default function AdminUsersView() {
  const api = useAdminApi();
  const { admin: me } = useAdminAuth();
  const toast = useToast();
  const [page, setPage] = useState(1);
  const users = useAsync(() => api.get("/admin-users", { page }), [api, page]);
  const roles = useAsync(() => api.get("/roles"), [api]);
  const [editing, setEditing] = useState(null);
  const [form, setForm] = useState({});
  const [errors, setErrors] = useState({});
  const [busy, setBusy] = useState(false);
  const [removing, setRemoving] = useState(null);

  const openForm = (u) => {
    setErrors({});
    setEditing(u ?? {});
    setForm(u ? { name: u.name, email: u.email, role_id: u.role?.id, is_active: u.is_active, password: "" } : { name: "", email: "", role_id: "", password: "", is_active: true });
  };

  const save = async () => {
    setBusy(true);
    setErrors({});
    const body = { ...form };
    if (!body.password) delete body.password;
    try {
      if (editing.id) await api.put(`/admin-users/${editing.id}`, body);
      else await api.post("/admin-users", body);
      toast.success(editing.id ? "Admin user updated." : "Admin user created.");
      setEditing(null);
      users.refresh();
      roles.refresh();
    } catch (e) {
      if (e.errors) setErrors(Object.fromEntries(Object.entries(e.errors).map(([k, v]) => [k, v[0]])));
      else toast.error(e.message);
    } finally {
      setBusy(false);
    }
  };

  return (
    <>
      <PageHeader title="Admin users" subtitle="Manage who can access the admin panel." actions={<Button variant="gold" onClick={() => openForm(null)}>+ New admin</Button>} />
      <Card>
        <DataTable
          rows={users.data} loading={users.loading} error={users.error} onRetry={users.reload}
          columns={[
            { key: "name", header: "Name", render: (u) => <span className="font-semibold text-navy-900">{u.name}{u.id === me?.id && <span className="ml-2 text-xs font-normal text-slate-400">(you)</span>}</span> },
            { key: "email", header: "Email" },
            { key: "role", header: "Role", render: (u) => <Badge tone="navy">{u.role?.display_name}</Badge> },
            { key: "2fa", header: "2FA", render: (u) => (u.two_factor_enabled ? <Badge tone="green">On</Badge> : <Badge>Off</Badge>) },
            { key: "status", header: "Status", render: (u) => (u.is_active ? <Badge tone="green" dot>Active</Badge> : <Badge tone="red" dot>Inactive</Badge>) },
            { key: "last", header: "Last login", render: (u) => formatDateTime(u.last_login_at) },
            { key: "x", header: "", className: "text-right", render: (u) => (
              <div className="flex justify-end gap-1">
                <Button size="sm" variant="ghost" onClick={() => openForm(u)}>Edit</Button>
                {u.id !== me?.id && <Button size="sm" variant="ghost" className="!text-red-600" onClick={() => setRemoving(u)}>Remove</Button>}
              </div>
            ) },
          ]}
        />
        <div className="p-4"><Pagination meta={users.meta} onPage={setPage} /></div>
      </Card>

      {roles.data && <RolesMatrix key={JSON.stringify(roles.data.roles.map((r) => r.permissions))} roles={roles.data.roles} permissions={roles.data.permissions} onSaved={roles.refresh} />}

      <Modal open={!!editing} onClose={() => setEditing(null)} title={editing?.id ? `Edit ${editing.name}` : "New admin user"}
        footer={<><Button variant="outline" onClick={() => setEditing(null)}>Cancel</Button><Button variant="gold" loading={busy} onClick={save}>{editing?.id ? "Save" : "Create"}</Button></>}>
        <div className="space-y-4">
          <Input id="au-name" label="Name" required value={form.name ?? ""} error={errors.name} onChange={(e) => setForm({ ...form, name: e.target.value })} />
          <Input id="au-email" label="Email" type="email" required value={form.email ?? ""} error={errors.email} onChange={(e) => setForm({ ...form, email: e.target.value })} />
          <Select id="au-role" label="Role" required value={form.role_id ?? ""} error={errors.role_id} disabled={editing?.id === me?.id} onChange={(e) => setForm({ ...form, role_id: Number(e.target.value) })}>
            <option value="">Select role…</option>
            {roles.data?.roles.map((r) => <option key={r.id} value={r.id}>{r.display_name} — {r.description}</option>)}
          </Select>
          <Input id="au-pass" label={editing?.id ? "New password (optional)" : "Password"} type="password" autoComplete="new-password" required={!editing?.id} value={form.password ?? ""} error={errors.password} onChange={(e) => setForm({ ...form, password: e.target.value })} hint="Min. 12 characters, mixed case, number and symbol." />
          {editing?.id && editing.id !== me?.id && <Toggle id="au-active" label="Active" description="Inactive admins are signed out immediately." checked={!!form.is_active} onChange={(v) => setForm({ ...form, is_active: v })} />}
        </div>
      </Modal>

      <ConfirmDialog open={!!removing} onClose={() => setRemoving(null)} loading={busy} title={`Remove ${removing?.name}?`} confirmLabel="Remove" message="The admin will lose access immediately. Their audit history is retained."
        onConfirm={async () => {
          setBusy(true);
          try { await api.del(`/admin-users/${removing.id}`); toast.success("Admin user removed."); setRemoving(null); users.refresh(); }
          catch (e) { toast.error(e.message); } finally { setBusy(false); }
        }} />
    </>
  );
}
