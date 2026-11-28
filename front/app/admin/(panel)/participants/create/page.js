import { RequirePermission } from "@/components/admin/AdminShell";
import ParticipantFormView from "@/components/admin/views/ParticipantFormView";

export const metadata = { title: "New participant" };

export default function Page() {
  return (
    <RequirePermission perm="participants.manage">
      <ParticipantFormView mode="create" />
    </RequirePermission>
  );
}
