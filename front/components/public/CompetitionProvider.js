"use client";

import { createContext, useContext } from "react";
import { publicApi } from "@/lib/api";
import { COMPETITION_SLUG } from "@/lib/config";
import { useAsync, useHydrated } from "@/lib/hooks";

const CompetitionContext = createContext(null);

/** Loads the public competition (status, rules, stats) once for every public page; refreshes every 60s. */
export function CompetitionProvider({ children }) {
  const state = useAsync(() => publicApi.competition(COMPETITION_SLUG), [], { interval: 60000 });
  return <CompetitionContext.Provider value={state}>{children}</CompetitionContext.Provider>;
}

export function useCompetition() {
  const live = useContext(CompetitionContext);
  // During hydration, render what the server rendered (no data yet) to avoid mismatches.
  const ctx = useHydrated() ? live : null;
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
