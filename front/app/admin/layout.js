import { AdminAuthProvider } from "@/lib/adminAuth";

export const metadata = { title: { default: "Admin", template: "%s · ABG MEDIA CUP Admin" }, robots: { index: false, follow: false } };

export default function AdminRootLayout({ children }) {
  return <AdminAuthProvider>{children}</AdminAuthProvider>;
}
