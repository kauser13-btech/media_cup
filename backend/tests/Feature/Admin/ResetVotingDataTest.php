<?php

namespace Tests\Feature\Admin;

use App\Models\AdminUser;
use App\Models\BlockedPhoneNumber;
use App\Models\CompetitionParticipant;
use App\Models\Participant;
use App\Models\Vote;
use App\Models\VoteAuditLog;
use App\Models\Voter;
use App\Models\VoteVerification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ResetVotingDataTest extends TestCase
{
    use RefreshDatabase;

    private function seedVotes(): void
    {
        $this->castVote('ntv', '01711111111')->assertCreated();
        $this->travel(61)->seconds();
        $this->castVote('btv', '01722222222')->assertCreated();
        $this->postJson('/api/v1/votes/verify-otp', ['verification_id' => '00000000-0000-0000-0000-000000000000', 'otp' => '123456']);
        BlockedPhoneNumber::query()->create(['phone' => '+8801999999999', 'reason' => 'abuse']);
    }

    public function test_dry_run_changes_nothing(): void
    {
        $this->seedVotes();
        $this->artisan('votes:reset', ['--dry-run' => true])->expectsOutputToContain('Dry run')->assertSuccessful();
        $this->assertSame(2, Vote::query()->count());
    }

    public function test_reset_removes_voting_data_and_keeps_everything_else(): void
    {
        $this->seedVotes();
        $this->admin();

        $this->artisan('votes:reset', ['--force' => true])->assertSuccessful();

        $this->assertSame(0, Vote::query()->count());
        $this->assertSame(0, Voter::query()->count());
        $this->assertSame(0, VoteVerification::query()->count());
        $this->assertSame(0, VoteAuditLog::query()->count());
        $this->assertDatabaseCount('sms_delivery_logs', 0);
        $this->assertSame(0, (int) CompetitionParticipant::query()->sum('vote_count'));

        // kept
        $this->assertSame(48, Participant::query()->count());
        $this->assertSame(1, BlockedPhoneNumber::query()->count());
        $this->assertGreaterThan(0, AdminUser::query()->count());
        $this->assertDatabaseHas('admin_audit_logs', ['action' => 'voting_data.reset']);

        // leaderboard reflects the reset and voting works again for the same number
        $this->getJson('/api/v1/competitions/abg-media-cup/leaderboard')->assertJsonPath('data.total_votes', 0);
        $this->travel(61)->seconds();
        $this->castVote('ntv', '01711111111')->assertCreated();
    }

    public function test_confirmation_can_be_declined(): void
    {
        $this->seedVotes();
        $this->artisan('votes:reset')
            ->expectsConfirmation('Permanently delete this voting data? This cannot be undone.', 'no')
            ->assertFailed();
        $this->assertSame(2, Vote::query()->count());
    }

    public function test_refuses_in_production_without_explicit_flag(): void
    {
        $this->seedVotes();
        $this->app['env'] = 'production';
        $this->artisan('votes:reset', ['--force' => true])->assertFailed();
        $this->assertSame(2, Vote::query()->count());
    }
}
