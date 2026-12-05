"use client";

import { useState } from "react";
import Image from "next/image";
import Link from "next/link";
import heroLogo from "@/public/images/hero-logo.webp";
import Button from "@/components/ui/Button";
import { EmptyState, ErrorState } from "@/components/ui/States";
import { publicApi } from "@/lib/api";
import { COMPETITION_SLUG } from "@/lib/config";
import { compactNumber, formatNumber } from "@/lib/format";
import { useAsync } from "@/lib/hooks";
import { useCompetition } from "./CompetitionProvider";
import ParticipantCard, { ParticipantCardSkeleton } from "./ParticipantCard";
import Podium from "./Podium";
import { votingLabel } from "./VotingStatus";

function Hero() {
  const { competition, loading } = useCompetition();
  const state = competition?.voting?.state;

  return (
    // Background image, position and overlay are set in app/globals.css (--hero-* variables).
    <section className="hero-bg relative flex items-center overflow-hidden text-white" aria-labelledby="hero-title">
      <div className="container-page relative flex w-full flex-col items-center pb-24 pt-24 text-center sm:pt-28 lg:pb-20 lg:pt-24">
        {/* Size: --hero-logo-width in app/globals.css */}
        <Image
          src={heroLogo}
          alt="ABG Media Cup — Anvir Bashundhara Group, powered by Bashundhara City 2"
          priority
          sizes="(max-width: 640px) 72vw, 420px"
          className="hero-logo animate-fade-up"
          style={{ width: "min(var(--hero-logo-width, 420px), var(--hero-logo-width-mobile, 72vw))", height: "auto" }}
        />

        {/* Visually hidden: keeps a page heading for screen readers and search engines. */}
        <h1 id="hero-title" className="sr-only">ABG MEDIA CUP — {competition?.tagline || "One Vote. One Voice. One Champion."}</h1>

        {competition?.voting?.message && (
          <p className="mt-6 max-w-xl rounded-xl border border-amber-300/30 bg-amber-300/15 px-4 py-3 text-sm text-amber-100 backdrop-blur" role="status">
            {competition.voting.message}
          </p>
        )}

        <div className="mt-8 flex w-full flex-col justify-center gap-3 sm:w-auto sm:flex-row lg:mt-6">
          <Button href="#participants" variant="gold" size="lg" disabled={!loading && state !== "open"}>
            {state === "open" || loading ? "Vote Now" : votingLabel(state)}
          </Button>
          <Button href="/leaderboard" variant="ghostLight" size="lg">View Leaderboard</Button>
        </div>

      </div>
      <div className="gold-rule absolute inset-x-0 bottom-0" />
    </section>
  );
}

function Stats() {
  const { stats, competition } = useCompetition();
  const items = [
    { label: "Participants", value: stats?.total_participants },
    { label: "Total votes", value: stats?.total_votes },
    { label: "Competition status", text: competition ? votingLabel(competition.voting.state).replace("Voting ", "") : null },
  ];
  return (
    <section className="relative z-10 -mt-10">
      <div className="container-page">
        <div className="grid grid-cols-1 gap-px overflow-hidden rounded-2xl bg-slate-200 shadow-xl sm:grid-cols-3">
          {items.map((it) => (
            <div key={it.label} className="bg-white px-5 py-6 text-center sm:py-8">
              <p className="font-display text-3xl font-bold capitalize text-navy-900 sm:text-4xl">
                {it.text !== undefined ? (it.text ?? "—") : it.value === null && stats ? "Hidden" : it.value === undefined ? <span className="skeleton mx-auto block h-9 w-20" /> : compactNumber(it.value)}
              </p>
              <p className="mt-1 text-xs font-semibold uppercase tracking-widest text-gold-700">{it.label}</p>
            </div>
          ))}
        </div>
      </div>
    </section>
  );
}

/** Case-, space- and punctuation-insensitive: "jago news" matches "JAGONEWS24.COM". */
const normalizeSearch = (v) => v.toLowerCase().replace(/[^\p{L}\p{N}]+/gu, "");

