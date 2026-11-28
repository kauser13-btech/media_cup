import { describe, expect, it } from "vitest";
import { isValidEmail, normalizeBdPhone } from "@/lib/phone";

describe("normalizeBdPhone", () => {
  it.each([
    ["01712345678", "+8801712345678"],
    ["+8801712345678", "+8801712345678"],
    ["8801912345678", "+8801912345678"],
    ["017-1234-5678", "+8801712345678"],
    ["008801312345678", "+8801312345678"],
  ])("normalises %s", (input, expected) => {
    expect(normalizeBdPhone(input)).toBe(expected);
  });

  it.each(["", "12345", "01212345678", "0171234567", "+447911123456"])("rejects %s", (input) => {
    expect(normalizeBdPhone(input)).toBeNull();
  });
});

describe("isValidEmail", () => {
  it("validates emails", () => {
    expect(isValidEmail("a@b.co")).toBe(true);
    expect(isValidEmail("not-an-email")).toBe(false);
    expect(isValidEmail("a@b")).toBe(false);
  });
});
