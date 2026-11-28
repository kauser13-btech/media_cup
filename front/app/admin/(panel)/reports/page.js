import { RequirePermission } from "@/components/admin/AdminShell";
import ReportsView from "@/components/admin/views/ReportsView";

export const metadata = { title: "Reports" };

export default function Page() {
  return (
    <RequirePermission perm="reports.view">
      <ReportsView />
    </RequirePermission>
  );
}