function AllParticipants({ initialResponse = null }) {
  const { competition, categories } = useCompetition();
  const { data, meta, loading, error, reload } = useAsync(
    () => publicApi.participants(COMPETITION_SLUG),
    [],
    {
      interval: 30000,
      initialData: initialResponse?.data ?? null,
      initialMeta: initialResponse?.meta ?? null,
    },
  );
  const [query, setQuery] = useState("");
  const [category, setCategory] = useState("");
  const open = competition?.voting?.is_open;
  const showCounts = competition?.leaderboard?.show_vote_counts ?? true;

  const needle = normalizeSearch(query);
  const visible = (data ?? []).filter(
    (p) => (!category || p.category.slug === category) && (!needle || normalizeSearch(p.name).includes(needle)),
  );
  const filtering = Boolean(needle || category);
  const clear = () => {
    setQuery("");
    setCategory("");
  };

  return (
    <section className="py-20" id="participants">
      <div className="container-page">
        <div className="flex flex-col items-start justify-between gap-4 sm:flex-row sm:items-end">
          <div>
            <h2 className="font-display text-3xl font-bold text-navy-950 sm:text-4xl">All participants</h2>
            <p className="mt-2 max-w-xl text-slate-600">Support your favourite media organisation — every vote counts.</p>
          </div>
        </div>

        <div className="mt-8 flex flex-col gap-3 rounded-2xl border border-slate-200 bg-white p-3 shadow-card lg:flex-row lg:items-center">
          <div className="relative flex-1">
            <label htmlFor="home-participant-search" className="sr-only">Search participants</label>
            <svg className="pointer-events-none absolute left-3.5 top-1/2 h-5 w-5 -translate-y-1/2 text-slate-400" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" aria-hidden="true">
              <circle cx="11" cy="11" r="7" /><path d="m20 20-3.5-3.5" />
            </svg>
            <input
              id="home-participant-search"
              type="search"
              value={query}
              onChange={(e) => setQuery(e.target.value)}
              onKeyDown={(e) => e.key === "Escape" && setQuery("")}
              placeholder="Search a TV channel, newspaper, portal or radio…"
              autoComplete="off"
              className="h-12 w-full rounded-xl border border-slate-300 bg-white pl-11 pr-10 text-base text-navy-950 placeholder:text-slate-400 focus:border-navy-500 focus:outline-none focus:ring-2 focus:ring-navy-100 [&::-webkit-search-cancel-button]:hidden"
            />
            {query && (
              <button type="button" onClick={() => setQuery("")} className="absolute right-2 top-1/2 flex h-8 w-8 -translate-y-1/2 items-center justify-center rounded-lg text-slate-400 hover:bg-slate-100 hover:text-slate-600" aria-label="Clear search">
                ✕
              </button>
            )}
          </div>
          <div className="-mx-1 flex gap-2 overflow-x-auto px-1 pb-1 lg:pb-0" role="group" aria-label="Filter by category">
            {[{ slug: "", name: "All" }, ...categories].map((c) => (
              <button
                key={c.slug || "all"}
                type="button"
                aria-pressed={category === c.slug}
                onClick={() => setCategory(c.slug)}
                className={`h-10 whitespace-nowrap rounded-full px-4 text-sm font-medium transition ${category === c.slug ? "bg-navy-800 text-white shadow" : "bg-slate-100 text-slate-700 hover:bg-slate-200"}`}
              >
                {c.name}
              </button>
            ))}
          </div>
        </div>

        {data && (
          <p className="mt-4 text-sm text-slate-500" aria-live="polite">
            {filtering ? (
              <>Showing <strong className="text-navy-900">{visible.length}</strong> of {data.length} participants</>
            ) : (
              <><strong className="text-navy-900">{data.length}</strong> participants</>
            )}
          </p>
        )}

        {error ? (
          <ErrorState error={error} onRetry={reload} />
        ) : loading && !data ? (
          <div className="mt-6 grid gap-5 sm:grid-cols-2 lg:grid-cols-4">
            {Array.from({ length: 8 }).map((_, i) => <ParticipantCardSkeleton key={i} />)}
          </div>
        ) : visible.length === 0 ? (
          <EmptyState
            title="No participants found"
            message={query ? `Nothing matches “${query}”. Check the spelling or try another category.` : "No participants in this category."}
            icon="⌕"
            action={<Button variant="outline" size="sm" onClick={clear}>Clear search</Button>}
          />
        ) : (
          <div className="mt-6 grid gap-5 sm:grid-cols-2 lg:grid-cols-4">
            {visible.map((p) => (
              <ParticipantCard key={p.id} participant={p} votingOpen={open} showCounts={showCounts} leaderVotes={meta?.leader_votes} />
            ))}
          </div>
        )}
      </div>
    </section>
  );
}

