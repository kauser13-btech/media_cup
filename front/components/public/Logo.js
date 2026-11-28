import Link from "next/link";
import { cn } from "@/lib/format";

/** ABG MEDIA CUP wordmark with a trophy emblem (pure SVG, no external assets). */
export function Emblem({ className }) {
  return (
    <svg viewBox="0 0 48 48" className={cn("h-9 w-9", className)} aria-hidden="true">
      <defs>
        <linearGradient id="abg-gold" x1="0" y1="0" x2="1" y2="1">
          <stop offset="0" stopColor="#faf0cc" />
          <stop offset="0.45" stopColor="#e4b53a" />
          <stop offset="1" stopColor="#b27a19" />
        </linearGradient>
      </defs>
      <circle cx="24" cy="24" r="23" fill="#0a1733" stroke="url(#abg-gold)" strokeWidth="2" />
      <path d="M15 12h18v4a9 9 0 0 1-18 0v-4Z" fill="url(#abg-gold)" />
      <path d="M15 14h-3a4 4 0 0 0 4 5M33 14h3a4 4 0 0 1-4 5" stroke="url(#abg-gold)" strokeWidth="1.8" fill="none" strokeLinecap="round" />
      <path d="M22 25h4v5h-4z" fill="url(#abg-gold)" />
      <path d="M17 34h14l-1.5-4h-11L17 34Z" fill="url(#abg-gold)" />
      <path d="m24 14.2 1.2 2.4 2.6.4-1.9 1.8.5 2.6-2.4-1.2-2.4 1.2.5-2.6-1.9-1.8 2.6-.4 1.2-2.4Z" fill="#0a1733" />
    </svg>
  );
}

export default function Logo({ light = false, className }) {
  return (
    <Link href="/" className={cn("group flex items-center gap-2.5", className)} aria-label="ABG MEDIA CUP — Home">
      <Emblem className="transition-transform duration-300 group-hover:rotate-[-6deg]" />
      <span className="leading-none">
        <span className={cn("block font-display text-lg font-bold tracking-wide", light ? "text-white" : "text-navy-900")}>ABG MEDIA CUP</span>
        <span className={cn("block text-[10px] font-semibold uppercase tracking-[0.28em]", light ? "text-gold-300" : "text-gold-600")}>National Media Awards</span>
      </span>
    </Link>
  );
}
