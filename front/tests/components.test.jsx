import { fireEvent, render, screen } from "@testing-library/react";
import { describe, expect, it, vi } from "vitest";
import ParticipantCard from "@/components/public/ParticipantCard";
import Podium from "@/components/public/Podium";
import VotingStatus from "@/components/public/VotingStatus";
import Pagination from "@/components/ui/Pagination";

const participant = (over = {}) => ({
  id: 1, name: "NTV", slug: "ntv", logo_url: null, category: { name: "Television", slug: "television" },
  voting_enabled: true, can_vote: true, rank: 1, rank_change: 2, votes: 120, percentage: 12.5, ...over,
});

describe("ParticipantCard", () => {
  it("links to the vote page when voting is open", () => {
    render(<ParticipantCard participant={participant()} votingOpen />);
    expect(screen.getByRole("link", { name: "Vote" })).toHaveAttribute("href", "/vote/ntv");
    expect(screen.getByText("120")).toBeInTheDocument();
    expect(screen.getByLabelText("Up 2 places")).toBeInTheDocument();
  });

  it("disables voting for a participant with voting switched off", () => {
    render(<ParticipantCard participant={participant({ voting_enabled: false, can_vote: false })} votingOpen />);
    expect(screen.getByRole("button", { name: "Voting unavailable" })).toBeDisabled();
    expect(screen.getByText(/Voting disabled for this participant/)).toBeInTheDocument();
  });

  it("disables voting when the competition is closed", () => {
    render(<ParticipantCard participant={participant()} votingOpen={false} />);
    expect(screen.getByRole("button", { name: "Voting closed" })).toBeDisabled();
  });

  it("hides counts when the organisers hide them", () => {
    render(<ParticipantCard participant={participant({ votes: null, percentage: null })} votingOpen showCounts={false} />);
    expect(screen.queryByText(/votes$/)).not.toBeInTheDocument();
  });
});

describe("Podium", () => {
  it("shows an empty state before any votes", () => {
    render(<Podium entries={[{ rank: 1, votes: 0, percentage: 0, participant: participant() }]} />);
    expect(screen.getByText(/podium awaits/i)).toBeInTheDocument();
  });

  it("renders the top three", () => {
    const entries = ["A", "B", "C"].map((n, i) => ({ rank: i + 1, votes: 10 - i, percentage: 30, participant: participant({ id: i, name: `Org ${n}`, slug: n }) }));
    render(<Podium entries={entries} />);
    expect(screen.getByText("Org A")).toBeInTheDocument();
    expect(screen.getByText("Org C")).toBeInTheDocument();
  });
});

describe("VotingStatus", () => {
  it.each([["open", "Voting open"], ["paused", "Voting paused"], ["not_started", "Opening soon"], ["ended", "Voting ended"]])("%s", (state, label) => {
    render(<VotingStatus state={state} />);
    expect(screen.getByText(label)).toBeInTheDocument();
  });
});

describe("Pagination", () => {
  it("navigates between pages", () => {
    const onPage = vi.fn();
    render(<Pagination meta={{ current_page: 2, last_page: 5, total: 50, per_page: 10 }} onPage={onPage} />);
    fireEvent.click(screen.getByLabelText("Next page"));
    expect(onPage).toHaveBeenCalledWith(3);
    expect(screen.getByText("11")).toBeInTheDocument();
  });

  it("is hidden for a single page", () => {
    const { container } = render(<Pagination meta={{ current_page: 1, last_page: 1, total: 3, per_page: 10 }} onPage={() => {}} />);
    expect(container).toBeEmptyDOMElement();
  });
});
