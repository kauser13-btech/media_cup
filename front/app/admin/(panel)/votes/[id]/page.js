import { RequirePermission } from "@/components/admin/AdminShell";
import VoteDetailView from "@/components/admin/views/VoteDetailView";

export const metadata = { title: "Vote details" };

export default function Page() {
  return (
    <RequirePermission perm="votes.view">
      <VoteDetailView />
    </RequirePermission>
  );
}
