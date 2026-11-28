import { Suspense } from "react";
import VoteWizard from "@/components/public/VoteWizard";
import { LoadingState } from "@/components/ui/States";

export const metadata = { title: "Cast your vote", robots: { index: false } };

export default function VotePage() {
  return (
    <Suspense fallback={<LoadingState className="pt-40" />}>
      <VoteWizard />
    </Suspense>
  );
}
