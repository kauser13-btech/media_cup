"use client";

import Link from "next/link";
import { usePathname, useRouter } from "next/navigation";
import { useEffect, useState } from "react";
import { Emblem } from "@/components/public/Logo";
import { LoadingState } from "@/components/ui/States";
import { useAdminAuth } from "@/lib/adminAuth";
import { cn, initials } from "@/lib/format";

const NAV = [
  { href: "/admin/dashboard", label: "Dashboard", icon: "▦", perm: "dashboard.view" },
  { href: "/admin/participants", label: "Participants", icon: "◈", perm: "participants.view" },
  { href: "/admin/voters", label: "Voters", icon: "☺", perm: "voters.view" },
  { href: "/admin/votes", label: "Votes", icon: "✓", perm: "votes.view" },
  { href: "/admin/leaderboard", label: "Leaderboard", icon: "♛", perm: "leaderboard.view" },
  { href: "/admin/reports", label: "Reports", icon: "▤", perm: "reports.view" },
  { href: "/admin/security", label: "Suspicious activity", icon: "⚠", perm: "security.view" },
  { href: "/admin/settings", label: "Settings & voting", icon: "⚙", perm: "settings.view" },
  { href: "/admin/admin-users", label: "Admin users", icon: "⚿", perm: "admins.manage" },
  { href: "/admin/audit-logs", label: "Audit logs", icon: "☰", perm: "audit.view" },
];

function Sidebar({ onNavigate }) {
  const pathname = usePathname();
  const { can } = useAdminAuth();
  return (
    <div className="flex h-full flex-col bg-navy-950 text-white/80">
      <Link href="/admin/dashboard" className="flex items-center gap-2.5 px-5 py-5" onClick={onNavigate}>
        <Emblem className="h-8 w-8" />
        <span className="leading-tight">
          <span className="block font-display text-base font-bold text-white">ABG MEDIA CUP</span>
          <span className="block text-[10px] font-semibold uppercase tracking-[0.25em] text-gold-300">Admin panel</span>
        </span>
      </Link>
      <div className="gold-rule opacity-50" />
      <nav className="flex-1 space-y-0.5 overflow-y-auto px-3 py-4" aria-label="Admin navigation">
        {NAV.filter((n) => can(n.perm)).map((n) => {
          const active = pathname === n.href || pathname.startsWith(`${n.href}/`);
          return (
            <Link
              key={n.href}
              href={n.href}
              onClick={onNavigate}
              aria-current={active ? "page" : undefined}
              className={cn(
                "flex items-center gap-3 rounded-lg px-3 py-2.5 text-sm font-medium transition",
                active ? "bg-gradient-to-r from-gold-400/20 to-transparent text-gold-200 ring-1 ring-gold-400/30" : "hover:bg-white/5 hover:text-white",
              )}
            >
              <span className="w-5 text-center text-base" aria-hidden="true">{n.icon}</span>
              {n.label}
            </Link>
          );
        })}
      </nav>
      <div className="border-t border-white/10 p-3">
        <Link href="/" target="_blank" className="flex items-center gap-2 rounded-lg px-3 py-2 text-xs text-white/60 hover:bg-white/5 hover:text-white">
          ↗ View public site
        </Link>
      </div>
    </div>
  );
}

function Topbar({ onMenu }) {
  const { admin, logout } = useAdminAuth();
  const [open, setOpen] = useState(false);
  return (
    <header className="sticky top-0 z-30 flex h-16 items-center justify-between gap-4 border-b border-slate-200 bg-white/90 px-4 backdrop-blur sm:px-6">
      <button className="inline-flex h-10 w-10 items-center justify-center rounded-lg ring-1 ring-slate-200 lg:hidden" onClick={onMenu} aria-label="Open navigation">
        <svg viewBox="0 0 24 24" className="h-5 w-5" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round"><path d="M4 7h16M4 12h16M4 17h16" /></svg>
      </button>
      <div className="hidden text-sm text-slate-500 lg:block">ABG MEDIA CUP · Competition administration</div>
      <div className="relative">
        <button onClick={() => setOpen((o) => !o)} className="flex items-center gap-3 rounded-lg px-2 py-1.5 hover:bg-slate-50" aria-expanded={open} aria-haspopup="menu">
          <span className="flex h-9 w-9 items-center justify-center rounded-full bg-navy-800 text-xs font-bold text-gold-300">{initials(admin?.name)}</span>
          <span className="hidden text-left sm:block">
            <span className="block text-sm font-semibold text-navy-900">{admin?.name}</span>
            <span className="block text-xs text-slate-500">{admin?.role?.display_name}</span>
          </span>
        </button>
        {open && (
          <div className="absolute right-0 mt-2 w-56 overflow-hidden rounded-xl border border-slate-200 bg-white py-1 shadow-xl" role="menu" onMouseLeave={() => setOpen(false)}>
            <div className="border-b border-slate-100 px-4 py-2 text-xs text-slate-500">{admin?.email}</div>
            <Link href="/admin/profile" className="block px-4 py-2 text-sm text-navy-900 hover:bg-slate-50" role="menuitem" onClick={() => setOpen(false)}>Profile & security</Link>
            <button onClick={logout} className="block w-full px-4 py-2 text-left text-sm text-red-600 hover:bg-red-50" role="menuitem">Sign out</button>
          </div>
        )}
      </div>
    </header>
  );
}

export default function AdminShell({ children }) {
  const { status } = useAdminAuth();
  const router = useRouter();
  const pathname = usePathname();
  const [drawer, setDrawer] = useState(false);

  useEffect(() => {
    if (status === "guest") router.replace(`/admin/login?next=${encodeURIComponent(pathname)}`);
  }, [status, router, pathname]);

  if (status !== "authenticated") return <LoadingState className="min-h-screen" label="Checking your session…" />;

  return (
    <div className="flex min-h-screen bg-slate-50">
      <aside className="fixed inset-y-0 left-0 z-40 hidden w-64 lg:block"><Sidebar /></aside>
      {drawer && (
        <div className="fixed inset-0 z-50 lg:hidden" role="dialog" aria-modal="true" aria-label="Navigation">
          <div className="absolute inset-0 bg-navy-950/60" onClick={() => setDrawer(false)} />
          <div className="relative h-full w-72 animate-fade-up"><Sidebar onNavigate={() => setDrawer(false)} /></div>
        </div>
      )}
      <div className="flex min-w-0 flex-1 flex-col lg:pl-64">
        <Topbar onMenu={() => setDrawer(true)} />
        <main className="flex-1 px-4 py-6 sm:px-6 lg:px-8">{children}</main>
      </div>
    </div>
  );
}

/** Renders children only when the admin holds the permission(s); otherwise a 403 panel. */
export function RequirePermission({ perm, children }) {
  const { can } = useAdminAuth();
  const perms = Array.isArray(perm) ? perm : [perm];
  if (!can(...perms)) {
    return (
      <div className="mx-auto mt-16 max-w-md rounded-2xl border border-slate-200 bg-white p-8 text-center shadow-card">
        <p className="text-3xl" aria-hidden="true">🔒</p>
        <h1 className="mt-3 font-sans text-lg font-bold text-navy-900">Access restricted</h1>
        <p className="mt-1 text-sm text-slate-500">Your role does not include permission to view this page.</p>
      </div>
    );
  }
  return children;
}
