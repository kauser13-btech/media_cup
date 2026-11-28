import { RequirePermission } from "@/components/admin/AdminShell";
import DashboardView from "@/components/admin/views/DashboardView";

export const metadata = { title: "Dashboard" };

export default function DashboardPage() {
  return (
    <RequirePermission perm="dashboard.view">
      <DashboardView />
    </RequirePermission>
  );
}
