import { Suspense } from "react";
import ParticipantsView from "@/components/public/ParticipantsView";
import { LoadingState } from "@/components/ui/States";

export const metadata = { title: "Participants", description: "All participating media organisations in ABG MEDIA CUP." };

export default function ParticipantsPage() {
  return (
    <Suspense fallback={<LoadingState className="pt-40" />}>
      <ParticipantsView />
    </Suspense>
  );
}
