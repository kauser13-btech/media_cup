import { afterEach, describe, expect, it, vi } from "vitest";
import { ApiError, apiFetch, clearApiCache, publicApi } from "@/lib/api";

afterEach(() => {
  clearApiCache();
  vi.restoreAllMocks();
});

function mockFetch(status, body) {
  return vi.spyOn(globalThis, "fetch").mockResolvedValue({ ok: status < 400, status, json: async () => body });
}

describe("apiFetch", () => {
  it("returns the JSON envelope on success", async () => {
    mockFetch(200, { success: true, data: { a: 1 } });
    await expect(apiFetch("/x")).resolves.toEqual({ success: true, data: { a: 1 } });
  });

  it("maps backend errors to ApiError with code, meta and field errors", async () => {
    mockFetch(422, { success: false, message: "Bad", code: "validation_failed", errors: { phone: ["Invalid phone"] } });
    const err = await apiFetch("/x").catch((e) => e);
    expect(err).toBeInstanceOf(ApiError);
    expect(err.status).toBe(422);
    expect(err.code).toBe("validation_failed");
    expect(err.field("phone")).toBe("Invalid phone");
  });

  it("reports network failures", async () => {
    vi.spyOn(globalThis, "fetch").mockRejectedValue(new TypeError("Failed to fetch"));
    const err = await apiFetch("/x").catch((e) => e);
    expect(err.code).toBe("network_error");
  });

  it("sends the Idempotency-Key header when submitting a vote", async () => {
    const spy = mockFetch(201, { success: true, data: {} });
    await publicApi.submitVote("t".repeat(64), "key-123");
    const [, init] = spy.mock.calls[0];
    expect(init.method).toBe("POST");
    expect(init.headers["Idempotency-Key"]).toBe("key-123");
    expect(JSON.parse(init.body)).toEqual({ vote_token: "t".repeat(64) });
  });

  it("caches public GET responses for the configured TTL and clears cache on submitVote", async () => {
    const spy = mockFetch(200, { success: true, data: { cached: true } });
    await apiFetch("/cached", { cacheSeconds: 30 });
    await apiFetch("/cached", { cacheSeconds: 30 });
    expect(spy).toHaveBeenCalledTimes(1);

    await publicApi.submitVote("t".repeat(64), "key-456");
    await apiFetch("/cached", { cacheSeconds: 30 });
    expect(spy).toHaveBeenCalledTimes(3);
  });
});
