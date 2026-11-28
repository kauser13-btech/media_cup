import { cn, initials } from "@/lib/format";

const sizes = { sm: "h-10 w-10 text-xs", md: "h-14 w-14 text-sm", lg: "h-20 w-20 text-lg", xl: "h-28 w-28 text-2xl" };

/** Uploaded logo, or an elegant monogram when no official logo has been uploaded yet. */
export default function ParticipantLogo({ participant, size = "md", className }) {
  const cls = cn("relative shrink-0 overflow-hidden rounded-xl ring-1 ring-slate-200 bg-white", sizes[size], className);
  if (participant?.logo_url) {
    return (
      <div className={cls}>
        <img src={participant.logo_url} alt={`${participant.name} logo`} className="h-full w-full object-contain p-1.5" loading="lazy" />
      </div>
    );
  }
  return (
    <div className={cn(cls, "flex items-center justify-center bg-gradient-to-br from-navy-800 to-navy-950 ring-gold-400/40")} aria-label={`${participant?.name ?? "Participant"} monogram`} role="img">
      <span className="font-display font-bold tracking-wider text-gold-300">{initials(participant?.name)}</span>
    </div>
  );
}
