<?php

namespace Tests\Feature\Voting;

use App\Models\CompetitionParticipant;
use App\Models\Participant;
use App\Models\Vote;
use App\Services\Leaderboard\LeaderboardService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class LeaderboardTest extends TestCase
{
    use RefreshDatabase;

    private int $phoneSeq = 0;

    private function vote(string $slug): void
    {
        $phone = sprintf('0171%07d', ++$this->phoneSeq);
        $this->castVote($slug, $phone)->assertCreated();
    }

    public function test_leaderboard_ranks_by_valid_votes(): void
    {
        foreach (['ntv', 'ntv', 'ntv', 'samakal', 'samakal', 'btv'] as $slug) {
            $this->vote($slug);
        }

        $board = $this->getJson('/api/v1/competitions/abg-media-cup/leaderboard?per_page=5')->assertOk();
        $board->assertJsonPath('data.total_votes', 6)
            ->assertJsonPath('data.entries.0.participant.slug', 'ntv')
            ->assertJsonPath('data.entries.0.rank', 1)
            ->assertJsonPath('data.entries.0.votes', 3)
            ->assertJsonPath('data.entries.0.percentage', 50)
            ->assertJsonPath('data.entries.1.participant.slug', 'samakal')
            ->assertJsonPath('data.entries.2.participant.slug', 'btv')
            ->assertJsonPath('data.entries.3.rank', 4)          // all zero-vote entries share rank 4
            ->assertJsonPath('data.entries.4.rank', 4)
            ->assertJsonPath('data.podium.0.participant.slug', 'ntv')
            ->assertJsonPath('meta.total', 48);
    }

    public function test_category_leaderboard(): void
    {
        $this->vote('samakal');
        $this->vote('ntv');
        $this->vote('ntv');

        $this->getJson('/api/v1/competitions/abg-media-cup/leaderboard?category=newspaper')->assertOk()
            ->assertJsonPath('data.entries.0.participant.slug', 'samakal')
            ->assertJsonPath('data.entries.0.rank', 1)
            ->assertJsonPath('data.entries.0.percentage', 100)
            ->assertJsonPath('meta.total', 16);
    }

    public function test_invalidated_votes_do_not_count(): void
    {
        $this->vote('ntv');
        $this->vote('ntv');
        $this->vote('btv');

        $this->app['auth']->forgetGuards();
        $this->actingAsAdmin();
        $this->patchJson('/api/v1/admin/votes/'.Vote::query()->where('participant_id', Participant::query()->where('slug', 'ntv')->value('id'))->value('id').'/invalidate', ['reason' => 'Fraudulent pattern detected'])->assertOk();

        $board = $this->getJson('/api/v1/competitions/abg-media-cup/leaderboard')->json('data');
        $ntv = collect($board['entries'])->firstWhere('participant.slug', 'ntv');
        $this->assertSame(1, $ntv['votes']);
        $this->assertSame(2, $board['total_votes']);
    }

    public function test_cache_is_invalidated_after_a_vote(): void
    {
        config(['cache.default' => 'array', 'voting.leaderboard.cache_ttl_seconds' => 3600]);
        $this->getJson('/api/v1/competitions/abg-media-cup/leaderboard')->assertJsonPath('data.total_votes', 0);
        $this->vote('ntv');
        $this->getJson('/api/v1/competitions/abg-media-cup/leaderboard')->assertJsonPath('data.total_votes', 1);
    }

    public function test_returns_every_team_without_pagination_by_default(): void
    {
        $this->getJson('/api/v1/competitions/abg-media-cup/leaderboard')->assertOk()
            ->assertJsonCount(48, 'data.entries')->assertJsonPath('meta.total', 48)->assertJsonPath('meta.last_page', 1);
        $this->getJson('/api/v1/competitions/abg-media-cup/participants')->assertOk()
            ->assertJsonCount(48, 'data')->assertJsonPath('meta.total', 48)->assertJsonPath('meta.leader_votes', 0);
        $this->getJson('/api/v1/competitions/abg-media-cup/participants?category=newspaper')->assertOk()->assertJsonCount(16, 'data');
    }

    public function test_search_and_pagination(): void
    {
        $this->getJson('/api/v1/competitions/abg-media-cup/leaderboard?search=daily&per_page=3&page=2')->assertOk()
            ->assertJsonPath('meta.current_page', 2)
            ->assertJsonCount(3, 'data.entries');
    }

    public function test_rank_change_after_snapshot(): void
    {
        $this->vote('ntv');
        app(LeaderboardService::class)->snapshotRanks($this->competition());
        $this->vote('btv');
        $this->vote('btv');

        $btv = collect($this->getJson('/api/v1/competitions/abg-media-cup/leaderboard')->json('data.entries'))->firstWhere('participant.slug', 'btv');
        $this->assertSame(1, $btv['rank']);
        $this->assertGreaterThan(0, $btv['rank_change']);
    }

    public function test_recount_repairs_drifted_counters(): void
    {
        $this->vote('ntv');
        CompetitionParticipant::query()->update(['vote_count' => 7]);
        $fixed = app(LeaderboardService::class)->recount($this->competition());

        $this->assertSame(48, $fixed);
        $this->assertSame(1, (int) CompetitionParticipant::query()->sum('vote_count'));
    }

    public function test_hidden_vote_counts(): void
    {
        $this->vote('ntv');
        $this->setCompetitionSettings(['show_vote_counts' => false]);
        Cache::flush();
        $this->getJson('/api/v1/competitions/abg-media-cup/leaderboard')
            ->assertJsonPath('data.total_votes', null)
            ->assertJsonPath('data.entries.0.votes', null)
            ->assertJsonPath('data.entries.0.participant.slug', 'ntv');
    }
}
