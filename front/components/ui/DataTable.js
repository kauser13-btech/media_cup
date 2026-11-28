import { cn } from "@/lib/format";
import { EmptyState, ErrorState, Skeleton } from "./States";

/**
 * columns: [{ key, header, render?(row), className?, headerClassName? }]
 */
export default function DataTable({ columns, rows, loading, error, onRetry, empty, rowKey = "id", onRowClick }) {
  if (error) return <ErrorState error={error} onRetry={onRetry} />;
  return (
    <div className="overflow-x-auto">
      <table className="min-w-full divide-y divide-slate-100 text-sm">
        <thead className="bg-slate-50/80">
          <tr>
            {columns.map((c) => (
              <th key={c.key} scope="col" className={cn("whitespace-nowrap px-4 py-3 text-left text-xs font-semibold uppercase tracking-wide text-slate-500", c.headerClassName)}>
                {c.header}
              </th>
            ))}
          </tr>
        </thead>
        <tbody className="divide-y divide-slate-100 bg-white">
          {loading && !rows?.length
            ? Array.from({ length: 6 }).map((_, i) => (
                <tr key={i}>
                  {columns.map((c) => (
                    <td key={c.key} className="px-4 py-3.5"><Skeleton className="h-4 w-full max-w-[160px]" /></td>
                  ))}
                </tr>
              ))
            : rows?.map((row) => (
                <tr
                  key={row[rowKey]}
                  className={cn("transition-colors", onRowClick && "cursor-pointer hover:bg-navy-50/50", loading && "opacity-60")}
                  onClick={onRowClick ? () => onRowClick(row) : undefined}
                >
                  {columns.map((c) => (
                    <td key={c.key} className={cn("whitespace-nowrap px-4 py-3 text-slate-700", c.className)}>
                      {c.render ? c.render(row) : row[c.key]}
                    </td>
                  ))}
                </tr>
              ))}
        </tbody>
      </table>
      {!loading && rows?.length === 0 && (empty || <EmptyState title="No records found" message="Try adjusting your search or filters." />)}
    </div>
  );
}
