"use client";

import { usePathname, useRouter, useSearchParams } from "next/navigation";
import { useEffect, useState } from "react";
import { EmptyState, ErrorState } from "@/components/ui/States";
import { publicApi } from "@/lib/api";
import { COMPETITION_SLUG } from "@/lib/config";
import { cn } from "@/lib/format";
import { useAsync, useDebounced } from "@/lib/hooks";
import { useCompetition } from "./CompetitionProvider";
import PageHero from "./PageHero";
import ParticipantCard, { ParticipantCardSkeleton } from "./ParticipantCard";

export default function ParticipantsView({ initialResponse = null }) {
  const router = useRouter();
  const pathname = usePathname();
  const params = useSearchParams();
  const { competition, categories } = useCompetition();

  const [search, setSearch] = useState(params.get("search") ?? "");
  const category = params.get("category") ?? "";
  const sort = params.get("sort") ?? "order";
  const debounced = useDebounced(search);
  const showCounts = competition?.leaderboard?.show_vote_counts ?? true;

  const setQuery = (patch) => {
    const next = new URLSearchParams(params.toString());
    Object.entries(patch).forEach(([k, v]) => (v ? next.set(k, String(v)) : next.delete(k)));
    router.replace(`${pathname}${next.toString() ? `?${next}` : ""}`, { scroll: false });
  };

  useEffect(() => {
    if ((params.get("search") ?? "") !== debounced) setQuery({ search: debounced });
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [debounced]);

  const { data, meta, loading, error, reload } = useAsync(
    () => publicApi.participants(COMPETITION_SLUG, { search: params.get("search"), category, sort }),
    [params.toString()],
    {
      interval: 30000,
      initialData: initialResponse?.data ?? null,
      initialMeta: initialResponse?.meta ?? null,
    },
  );

  return (
    <>
      <PageHero eyebrow="ABG MEDIA CUP" title="Participants" subtitle="Browse every participating television channel, newspaper, online news portal and radio station — then cast your vote." />
      <section className="container-page py-10">
        <div className="flex flex-col gap-4 rounded-2xl border border-slate-200 bg-white p-4 shadow-card lg:flex-row lg:items-center">
          <div className="relative flex-1">
            <label htmlFor="participant-search" className="sr-only">Search participants</label>
            <input
              id="participant-search"
              type="search"
              value={search}
              onChange={(e) => setSearch(e.target.value)}
              placeholder="Search by name…"
              className="h-11 w-full rounded-lg border border-slate-300 pl-10 pr-3 text-sm focus:border-navy-500 focus:outline-none focus:ring-2 focus:ring-navy-100"
            />
            <svg className="absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" aria-hidden="true"><circle cx="11" cy="11" r="7" /><path d="m20 20-3.5-3.5" /></svg>
          </div>
          <div className="-mx-1 flex gap-2 overflow-x-auto px-1 pb-1 lg:pb-0" role="tablist" aria-label="Filter by category">
            {[{ slug: "", name: "All" }, ...categories].map((c) => (
              <button
                key={c.slug || "all"}
                role="tab"
                aria-selected={category === c.slug}
                onClick={() => setQuery({ category: c.slug })}
                className={cn(
                  "h-10 whitespace-nowrap rounded-full px-4 text-sm font-medium transition",
                  category === c.slug ? "bg-navy-800 text-white shadow" : "bg-slate-100 text-slate-700 hover:bg-slate-200",
                )}
              >
                {c.name}
              </button>
            ))}
          </div>
          <div>
            <label htmlFor="participant-sort" className="sr-only">Sort participants</label>
            <select
              id="participant-sort"
              value={sort}
              onChange={(e) => setQuery({ sort: e.target.value === "order" ? "" : e.target.value })}
              className="h-11 w-full rounded-lg border border-slate-300 px-3 text-sm focus:border-navy-500 focus:outline-none lg:w-48"
            >
              <option value="order">Default order</option>
              <option value="name">Name (A–Z)</option>
              <option value="-name">Name (Z–A)</option>
              {showCounts && <option value="votes">Most votes</option>}
            </select>
          </div>
        </div>

        {error ? (
          <ErrorState error={error} onRetry={reload} />
        ) : (
          <>
            {meta?.total > 0 && (
              <p className="mt-6 text-sm text-slate-500" aria-live="polite">
                Showing all <strong className="text-navy-900">{meta.total}</strong> {meta.total === 1 ? "participant" : "participants"}
              </p>
            )}
            <div className="mt-4 grid gap-5 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4">
              {loading && !data
                ? Array.from({ length: 8 }).map((_, i) => <ParticipantCardSkeleton key={i} />)
                : data?.map((p) => <ParticipantCard key={p.id} participant={p} votingOpen={competition?.voting?.is_open} showCounts={showCounts} leaderVotes={meta?.leader_votes} className="animate-fade-up" />)}
            </div>
            {!loading && data?.length === 0 && (
              <EmptyState title="No participants found" message="Try a different name or category." icon="⌕" />
            )}
          </>
        )}
      </section>
    </>
  );
}
