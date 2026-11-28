<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** resource = Participant, with optional "entry" (CompetitionParticipant) relation loaded */
class AdminParticipantResource extends JsonResource
{
    public static array $ranks = [];

    public function toArray(Request $request): array
    {
        $entry = $this->relationLoaded('currentEntry') ? $this->currentEntry : null;
        $rank = self::$ranks[$this->id] ?? null;

        return [
            'id' => $this->id,
            'name' => $this->name,
            'slug' => $this->slug,
            'description' => $this->description,
            'logo_url' => $this->logoUrl(),
            'website_url' => $this->website_url,
            'category_id' => $this->category_id,
            'category' => $this->whenLoaded('category', fn () => [
                'id' => $this->category->id, 'name' => $this->category->name, 'slug' => $this->category->slug,
            ]),
            'is_active' => $this->is_active,
            'display_order' => $this->display_order,
            'archived' => $this->trashed(),
            'archived_at' => $this->deleted_at?->toIso8601String(),
            'competition' => $entry ? [
                'entry_id' => $entry->id,
                'competition_id' => $entry->competition_id,
                'voting_enabled' => $entry->voting_enabled,
                'is_featured' => $entry->is_featured,
                'display_order' => $entry->display_order,
                'votes' => $entry->vote_count,
                'rank' => $rank['rank'] ?? null,
                'percentage' => $rank['percentage'] ?? 0,
            ] : null,
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
