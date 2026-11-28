import { RequirePermission } from "@/components/admin/AdminShell";
import ParticipantsAdminView from "@/components/admin/views/ParticipantsAdminView";

export const metadata = { title: "Participants" };

export default function Page() {
  return (
    <RequirePermission perm="participants.view">
      <ParticipantsAdminView />
    </RequirePermission>
  );
}
