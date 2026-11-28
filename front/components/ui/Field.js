import { cn } from "@/lib/format";

const base =
  "block w-full rounded-lg border bg-white px-3.5 py-2.5 text-sm text-navy-950 placeholder:text-slate-400 transition focus:outline-none focus:ring-2 disabled:bg-slate-50 disabled:text-slate-500";
const ok = "border-slate-300 focus:border-navy-500 focus:ring-navy-100";
const bad = "border-red-400 focus:border-red-500 focus:ring-red-100";

export function Label({ htmlFor, children, required, className }) {
  return (
    <label htmlFor={htmlFor} className={cn("mb-1.5 block text-sm font-medium text-navy-900", className)}>
      {children}
      {required && <span className="ml-0.5 text-red-600" aria-hidden="true">*</span>}
    </label>
  );
}

export function FieldError({ id, children }) {
  if (!children) return null;
  return (
    <p id={id} className="mt-1.5 text-xs font-medium text-red-600" role="alert">
      {children}
    </p>
  );
}

export function Hint({ children }) {
  return children ? <p className="mt-1.5 text-xs text-slate-500">{children}</p> : null;
}

export function Input({ id, label, error, hint, required, className, inputClassName, ...props }) {
  return (
    <div className={className}>
      {label && <Label htmlFor={id} required={required}>{label}</Label>}
      <input
        id={id}
        className={cn(base, error ? bad : ok, inputClassName)}
        aria-invalid={error ? "true" : undefined}
        aria-describedby={error ? `${id}-error` : undefined}
        required={required}
        {...props}
      />
      <FieldError id={`${id}-error`}>{error}</FieldError>
      {!error && <Hint>{hint}</Hint>}
    </div>
  );
}

export function Textarea({ id, label, error, hint, required, className, rows = 4, ...props }) {
  return (
    <div className={className}>
      {label && <Label htmlFor={id} required={required}>{label}</Label>}
      <textarea id={id} rows={rows} className={cn(base, error ? bad : ok)} aria-invalid={error ? "true" : undefined} required={required} {...props} />
      <FieldError id={`${id}-error`}>{error}</FieldError>
      {!error && <Hint>{hint}</Hint>}
    </div>
  );
}

export function Select({ id, label, error, hint, required, className, children, ...props }) {
  return (
    <div className={className}>
      {label && <Label htmlFor={id} required={required}>{label}</Label>}
      <select id={id} className={cn(base, "pr-9", error ? bad : ok)} aria-invalid={error ? "true" : undefined} required={required} {...props}>
        {children}
      </select>
      <FieldError id={`${id}-error`}>{error}</FieldError>
      {!error && <Hint>{hint}</Hint>}
    </div>
  );
}

export function Checkbox({ id, label, error, className, ...props }) {
  return (
    <div className={className}>
      <label htmlFor={id} className="flex cursor-pointer items-start gap-3 text-sm text-slate-700">
        <input id={id} type="checkbox" className="mt-0.5 h-4 w-4 shrink-0 rounded border-slate-300 accent-navy-700" aria-invalid={error ? "true" : undefined} {...props} />
        <span>{label}</span>
      </label>
      <FieldError id={`${id}-error`}>{error}</FieldError>
    </div>
  );
}

export function Toggle({ checked, onChange, label, description, disabled, id }) {
  return (
    <div className="flex items-start justify-between gap-4">
      {(label || description) && (
        <div>
          {label && <label htmlFor={id} className="text-sm font-medium text-navy-900">{label}</label>}
          {description && <p className="mt-0.5 text-xs text-slate-500">{description}</p>}
        </div>
      )}
      <button
        id={id}
        type="button"
        role="switch"
        aria-checked={checked}
        aria-label={typeof label === "string" ? label : undefined}
        disabled={disabled}
        onClick={() => onChange(!checked)}
        className={cn(
          "relative inline-flex h-6 w-11 shrink-0 items-center rounded-full transition-colors disabled:cursor-not-allowed disabled:opacity-50",
          checked ? "bg-emerald-500" : "bg-slate-300",
        )}
      >
        <span className={cn("inline-block h-5 w-5 transform rounded-full bg-white shadow transition", checked ? "translate-x-5" : "translate-x-0.5")} />
      </button>
    </div>
  );
}
