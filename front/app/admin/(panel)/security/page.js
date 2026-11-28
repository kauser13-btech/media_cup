import { RequirePermission } from "@/components/admin/AdminShell";
import SecurityView from "@/components/admin/views/SecurityView";

export const metadata = { title: "Suspicious activity" };

export default function Page() {
  return (
    <RequirePermission perm="security.view">
      <SecurityView />
    </RequirePermission>
  );
}
