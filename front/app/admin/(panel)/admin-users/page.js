import { RequirePermission } from "@/components/admin/AdminShell";
import AdminUsersView from "@/components/admin/views/AdminUsersView";

export const metadata = { title: "Admin users" };

export default function Page() {
  return (
    <RequirePermission perm="admins.manage">
      <AdminUsersView />
    </RequirePermission>
  );
}
