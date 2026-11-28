"use client";

import { useCallback, useEffect, useState } from "react";
import { FieldError } from "@/components/ui/Field";
import Spinner from "@/components/ui/Spinner";
import { publicApi } from "@/lib/api";
import { cn } from "@/lib/format";

/**
 * "Type the number in the image" check. Each challenge is single-use on the server,
 * so the parent bumps `refreshKey` after every submission attempt to load a new one.
 */
export default function NumberCaptcha({ length = 4, value, onChange, onChallenge, refreshKey, error }) {
  const [challenge, setChallenge] = useState(null);
  const [loading, setLoading] = useState(true);
  const [loadError, setLoadError] = useState(null);

  // Applies a fetched challenge (or failure). Only ever called asynchronously.
  const apply = useCallback(
    (res, err) => {
      onChange("");
      if (res) {
        setChallenge(res.data);
        setLoadError(null);
        onChallenge(res.data.captcha_id);
      } else {
        setChallenge(null);
        setLoadError(err?.message || "Could not load");
        onChallenge(null);
      }
      setLoading(false);
    },
    [onChange, onChallenge],
  );

  const load = useCallback(() => {
    let active = true;
    publicApi.captcha().then((res) => active && apply(res), (err) => active && apply(null, err));
    return () => {
      active = false;
    };
  }, [apply]);

  // Load on mount and whenever the parent asks for a fresh challenge.
  useEffect(() => load(), [load, refreshKey]);

  const reload = () => {
    setLoading(true);
    load();
  };

  return (
    <div>
      <label htmlFor="captcha_answer" className="mb-1.5 block text-sm font-medium text-navy-900">
        Security check <span className="text-red-600" aria-hidden="true">*</span>
      </label>
      <div className="flex flex-col gap-3 sm:flex-row sm:items-center">
        <div className="flex items-center gap-2">
          <div className="flex h-[70px] w-[200px] items-center justify-center overflow-hidden rounded-lg border border-slate-300 bg-slate-50">
            {loading ? (
              <Spinner className="h-6 w-6 text-navy-500" />
            ) : challenge ? (
              <img src={challenge.image} alt="Security check: type the number shown" width={200} height={70} className="select-none" draggable={false} />
            ) : (
              <span className="px-2 text-center text-xs text-red-600">{loadError || "Could not load"}</span>
            )}
          </div>
          <button
            type="button"
            onClick={reload}
            disabled={loading}
            className="flex h-10 w-10 items-center justify-center rounded-lg text-navy-700 ring-1 ring-slate-300 hover:bg-navy-50 disabled:opacity-50"
            aria-label="Show a different number"
            title="Show a different number"
          >
            <svg viewBox="0 0 24 24" className="h-5 w-5" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">
              <path d="M21 12a9 9 0 1 1-3-6.7L21 8" /><path d="M21 3v5h-5" />
            </svg>
          </button>
        </div>
        <input
          id="captcha_answer"
          value={value}
          onChange={(e) => onChange(e.target.value.replace(/\D/g, "").slice(0, length))}
          inputMode="numeric"
          autoComplete="off"
          pattern="\d*"
          maxLength={length}
          placeholder={"0".repeat(length)}
          aria-invalid={error ? "true" : undefined}
          aria-describedby="captcha-error captcha-hint"
          className={cn(
            "h-12 w-full rounded-lg border text-center font-mono text-2xl tracking-[0.5em] text-navy-950 focus:outline-none focus:ring-2 sm:w-40",
            error ? "border-red-400 focus:ring-red-100" : "border-slate-300 focus:border-navy-500 focus:ring-navy-100",
          )}
        />
      </div>
      <p id="captcha-hint" className="mt-1.5 text-xs text-slate-500">Type the {length}-digit number shown in the image. Can&apos;t read it? Tap ↻ for a new one.</p>
      <FieldError id="captcha-error">{error}</FieldError>
    </div>
  );
}
