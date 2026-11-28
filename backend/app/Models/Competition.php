<?php

namespace App\Models;

use App\Enums\CompetitionStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Competition extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'name', 'slug', 'tagline', 'description', 'logo_path', 'banner_path',
        'status', 'voting_enabled', 'is_default', 'starts_at', 'ends_at',
    ];

    protected function casts(): array
    {
        return [
            'status' => CompetitionStatus::class,
            'voting_enabled' => 'boolean',
            'is_default' => 'boolean',
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    public function participants(): BelongsToMany
    {
        return $this->belongsToMany(Participant::class, 'competition_participants')
            ->using(CompetitionParticipant::class)
            ->withPivot(['id', 'voting_enabled', 'is_featured', 'display_order', 'vote_count', 'previous_rank'])
            ->withTimestamps();
    }

    public function entries(): HasMany
    {
        return $this->hasMany(CompetitionParticipant::class);
    }

    public function settings(): HasMany
    {
        return $this->hasMany(CompetitionSetting::class);
    }

    public function votes(): HasMany
    {
        return $this->hasMany(Vote::class);
    }

    public static function default(): ?self
    {
        return static::query()->where('is_default', true)->first()
            ?? static::query()->orderByDesc('id')->first();
    }
}
