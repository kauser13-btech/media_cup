<?php

namespace App\Models;

use App\Enums\VoteStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Vote extends Model
{
    protected $fillable = [
        'uuid', 'competition_id', 'participant_id', 'voter_id', 'verification_id',
        'scope_key', 'status', 'idempotency_key', 'ip_address', 'user_agent',
        'voted_at', 'invalidated_at', 'invalidated_by', 'invalidation_reason',
    ];

    protected function casts(): array
    {
        return [
            'status' => VoteStatus::class,
            'voted_at' => 'datetime',
            'invalidated_at' => 'datetime',
        ];
    }

    public function competition(): BelongsTo
    {
        return $this->belongsTo(Competition::class);
    }

    public function participant(): BelongsTo
    {
        return $this->belongsTo(Participant::class)->withTrashed();
    }

    public function voter(): BelongsTo
    {
        return $this->belongsTo(Voter::class);
    }

    public function invalidatedBy(): BelongsTo
    {
        return $this->belongsTo(AdminUser::class, 'invalidated_by')->withTrashed();
    }

    public function auditLogs(): HasMany
    {
        return $this->hasMany(VoteAuditLog::class)->latest('id');
    }
}