function LeaderboardPreview({ initialResponse = null }) {
  const { competition } = useCompetition();
  const isPublic = competition?.leaderboard?.public ?? true;
  const { data } = useAsync(
    () => (isPublic ? publicApi.leaderboard(COMPETITION_SLUG) : Promise.resolve({ data: null })),
    [isPublic],
    {
      interval: (competition?.leaderboard?.refresh_seconds ?? 15) * 1000,
      initialData: isPublic ? (initialResponse?.data ?? null) : null,
    },
  );
  if (!isPublic) return null;
  const showCounts = competition?.leaderboard?.show_vote_counts ?? true;

  return (
    <section className="bg-navy-radial py-20 text-white">
      <div className="container-page">
        <div className="text-center">
          <p className="text-xs font-semibold uppercase tracking-[0.3em] text-gold-300">Live standings</p>
          <h2 className="mt-2 font-display text-3xl font-bold sm:text-4xl">The race for the Cup</h2>
          <p className="mx-auto mt-2 max-w-xl text-white/70">Rankings update automatically as verified votes are counted.</p>
        </div>
        <div className="mx-auto mt-14 max-w-3xl">
          {data ? <Podium entries={data.podium} showCounts={showCounts} /> : <div className="skeleton mx-auto h-64 max-w-3xl opacity-10" />}
        </div>
        {data && data.entries.length > 3 && (
          <ol className="mx-auto mt-10 grid max-w-3xl gap-2 sm:grid-cols-2">
            {data.entries.slice(3).map((e) => (
              <li key={e.participant.id}>
                <Link href={`/participants/${e.participant.slug}`} className="flex items-center justify-between rounded-xl bg-white/5 px-4 py-3 ring-1 ring-white/10 transition hover:bg-white/10">
                  <span className="flex items-center gap-3 truncate">
                    <span className="w-7 text-sm font-bold text-gold-300">{e.votes ? e.rank : "–"}</span>
                    <span className="truncate text-sm font-medium">{e.participant.name}</span>
                  </span>
                  {showCounts && <span className="text-sm text-white/70">{formatNumber(e.votes)}</span>}
                </Link>
              </li>
            ))}
          </ol>
        )}
        <div className="mt-10 text-center">
          <Button href="/leaderboard" variant="gold">Full leaderboard</Button>
        </div>
      </div>
    </section>
  );
}

function Categories() {
  const { categories } = useCompetition();
  const icons = { television: "📺", newspaper: "📰", "online-media": "🌐", radio: "📻" };
  if (!categories.length) return null;
  return (
    <section className="bg-slate-50 py-20">
      <div className="container-page">
        <h2 className="text-center font-display text-3xl font-bold text-navy-950 sm:text-4xl">Four categories. One champion.</h2>
        <div className="mt-10 grid grid-cols-2 gap-4 lg:grid-cols-4">
          {categories.map((c) => (
            <Link key={c.id} href={`/participants?category=${c.slug}`} className="group rounded-2xl border border-slate-200 bg-white p-6 text-center shadow-card transition hover:-translate-y-1 hover:border-gold-300">
              <span className="text-4xl" aria-hidden="true">{icons[c.slug] ?? "🏆"}</span>
              <p className="mt-3 font-semibold text-navy-900 group-hover:text-gold-700">{c.name}</p>
              <p className="mt-1 text-xs text-slate-500">{c.description}</p>
            </Link>
          ))}
        </div>
      </div>
    </section>
  );
}

function HowItWorks() {
  const { competition } = useCompetition();
  const otp = competition?.rules?.otp_required ?? false;
  const steps = [
    ["Choose", "Pick your favourite TV channel, newspaper, online portal or radio station."],
    ["Fill in", "Enter your full name, mobile number and email address."],
    otp ? ["Verify", "Confirm your mobile number with the one-time code sent by SMS."] : ["Confirm", "Type the 4-digit number shown in the security check to prove you are human."],
    ["Vote", "Submit your vote and receive a confirmation receipt."],
  ];
  return (
    <section className="py-20">
      <div className="container-page">
        <div className="text-center">
          <p className="text-xs font-semibold uppercase tracking-[0.3em] text-gold-700">How it works</p>
          <h2 className="mt-2 font-display text-3xl font-bold text-navy-950 sm:text-4xl">Your vote in four simple steps</h2>
        </div>
        <ol className="mt-12 grid gap-6 sm:grid-cols-2 lg:grid-cols-4">
          {steps.map(([t, d], i) => (
            <li key={t} className="relative rounded-2xl border border-slate-200 bg-white p-6 shadow-card">
              <span className="flex h-10 w-10 items-center justify-center rounded-full bg-gradient-to-b from-gold-300 to-gold-500 font-display text-lg font-bold text-navy-950">{i + 1}</span>
              <h3 className="mt-4 font-sans text-lg font-bold text-navy-900">{t}</h3>
              <p className="mt-1 text-sm text-slate-600">{d}</p>
            </li>
          ))}
        </ol>
        <div className="mt-10 text-center">
          <Link href="/voting-rules" className="text-sm font-semibold text-navy-700 underline decoration-gold-400 underline-offset-4 hover:text-navy-900">Read the full voting rules</Link>
        </div>
      </div>
    </section>
  );
}

export default function HomeView({ initialParticipants = null, initialLeaderboard = null }) {
  return (
    <>
      <Hero />
      <Stats />
      <AllParticipants initialResponse={initialParticipants} />
      <LeaderboardPreview initialResponse={initialLeaderboard} />
      {/* <Categories /> */}
      {/* <HowItWorks /> */}
    </>
  );
}
