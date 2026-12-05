import { Suspense } from "react";
import LeaderboardView from "@/components/public/LeaderboardView";
import { serverPublicApi } from "@/lib/serverApi";

export const metadata = { title: "Live Leaderboard", description: "Live ABG MEDIA CUP rankings based on verified votes." };

async function LeaderboardContent() {
  const initialResponse = await serverPublicApi.leaderboard();
  return <LeaderboardView initialResponse={initialResponse} />;
}

export default function LeaderboardPage() {
  return (
    <Suspense fallback={<LeaderboardView />}>
      <LeaderboardContent />
    </Suspense>
  );
}
