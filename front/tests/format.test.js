import { describe, expect, it } from "vitest";
import { formatNumber, formatPercent, fromLocalInput, initials, shortDate, toLocalInput } from "@/lib/format";

describe("format helpers", () => {
  it("formats numbers and percentages", () => {
    expect(formatNumber(1234567)).toBe("1,234,567");
    expect(formatNumber(null)).toBe("—");
    expect(formatPercent(12.345)).toBe("12.3%");
  });

  it("builds monograms", () => {
    expect(initials("NTV")).toBe("NT");
    expect(initials("THE DAILY ITTEFAQ")).toBe("TI");
    expect(initials("CRICFRENZY.COM")).toBe("CC");
  });

  it("round-trips Dhaka datetime-local values", () => {
    // 2026-12-01 18:00 UTC == 2026-12-02 00:00 Dhaka (UTC+6)
    expect(toLocalInput("2026-12-01T18:00:00Z")).toBe("2026-12-02T00:00");
    expect(new Date(fromLocalInput("2026-12-02T00:00")).toISOString()).toBe("2026-12-01T18:00:00.000Z");
  });

  it("short dates", () => {
    expect(shortDate("2026-11-28")).toBe("28 Nov");
  });
});
