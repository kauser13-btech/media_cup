import { Suspense } from "react";
import { ResetPasswordView } from "@/components/admin/views/PasswordViews";

export const metadata = { title: "Reset password" };

export default function ResetPasswordPage() {
  return (
    <Suspense>
      <ResetPasswordView />
    </Suspense>
  );
}
