import { RequirePermission } from "@/components/admin/AdminShell";
import AdminLeaderboardView from "@/components/admin/views/AdminLeaderboardView";

export const metadata = { title: "Leaderboard" };

export default function Page() {
  return (
    <RequirePermission perm="leaderboard.view">
      <AdminLeaderboardView />
    </RequirePermission>
  );
}
