"use client";

import { useState } from "react";
import Button from "@/components/ui/Button";
import { useToast } from "@/components/ui/Toast";
import { useAdminApi } from "@/lib/adminAuth";

/** CSV / Excel export buttons for a protected export endpoint. */
export default function ExportMenu({ path = "/reports/export", query = {}, label = "Export" }) {
  const api = useAdminApi();
  const toast = useToast();
  const [busy, setBusy] = useState(null);
  const run = async (format) => {
    setBusy(format);
    try {
      await api.download(path, { ...query, format });
      toast.success("Export downloaded.");
    } catch (e) {
      toast.error(e.message);
    } finally {
      setBusy(null);
    }
  };
  return (
    <div className="flex gap-1" role="group" aria-label={label}>
      <Button size="sm" variant="outline" loading={busy === "csv"} onClick={() => run("csv")}>{label} CSV</Button>
      <Button size="sm" variant="outline" loading={busy === "xlsx"} onClick={() => run("xlsx")}>Excel</Button>
    </div>
  );
}
