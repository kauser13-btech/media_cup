import { Inter, Playfair_Display } from "next/font/google";
import { ToastProvider } from "@/components/ui/Toast";
import "./globals.css";

const inter = Inter({ variable: "--font-inter", subsets: ["latin"], display: "swap" });
const playfair = Playfair_Display({ variable: "--font-playfair", subsets: ["latin"], weight: ["600", "700", "800"], display: "swap" });

export const metadata = {
  metadataBase: new URL(process.env.NEXT_PUBLIC_SITE_URL || "http://localhost:3000"),
  title: { default: "ABG MEDIA CUP — One Vote. One Voice. One Champion.", template: "%s · ABG MEDIA CUP" },
  description: "A national media competition where audiences vote for their preferred television channels, newspapers, online news portals and radio stations in Bangladesh.",
  openGraph: {
    title: "ABG MEDIA CUP",
    description: "One Vote. One Voice. One Champion. Vote for your favourite media organisation.",
    type: "website",
  },
};

export const viewport = {
  themeColor: "#0a1733",
  width: "device-width",
  initialScale: 1,
};

export default function RootLayout({ children }) {
  return (
    <html lang="en" className={`${inter.variable} ${playfair.variable} h-full`}>
      {/* suppressHydrationWarning: browser extensions (e.g. ColorZilla) add attributes to <body> before React loads. */}
      <body className="min-h-full flex flex-col" suppressHydrationWarning>
        <ToastProvider>{children}</ToastProvider>
      </body>
    </html>
  );
}
