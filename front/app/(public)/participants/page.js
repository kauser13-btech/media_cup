import { Suspense } from "react";
import ParticipantsView from "@/components/public/ParticipantsView";
import { LoadingState } from "@/components/ui/States";
import { serverPublicApi } from "@/lib/serverApi";

export const metadata = { title: "Participants", description: "All participating media organisations in ABG MEDIA CUP." };

async function ParticipantsContent({ searchParams }) {
  const sp = await searchParams;
  const query = {
    search: typeof sp?.search === "string" ? sp.search : undefined,
    category: typeof sp?.category === "string" ? sp.category : undefined,
    sort: typeof sp?.sort === "string" ? sp.sort : "order",
  };
  const initialResponse = await serverPublicApi.participants(undefined, query);
  return <ParticipantsView initialResponse={initialResponse} />;
}

export default function ParticipantsPage({ searchParams }) {
  return (
    <Suspense fallback={<LoadingState className="pt-40" />}>
      <ParticipantsContent searchParams={searchParams} />
    </Suspense>
  );
}
