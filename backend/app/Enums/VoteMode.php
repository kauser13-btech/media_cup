<?php

namespace App\Enums;

/**
 * Configurable voting rule (competition setting "vote_mode").
 */
enum VoteMode: string
{
    /** One verified phone number can cast exactly one vote in a competition. */
    case PerCompetition = 'per_competition';

    /** One verified phone number can vote once for each participant. */
    case PerParticipant = 'per_participant';

    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    /** Value stored in votes.scope_key, which backs the DB unique constraint. */
    public function scopeKey(int $participantId): int
    {
        return $this === self::PerCompetition ? 0 : $participantId;
    }
}
