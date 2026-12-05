import { Suspense } from "react";
import Header from "@/components/public/Header";
import { CompetitionProvider } from "@/components/public/CompetitionProvider";
import { CACHE_SECONDS } from "@/lib/config";
import { serverPublicApi } from "@/lib/serverApi";

function HeaderFallback() {
  return (
    <header className="fixed inset-x-0 top-0 z-50 bg-navy-950/95">
      <div className="container-page h-16 sm:h-20" />
    </header>
  );
}

export default async function PublicLayout({ children }) {
  const competitionRes = CACHE_SECONDS > 0 ? await serverPublicApi.competition() : null;
  return (
    <CompetitionProvider initialData={competitionRes?.data ?? null}>
      <a href="#main" className="sr-only focus:not-sr-only focus:fixed focus:left-4 focus:top-4 focus:z-[60] focus:rounded-lg focus:bg-gold-400 focus:px-4 focus:py-2 focus:text-navy-950">
        Skip to content
      </a>
      <Suspense fallback={<HeaderFallback />}>
        <Header />
      </Suspense>
      <main id="main" className="flex-1">{children}</main>
    </CompetitionProvider>
  );
}
