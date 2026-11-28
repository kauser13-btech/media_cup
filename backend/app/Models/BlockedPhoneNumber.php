<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BlockedPhoneNumber extends Model
{
    protected $fillable = ['phone', 'reason', 'blocked_by', 'expires_at'];

    protected function casts(): array
    {
        return ['expires_at' => 'datetime'];
    }

    public function blocker(): BelongsTo
    {
        return $this->belongsTo(AdminUser::class, 'blocked_by')->withTrashed();
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()));
    }

    public static function isBlocked(string $phone): bool
    {
        return static::query()->active()->where('phone', $phone)->exists();
    }
}
