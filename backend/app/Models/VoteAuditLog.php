<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class VoteAuditLog extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = [
        'vote_id', 'admin_user_id', 'action', 'previous_status', 'new_status', 'reason', 'ip_address',
    ];

    protected function casts(): array
    {
        return ['created_at' => 'datetime'];
    }

    public function vote(): BelongsTo
    {
        return $this->belongsTo(Vote::class);
    }

    public function admin(): BelongsTo
    {
        return $this->belongsTo(AdminUser::class, 'admin_user_id')->withTrashed();
    }
}
