<?php

namespace App\Services\Leaderboard;

use App\Enums\VoteStatus;
use App\Models\Competition;
use App\Models\CompetitionParticipant;
use App\Models\Vote;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Leaderboard computation and caching.
 *
 * Source of truth is the votes table (status = valid). The denormalised
 * competition_participants.vote_count counter is maintained transactionally and
 * can be reconciled with recount(). Cached results are keyed by a per-competition
 * "version" that is bumped after every committed vote or invalidation.
 */
class LeaderboardService
{
    /**
     * @return array{total_votes: int, generated_at: string, entries: array<int, array>}
     */
    public function get(Competition $competition, ?string $categorySlug = null): array
    {
        $key = sprintf('leaderboard:%d:v%d:%s', $competition->id, $this->version($competition), $categorySlug ?: 'all');

        return Cache::remember($key, now()->addSeconds(config('voting.leaderboard.cache_ttl_seconds')), function () use ($competition, $categorySlug) {
            return $this->compute($competition, $categorySlug);
        });
    }

    public function compute(Competition $competition, ?string $categorySlug = null): array
    {
        $rows = CompetitionParticipant::query()
            ->select('competition_participants.*')
            ->join('participants', 'participants.id', '=', 'competition_participants.participant_id')
            ->join('participant_categories', 'participant_categories.id', '=', 'participants.category_id')
            ->where('competition_participants.competition_id', $competition->id)
            ->whereNull('participants.deleted_at')
            ->where('participants.is_active', true)
            ->when($categorySlug, fn ($q) => $q->where('participant_categories.slug', $categorySlug))
            ->orderByDesc('competition_participants.vote_count')
            ->orderBy('participants.name')
            ->with('participant.category')
            ->get();

        $total = (int) $rows->sum('vote_count');
        $entries = [];
        $rank = 0;
        $previousVotes = null;

        foreach ($rows as $index => $row) {
            // Standard competition ranking (1, 2, 2, 4): ties share a rank.
            if ($previousVotes !== $row->vote_count) {
                $rank = $index + 1;
                $previousVotes = $row->vote_count;
            }
            $participant = $row->participant;
            $entries[] = [
                'rank' => $rank,
                'previous_rank' => $categorySlug ? null : $row->previous_rank,
                'rank_change' => (! $categorySlug && $row->previous_rank) ? $row->previous_rank - $rank : 0,
                'votes' => (int) $row->vote_count,
                'percentage' => $total > 0 ? round($row->vote_count / $total * 100, 2) : 0.0,
                'voting_enabled' => (bool) $row->voting_enabled,
                'is_featured' => (bool) $row->is_featured,
                'participant' => [
                    'id' => $participant->id,
                    'name' => $participant->name,
                    'slug' => $participant->slug,
                    'logo_url' => $participant->logoUrl(),
                    'category' => [
                        'id' => $participant->category->id,
                        'name' => $participant->category->name,
                        'slug' => $participant->category->slug,
                    ],
                ],
            ];
        }

        return ['total_votes' => $total, 'generated_at' => now()->toIso8601String(), 'entries' => $entries];
    }

    /** Overall rank + votes keyed by participant_id (used by participant listings). */
    public function rankMap(Competition $competition): array
    {
        $map = [];
        foreach ($this->get($competition)['entries'] as $e) {
            $map[$e['participant']['id']] = $e;
        }

        return $map;
    }

    /** Public competition statistics (cached with the same version). */
    public function stats(Competition $competition): array
    {
        $key = sprintf('competition:%d:stats:v%d', $competition->id, $this->version($competition));

        return Cache::remember($key, now()->addSeconds(config('voting.leaderboard.cache_ttl_seconds')), function () use ($competition) {
            $valid = Vote::query()->where('competition_id', $competition->id)->where('status', VoteStatus::Valid);

            return [
                'total_participants' => count($this->get($competition)['entries']),
                'total_votes' => (clone $valid)->count(),
                'total_verified_voters' => (clone $valid)
                    ->join('voters', 'voters.id', '=', 'votes.voter_id')
                    ->whereNotNull('voters.phone_verified_at')
                    ->distinct()
                    ->count('votes.voter_id'),
            ];
        });
    }

    public function invalidate(Competition $competition): void
    {
        $key = "leaderboard:{$competition->id}:version";
        if (! Cache::has($key)) {
            Cache::forever($key, 1);
        }
        Cache::increment($key);
    }

    /** Stores the current overall ranks so the next leaderboard can show rank movement. */
    public function snapshotRanks(Competition $competition): int
    {
        $entries = $this->compute($competition)['entries'];
        DB::transaction(function () use ($competition, $entries) {
            foreach ($entries as $e) {
                CompetitionParticipant::query()
                    ->where('competition_id', $competition->id)
                    ->where('participant_id', $e['participant']['id'])
                    ->update(['previous_rank' => $e['rank'], 'rank_snapshot_at' => now()]);
            }
        });
        $this->invalidate($competition);

        return count($entries);
    }

    /** Reconciles the denormalised counters with the votes table. Returns number of corrected rows. */
    public function recount(Competition $competition): int
    {
        $fixed = 0;
        DB::transaction(function () use ($competition, &$fixed) {
            // Lock the counters first so concurrent vote transactions wait, then count.
            $entries = CompetitionParticipant::query()->where('competition_id', $competition->id)->lockForUpdate()->get();
            $counts = Vote::query()
                ->where('competition_id', $competition->id)
                ->where('status', VoteStatus::Valid)
                ->groupBy('participant_id')
                ->pluck(DB::raw('COUNT(*)'), 'participant_id');

            foreach ($entries as $entry) {
                $actual = (int) ($counts[$entry->participant_id] ?? 0);
                if ($entry->vote_count !== $actual) {
                    $entry->forceFill(['vote_count' => $actual])->save();
                    $fixed++;
                }
            }
        });
        $this->invalidate($competition);

        return $fixed;
    }

    private function version(Competition $competition): int
    {
        return (int) Cache::get("leaderboard:{$competition->id}:version", 1);
    }
}
