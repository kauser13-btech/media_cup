<?php

namespace App\Http\Resources;

use App\Support\PhoneNumber;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class VoteResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $sensitive = $request->user()?->hasPermission('voters.view_sensitive');

        return [
            'id' => $this->id,
            'uuid' => $this->uuid,
            'status' => $this->status->value,
            'voted_at' => $this->voted_at?->toIso8601String(),
            'participant' => $this->whenLoaded('participant', fn () => [
                'id' => $this->participant->id,
                'name' => $this->participant->name,
                'slug' => $this->participant->slug,
            ]),
            'voter' => $this->whenLoaded('voter', fn () => [
                'id' => $this->voter->id,
                'name' => $this->voter->name,
                'phone' => $sensitive ? $this->voter->phone : PhoneNumber::mask($this->voter->phone),
                'email' => $sensitive ? $this->voter->email : null,
                'phone_verified' => $this->voter->phone_verified_at !== null,
            ]),
            'ip_address' => $sensitive ? $this->ip_address : null,
            'user_agent' => $sensitive ? $this->user_agent : null,
            'invalidated_at' => $this->invalidated_at?->toIso8601String(),
            'invalidation_reason' => $this->invalidation_reason,
            'invalidated_by' => $this->whenLoaded('invalidatedBy', fn () => $this->invalidatedBy ? ['id' => $this->invalidatedBy->id, 'name' => $this->invalidatedBy->name] : null),
            'audit_logs' => $this->whenLoaded('auditLogs', fn () => $this->auditLogs->map(fn ($l) => [
                'id' => $l->id,
                'action' => $l->action,
                'previous_status' => $l->previous_status,
                'new_status' => $l->new_status,
                'reason' => $l->reason,
                'admin' => $l->admin ? ['id' => $l->admin->id, 'name' => $l->admin->name] : null,
                'created_at' => $l->created_at?->toIso8601String(),
            ])),
        ];
    }
}
