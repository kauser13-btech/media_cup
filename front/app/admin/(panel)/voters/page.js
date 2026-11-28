import { RequirePermission } from "@/components/admin/AdminShell";
import VotersView from "@/components/admin/views/VotersView";

export const metadata = { title: "Voters" };

export default function Page() {
  return (
    <RequirePermission perm="voters.view">
      <VotersView />
    </RequirePermission>
  );
}
