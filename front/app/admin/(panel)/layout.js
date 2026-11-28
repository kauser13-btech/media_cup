import { Suspense } from "react";
import AdminShell from "@/components/admin/AdminShell";
import { LoadingState } from "@/components/ui/States";

export default function PanelLayout({ children }) {
  return (
    <Suspense fallback={<LoadingState className="min-h-screen" />}>
      <AdminShell>{children}</AdminShell>
    </Suspense>
  );
}
