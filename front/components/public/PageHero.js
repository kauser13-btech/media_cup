import { cn } from "@/lib/format";

/** Compact navy hero used at the top of inner public pages. */
export default function PageHero({ eyebrow, title, subtitle, children, className }) {
  return (
    <section className={cn("bg-navy-radial relative overflow-hidden pb-12 pt-28 text-white sm:pb-16 sm:pt-36", className)}>
      <div className="container-page relative">
        {eyebrow && <p className="text-xs font-semibold uppercase tracking-[0.3em] text-gold-300">{eyebrow}</p>}
        <h1 className="mt-3 font-display text-3xl font-bold sm:text-5xl">{title}</h1>
        {subtitle && <p className="mt-4 max-w-2xl text-base text-white/70 sm:text-lg">{subtitle}</p>}
        {children}
      </div>
      <div className="gold-rule absolute inset-x-0 bottom-0" />
    </section>
  );
}
