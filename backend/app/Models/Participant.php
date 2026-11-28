<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Storage;

class Participant extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'category_id', 'name', 'slug', 'description', 'logo_path',
        'website_url', 'is_active', 'display_order',
    ];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'display_order' => 'integer'];
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(ParticipantCategory::class, 'category_id');
    }

    public function entries(): HasMany
    {
        return $this->hasMany(CompetitionParticipant::class);
    }

    public function votes(): HasMany
    {
        return $this->hasMany(Vote::class);
    }

    public function logoUrl(): ?string
    {
        return $this->logo_path
            ? Storage::disk(config('filesystems.media_disk'))->url($this->logo_path)
            : null;
    }
}
