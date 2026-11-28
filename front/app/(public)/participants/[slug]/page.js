import { Suspense } from "react";
import ParticipantDetailView from "@/components/public/ParticipantDetailView";
import { LoadingState } from "@/components/ui/States";

export default function ParticipantPage() {
  return (
    <Suspense fallback={<LoadingState className="pt-40" />}>
      <ParticipantDetailView />
    </Suspense>
  );
}
