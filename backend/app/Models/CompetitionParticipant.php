<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\Pivot;

class CompetitionParticipant extends Pivot
{
    protected $table = 'competition_participants';

    public $incrementing = true;

    protected $fillable = [
        'competition_id', 'participant_id', 'voting_enabled', 'is_featured',
        'display_order', 'vote_count', 'previous_rank', 'rank_snapshot_at',
    ];

    protected function casts(): array
    {
        return [
            'voting_enabled' => 'boolean',
            'is_featured' => 'boolean',
            'vote_count' => 'integer',
            'previous_rank' => 'integer',
            'rank_snapshot_at' => 'datetime',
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
}
