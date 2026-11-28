import Link from "next/link";
import { cn } from "@/lib/format";
import Spinner from "./Spinner";

const variants = {
  gold: "bg-gradient-to-b from-gold-300 to-gold-500 text-navy-950 shadow-gold hover:from-gold-200 hover:to-gold-400 disabled:from-slate-200 disabled:to-slate-300 disabled:text-slate-500 disabled:shadow-none",
  navy: "bg-navy-800 text-white hover:bg-navy-700 disabled:bg-slate-300 disabled:text-slate-500",
  outline: "border border-navy-200 bg-white text-navy-800 hover:border-navy-400 hover:bg-navy-50 disabled:text-slate-400",
  ghostLight: "border border-white/25 bg-white/5 text-white hover:bg-white/15 backdrop-blur disabled:opacity-50",
  ghost: "text-navy-700 hover:bg-navy-50 disabled:text-slate-400",
  danger: "bg-red-600 text-white hover:bg-red-700 disabled:bg-red-300",
  success: "bg-emerald-600 text-white hover:bg-emerald-700 disabled:bg-emerald-300",
};
const sizes = {
  sm: "h-8 px-3 text-xs gap-1.5",
  md: "h-10 px-4 text-sm gap-2",
  lg: "h-12 px-6 text-base gap-2",
};

export default function Button({ as, href, variant = "navy", size = "md", loading = false, className, children, disabled, ...props }) {
  const classes = cn(
    "inline-flex items-center justify-center rounded-lg font-semibold transition-all duration-200 active:scale-[0.98] disabled:cursor-not-allowed select-none whitespace-nowrap",
    variants[variant],
    sizes[size],
    className,
  );
  if (href && !disabled) {
    return (
      <Link href={href} className={classes} {...props}>
        {children}
      </Link>
    );
  }
  const Comp = as || "button";
  return (
    <Comp className={classes} disabled={disabled || loading} aria-busy={loading || undefined} {...props}>
      {loading && <Spinner className="h-4 w-4" />}
      {children}
    </Comp>
  );
}
