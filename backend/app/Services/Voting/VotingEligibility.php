<?php

namespace App\Services\Voting;

use App\Enums\CompetitionStatus;
use App\Exceptions\VotingException;
use App\Models\Competition;
use App\Models\CompetitionParticipant;
use App\Services\Settings\CompetitionSettings;

/**
 * Single source of truth for "can anyone vote right now?" — evaluated on the
 * server for every OTP request and every vote submission.
 */
class VotingEligibility
{
    public const OPEN = 'open';

    public const CLOSED = 'closed';

    public const PAUSED = 'paused';

    public const NOT_STARTED = 'not_started';

    public const ENDED = 'ended';

    public function __construct(private readonly CompetitionSettings $settings) {}

    /** @return array{state: string, is_open: bool, message: ?string} */
    public function competitionState(Competition $competition): array
    {
        $now = now();
        $state = match (true) {
            $competition->status === CompetitionStatus::Paused => self::PAUSED,
            $competition->status === CompetitionStatus::Ended => self::ENDED,
            in_array($competition->status, [CompetitionStatus::Draft, CompetitionStatus::Archived], true) => self::CLOSED,
            ! $competition->voting_enabled => self::CLOSED,
            $competition->starts_at !== null && $competition->starts_at->isAfter($now) => self::NOT_STARTED,
            $competition->ends_at !== null && $competition->ends_at->lte($now) => self::ENDED,
            default => self::OPEN,
        };

        $message = match ($state) {
            self::OPEN => null,
            self::PAUSED => $this->settings->get($competition, 'paused_message'),
            self::NOT_STARTED => $this->settings->get($competition, 'not_started_message'),
            default => $this->settings->get($competition, 'closed_message'),
        };

        return ['state' => $state, 'is_open' => $state === self::OPEN, 'message' => $message];
    }

    public function entryIsVotable(Competition $competition, CompetitionParticipant $entry): bool
    {
        $participant = $entry->participant;

        return $this->competitionState($competition)['is_open']
            && $entry->voting_enabled
            && $participant !== null
            && $participant->is_active
            && ! $participant->trashed();
    }

    /** @throws VotingException */
    public function assertCanVote(Competition $competition, CompetitionParticipant $entry): void
    {
        $state = $this->competitionState($competition);
        if (! $state['is_open']) {
            throw VotingException::closed($state['message'] ?? 'Voting is closed.', 'voting_'.$state['state']);
        }

        $participant = $entry->participant;
        if (! $entry->voting_enabled || ! $participant || ! $participant->is_active || $participant->trashed()) {
            throw VotingException::closed('Voting is currently disabled for this participant.', 'participant_voting_disabled');
        }
    }
}
