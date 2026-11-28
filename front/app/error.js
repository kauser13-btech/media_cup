"use client";

export default function Error({ error, reset }) {
  return (
    <div className="flex min-h-[60vh] flex-col items-center justify-center px-6 pt-24 text-center">
      <p className="font-display text-3xl font-bold text-navy-900">Something went wrong</p>
      <p className="mt-2 max-w-md text-slate-600">{error?.message || "An unexpected error occurred."}</p>
      <button onClick={reset} className="mt-6 rounded-lg bg-navy-800 px-5 py-2.5 font-semibold text-white hover:bg-navy-700">Try again</button>
    </div>
  );
}
