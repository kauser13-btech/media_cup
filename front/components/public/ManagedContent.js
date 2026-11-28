"use client";

import { Skeleton } from "@/components/ui/States";
import { useCompetition } from "./CompetitionProvider";

/** Renders admin-managed text (voting rules / terms) from competition settings as safe plain text. */
export default function ManagedContent({ field }) {
  const { competition, loading } = useCompetition();
  if (loading && !competition) {
    return (
      <div className="space-y-3">
        <Skeleton className="h-4 w-full" />
        <Skeleton className="h-4 w-5/6" />
        <Skeleton className="h-4 w-4/6" />
      </div>
    );
  }
  const text = competition?.content?.[field] || "";
  return (
    <div className="prose-rules">
      {text.split(/\n+/).filter(Boolean).map((line, i) => (
        <p key={i}>{line}</p>
      ))}
    </div>
  );
}
