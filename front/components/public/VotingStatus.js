import Badge from "@/components/ui/Badge";
import { cn } from "@/lib/format";

const map = {
  open: { label: "Voting open", tone: "green" },
  paused: { label: "Voting paused", tone: "amber" },
  not_started: { label: "Opening soon", tone: "navy" },
  ended: { label: "Voting ended", tone: "gray" },
  closed: { label: "Voting closed", tone: "gray" },
};

export function votingLabel(state) {
  return map[state]?.label ?? "Voting closed";
}

export default function VotingStatus({ state, className }) {
  const s = map[state] ?? map.closed;
  return (
    <Badge tone={s.tone} className={className}>
      <span className={cn("relative flex h-2 w-2")} aria-hidden="true">
        {state === "open" && <span className="absolute inline-flex h-full w-full animate-ping rounded-full bg-emerald-400 opacity-75" />}
        <span className="relative inline-flex h-2 w-2 rounded-full bg-current" />
      </span>
      {s.label}
    </Badge>
  );
}
