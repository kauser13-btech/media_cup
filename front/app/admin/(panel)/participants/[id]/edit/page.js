import { Suspense } from "react";
import { RequirePermission } from "@/components/admin/AdminShell";
import ParticipantFormView from "@/components/admin/views/ParticipantFormView";
import { LoadingState } from "@/components/ui/States";

export const metadata = { title: "Edit participant" };

export default function Page() {
  return (
    <RequirePermission perm="participants.view">
      <Suspense fallback={<LoadingState />}>
        <ParticipantFormView mode="edit" />
      </Suspense>
    </RequirePermission>
  );
}
