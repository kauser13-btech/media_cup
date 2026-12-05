"use client";

import { createContext, useContext } from "react";
import { publicApi } from "@/lib/api";
import { CACHE_SECONDS, COMPETITION_SLUG } from "@/lib/config";
import { useAsync, useHydrated } from "@/lib/hooks";

const CompetitionContext = createContext(null);

/** Loads the public competition (status, rules, stats) once for every public page; refreshes periodically. */
export function CompetitionProvider({ children, initialData = null }) {
  const refreshMs = Math.max(CACHE_SECONDS * 1000, 60000);
  const state = useAsync(() => publicApi.competition(COMPETITION_SLUG), [], {
    initialData,
    interval: refreshMs,
  });
  const value = { ...state, hasInitialData: initialData !== null && initialData !== undefined };
  return <CompetitionContext.Provider value={value}>{children}</CompetitionContext.Provider>;
}

export function useCompetition() {
  const live = useContext(CompetitionContext);
  const hydrated = useHydrated();
  // When SSR provided initialData, server and client match on first render;
  // otherwise wait until hydrated to avoid mismatches with server HTML.
  const ctx = live?.hasInitialData || hydrated ? live : null;
  return {
    loading: ctx?.loading ?? true,
    error: ctx?.error ?? null,
    competition: ctx?.data?.competition ?? null,
    stats: ctx?.data?.stats ?? null,
    categories: ctx?.data?.categories ?? [],
    reload: ctx?.reload ?? (() => {}),
    refresh: ctx?.refresh ?? (() => {}),
  };
}
