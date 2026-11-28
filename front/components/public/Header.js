"use client";

import Link from "next/link";
import { usePathname } from "next/navigation";
import { useEffect, useState } from "react";
import { cn } from "@/lib/format";
import { useCompetition } from "./CompetitionProvider";
import VotingStatus from "./VotingStatus";

const NAV = [
  { href: "/", label: "Home" },
  { href: "/participants", label: "Participants" },
  { href: "/leaderboard", label: "Leaderboard" },
];

export default function Header() {
  const pathname = usePathname();
  const [open, setOpen] = useState(false);
  const [scrolled, setScrolled] = useState(false);
  const { competition } = useCompetition();
  const isHome = pathname === "/";
  const transparent = isHome && !scrolled && !open;

  useEffect(() => {
    const onScroll = () => setScrolled(window.scrollY > 24);
    onScroll();
    window.addEventListener("scroll", onScroll, { passive: true });
    return () => window.removeEventListener("scroll", onScroll);
  }, []);

  const isActive = (href) => (href === "/" ? pathname === "/" : pathname.startsWith(href));

  return (
    <header className={cn("fixed inset-x-0 top-0 z-50 transition-all duration-300", transparent ? "bg-transparent" : "bg-navy-950/95 shadow-lg shadow-navy-950/20 backdrop-blur")}>
      <div className="container-page flex h-16 items-center justify-between gap-4 sm:h-20">
        <nav className="hidden items-center gap-1 lg:flex" aria-label="Main navigation">
          {NAV.map((item) => (
            <Link
              key={item.href}
              href={item.href}
              className={cn(
                "relative rounded-lg px-3.5 py-2 text-sm font-medium transition-colors",
                isActive(item.href) ? "text-gold-300" : "text-white/80 hover:text-white",
              )}
              aria-current={isActive(item.href) ? "page" : undefined}
            >
              {item.label}
              {isActive(item.href) && <span className="absolute inset-x-3 -bottom-0.5 h-0.5 rounded-full bg-gold-400" />}
            </Link>
          ))}
        </nav>
        <div className="hidden items-center gap-3 lg:flex">
          {competition && <VotingStatus state={competition.voting.state} className="!bg-white/10 !text-white !ring-white/20" />}
        </div>
        <button
          className="ml-auto inline-flex h-10 w-10 items-center justify-center rounded-lg text-white ring-1 ring-white/20 lg:hidden"
          onClick={() => setOpen((o) => !o)}
          aria-expanded={open}
          aria-controls="mobile-nav"
          aria-label={open ? "Close menu" : "Open menu"}
        >
          <svg viewBox="0 0 24 24" className="h-5 w-5" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round">
            {open ? <path d="M6 6l12 12M18 6 6 18" /> : <path d="M4 7h16M4 12h16M4 17h16" />}
          </svg>
        </button>
      </div>
      {open && (
        <nav id="mobile-nav" className="animate-fade-up border-t border-white/10 bg-navy-950 px-4 pb-6 pt-2 lg:hidden" aria-label="Mobile navigation">
          {NAV.map((item) => (
            <Link
              key={item.href}
              href={item.href}
              onClick={() => setOpen(false)}
              className={cn("block rounded-lg px-3 py-3 text-base font-medium", isActive(item.href) ? "bg-white/10 text-gold-300" : "text-white/85")}
            >
              {item.label}
            </Link>
          ))}
          <div className="mt-4 flex items-center justify-between gap-3 px-3">
            {competition && <VotingStatus state={competition.voting.state} className="!bg-white/10 !text-white !ring-white/20" />}
          </div>
        </nav>
      )}
    </header>
  );
}
