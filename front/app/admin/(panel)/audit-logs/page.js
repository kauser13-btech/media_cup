import { RequirePermission } from "@/components/admin/AdminShell";
import AuditLogsView from "@/components/admin/views/AuditLogsView";

export const metadata = { title: "Audit logs" };

export default function Page() {
  return (
    <RequirePermission perm="audit.view">
      <AuditLogsView />
    </RequirePermission>
  );
}
