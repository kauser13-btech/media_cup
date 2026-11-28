<?php

namespace App\Http\Resources;

use App\Support\PhoneNumber;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class VoterResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $sensitive = $request->user()?->hasPermission('voters.view_sensitive');

        return [
            'id' => $this->id,
            'name' => $this->name,
            'phone' => $sensitive ? $this->phone : PhoneNumber::mask($this->phone),
            'email' => $sensitive ? $this->email : ($this->email ? preg_replace('/(?<=.).(?=[^@]*@)/', '*', $this->email) : null),
            'phone_verified' => $this->phone_verified_at !== null,
            'phone_verified_at' => $this->phone_verified_at?->toIso8601String(),
            'registration_ip' => $sensitive ? $this->registration_ip : null,
            'is_blocked' => (bool) ($this->resource->getAttributes()['is_blocked'] ?? false),
            'votes_count' => $this->whenCounted('votes'),
            'latest_vote' => $this->whenLoaded('latestVote', fn () => $this->latestVote ? [
                'id' => $this->latestVote->id,
                'participant' => $this->latestVote->participant?->name,
                'status' => $this->latestVote->status->value,
                'voted_at' => $this->latestVote->voted_at?->toIso8601String(),
            ] : null),
            'votes' => VoteResource::collection($this->whenLoaded('votes')),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
