import { RequirePermission } from "@/components/admin/AdminShell";
import VotesView from "@/components/admin/views/VotesView";

export const metadata = { title: "Votes" };

export default function Page() {
  return (
    <RequirePermission perm="votes.view">
      <VotesView />
    </RequirePermission>
  );
}
