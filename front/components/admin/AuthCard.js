import { Emblem } from "@/components/public/Logo";

export default function AuthCard({ title, subtitle, children }) {
  return (
    <div className="bg-navy-radial flex min-h-screen items-center justify-center px-4 py-12">
      <div className="w-full max-w-md">
        <div className="mb-8 flex flex-col items-center text-center text-white">
          <Emblem className="h-14 w-14" />
          <p className="mt-3 font-display text-2xl font-bold">ABG MEDIA CUP</p>
          <p className="text-xs font-semibold uppercase tracking-[0.3em] text-gold-300">Administration</p>
        </div>
        <div className="rounded-2xl bg-white p-6 shadow-2xl sm:p-8">
          <h1 className="font-sans text-xl font-bold text-navy-950">{title}</h1>
          {subtitle && <p className="mt-1 text-sm text-slate-500">{subtitle}</p>}
          <div className="mt-6">{children}</div>
        </div>
      </div>
    </div>
  );
}
