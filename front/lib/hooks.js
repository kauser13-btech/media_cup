"use client";

import { startTransition, useCallback, useEffect, useRef, useState, useSyncExternalStore } from "react";

const noopSubscribe = () => () => {};

/**
 * false while React is hydrating server HTML (and on the server), true afterwards.
 * Lets components render exactly the server markup during hydration, even when
 * client data has already arrived — e.g. inside lazily hydrated Suspense boundaries.
 */
export function useHydrated() {
  return useSyncExternalStore(noopSubscribe, () => true, () => false);
}

/**
 * Runs an async loader and tracks loading / error / data. Re-runs when deps change.
 * Optional `interval` (ms) enables polling while the tab is visible.
 * Optional `initialData` / `initialMeta` hydrate directly from SSR without a redundant mount fetch.
 */
export function useAsync(loader, deps = [], { interval = 0, keepPrevious = true, initialData = null, initialMeta = null } = {}) {
  const hasInitial = initialData !== null && initialData !== undefined;
  const [state, setState] = useState({
    data: hasInitial ? initialData : null,
    meta: initialMeta ?? null,
    error: null,
    loading: !hasInitial,
  });
  const loaderRef = useRef(loader);
  loaderRef.current = loader;
  const skipFirstRun = useRef(hasInitial);

  const run = useCallback(async (silent = false) => {
    if (!silent) setState((s) => ({ ...s, loading: true, error: null, data: keepPrevious ? s.data : null }));
    try {
      const res = await loaderRef.current();
      // Transition priority lets React finish hydrating Suspense boundaries before
      // applying data that arrived very quickly (avoids hydration mismatches).
      startTransition(() => setState({ data: res?.data ?? null, meta: res?.meta ?? null, error: null, loading: false }));
    } catch (error) {
      if (error?.name === "AbortError") return;
      startTransition(() => setState((s) => ({ ...s, error, loading: false })));
    }
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, deps);

  useEffect(() => {
    if (skipFirstRun.current) {
      skipFirstRun.current = false;
      return;
    }
    run(false);
  }, [run]);

  useEffect(() => {
    if (!interval) return undefined;
    const id = setInterval(() => {
      if (typeof document === "undefined" || document.visibilityState === "visible") run(true);
    }, interval);
    return () => clearInterval(id);
  }, [run, interval]);

  return { ...state, reload: () => run(false), refresh: () => run(true), setData: (data) => setState((s) => ({ ...s, data })) };
}

/** Debounced value for search inputs. */
export function useDebounced(value, delay = 350) {
  const [v, setV] = useState(value);
  useEffect(() => {
    const id = setTimeout(() => setV(value), delay);
    return () => clearTimeout(id);
  }, [value, delay]);
  return v;
}
