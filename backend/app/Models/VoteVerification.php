<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class VoteVerification extends Model
{
    protected $fillable = [
        'uuid', 'competition_id', 'participant_id', 'phone', 'name', 'email',
        'otp_hash', 'otp_expires_at', 'attempts', 'send_count', 'last_sent_at',
        'verified_at', 'vote_token_hash', 'vote_token_expires_at', 'consumed_at',
        'ip_address', 'user_agent',
    ];

    protected $hidden = ['otp_hash', 'vote_token_hash'];

    protected function casts(): array
    {
        return [
            'otp_expires_at' => 'datetime',
            'last_sent_at' => 'datetime',
            'verified_at' => 'datetime',
            'vote_token_expires_at' => 'datetime',
            'consumed_at' => 'datetime',
            'attempts' => 'integer',
            'send_count' => 'integer',
        ];
    }

    public function competition(): BelongsTo
    {
        return $this->belongsTo(Competition::class);
    }

    public function participant(): BelongsTo
    {
        return $this->belongsTo(Participant::class);
    }

    public function smsLogs(): HasMany
    {
        return $this->hasMany(SmsDeliveryLog::class, 'verification_id');
    }
}
