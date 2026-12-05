import { Suspense } from "react";
import HomeView from "@/components/public/HomeView";
import { serverPublicApi } from "@/lib/serverApi";

async function HomeContent() {
  const [participantsRes, leaderboardRes] = await Promise.all([
    serverPublicApi.participants(),
    serverPublicApi.leaderboard(),
  ]);
  return (
    <HomeView
      initialParticipants={participantsRes}
      initialLeaderboard={leaderboardRes}
    />
  );
}

export default function HomePage() {
  return (
    <Suspense fallback={<HomeView />}>
      <HomeContent />
    </Suspense>
  );
}
