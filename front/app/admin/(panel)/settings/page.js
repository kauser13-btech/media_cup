import { RequirePermission } from "@/components/admin/AdminShell";
import SettingsView from "@/components/admin/views/SettingsView";

export const metadata = { title: "Settings" };

export default function Page() {
  return (
    <RequirePermission perm="settings.view">
      <SettingsView />
    </RequirePermission>
  );
}
