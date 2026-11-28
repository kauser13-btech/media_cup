import { fireEvent, render, screen, waitFor } from "@testing-library/react";
import { useState } from "react";
import { describe, expect, it, vi } from "vitest";
import NumberCaptcha from "@/components/public/NumberCaptcha";
import { publicApi } from "@/lib/api";

function Harness({ onChallenge }) {
  const [value, setValue] = useState("");
  return <NumberCaptcha length={4} value={value} onChange={setValue} onChallenge={onChallenge} refreshKey={0} />;
}

describe("NumberCaptcha", () => {
  it("loads a challenge image, reports its id and accepts only 4 digits", async () => {
    const spy = vi.spyOn(publicApi, "captcha").mockResolvedValue({ data: { captcha_id: "id-1", image: "data:image/png;base64,AAA" } });
    const onChallenge = vi.fn();
    render(<Harness onChallenge={onChallenge} />);

    const img = await screen.findByAltText(/type the number shown/i);
    expect(img).toHaveAttribute("src", "data:image/png;base64,AAA");
    expect(onChallenge).toHaveBeenCalledWith("id-1");

    const input = screen.getByLabelText(/security check/i);
    fireEvent.change(input, { target: { value: "12ab345" } });
    expect(input).toHaveValue("1234");

    spy.mockResolvedValue({ data: { captcha_id: "id-2", image: "data:image/png;base64,BBB" } });
    fireEvent.click(screen.getByLabelText(/different number/i));
    await waitFor(() => expect(onChallenge).toHaveBeenLastCalledWith("id-2"));
    expect(input).toHaveValue("");
  });
});
