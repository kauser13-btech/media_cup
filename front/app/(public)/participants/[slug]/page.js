import { Suspense } from "react";
import ParticipantDetailView from "@/components/public/ParticipantDetailView";
import { LoadingState } from "@/components/ui/States";
import { serverPublicApi } from "@/lib/serverApi";

async function ParticipantContent({ params }) {
  const { slug } = await params;
  const initialResponse = slug ? await serverPublicApi.participant(slug) : null;
  return <ParticipantDetailView initialResponse={initialResponse} />;
}

export default function ParticipantPage({ params }) {
  return (
    <Suspense fallback={<LoadingState className="pt-40" />}>
      <ParticipantContent params={params} />
    </Suspense>
  );
}
