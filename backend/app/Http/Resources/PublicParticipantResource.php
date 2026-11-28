<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Public participant card. Expects: resource = CompetitionParticipant (with participant.category),
 * plus additional context set via ->additional-style static props.
 */
class PublicParticipantResource extends JsonResource
{
    /** @var array<int, array> participant_id => leaderboard entry */
    public static array $ranks = [];

    public static bool $showCounts = true;

    public static bool $competitionOpen = false;

    public function toArray(Request $request): array
    {
        $p = $this->participant;
        $rank = self::$ranks[$p->id] ?? null;
        $votable = self::$competitionOpen && $this->voting_enabled && $p->is_active;

        return [
            'id' => $p->id,
            'name' => $p->name,
            'slug' => $p->slug,
            'description' => $p->description,
            'logo_url' => $p->logoUrl(),
            'website_url' => $p->website_url,
            'category' => [
                'id' => $p->category->id,
                'name' => $p->category->name,
                'slug' => $p->category->slug,
            ],
            'is_featured' => (bool) $this->is_featured,
            'voting_enabled' => (bool) $this->voting_enabled,
            'can_vote' => $votable,
            'rank' => $rank['rank'] ?? null,
            'rank_change' => $rank['rank_change'] ?? 0,
            'votes' => self::$showCounts ? ($rank['votes'] ?? (int) $this->vote_count) : null,
            'percentage' => self::$showCounts ? ($rank['percentage'] ?? 0) : null,
        ];
    }
}
