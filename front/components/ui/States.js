import { cn } from "@/lib/format";
import Button from "./Button";
import Spinner from "./Spinner";

export function LoadingState({ label = "Loading…", className }) {
  return (
    <div className={cn("flex flex-col items-center justify-center gap-3 py-16 text-slate-500", className)} role="status">
      <Spinner className="h-7 w-7 text-navy-600" />
      <p className="text-sm">{label}</p>
    </div>
  );
}

export function EmptyState({ title = "Nothing here yet", message, action, icon = "◎", className }) {
  return (
    <div className={cn("flex flex-col items-center justify-center gap-2 px-6 py-14 text-center", className)}>
      <div className="mb-1 flex h-12 w-12 items-center justify-center rounded-full bg-navy-50 text-xl text-navy-400" aria-hidden="true">{icon}</div>
      <p className="font-semibold text-navy-900">{title}</p>
      {message && <p className="max-w-sm text-sm text-slate-500">{message}</p>}
      {action && <div className="mt-3">{action}</div>}
    </div>
  );
}

export function ErrorState({ error, onRetry, title = "Something went wrong", className }) {
  return (
    <div className={cn("flex flex-col items-center justify-center gap-2 px-6 py-14 text-center", className)} role="alert">
      <div className="mb-1 flex h-12 w-12 items-center justify-center rounded-full bg-red-50 text-xl text-red-500" aria-hidden="true">!</div>
      <p className="font-semibold text-navy-900">{title}</p>
      <p className="max-w-md text-sm text-slate-500">{error?.message || "Please try again."}</p>
      {onRetry && <Button variant="outline" size="sm" className="mt-3" onClick={onRetry}>Try again</Button>}
    </div>
  );
}

export function Skeleton({ className }) {
  return <div className={cn("skeleton", className)} aria-hidden="true" />;
}
