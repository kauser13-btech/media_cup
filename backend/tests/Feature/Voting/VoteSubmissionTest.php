<?php

namespace Tests\Feature\Voting;

use App\Enums\CompetitionStatus;
use App\Models\BlockedPhoneNumber;
use App\Models\CompetitionParticipant;
use App\Models\Participant;
use App\Models\Vote;
use App\Models\VoteAuditLog;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class VoteSubmissionTest extends TestCase
{
    use RefreshDatabase;

    private function entry(string $slug): CompetitionParticipant
    {
        return CompetitionParticipant::query()
            ->where('participant_id', Participant::query()->where('slug', $slug)->value('id'))->firstOrFail();
    }

    public function test_full_voting_workflow(): void
    {
        $response = $this->castVote('ntv')->assertCreated()
            ->assertJsonPath('data.status', 'valid')
            ->assertJsonPath('data.participant.slug', 'ntv');

        $vote = Vote::query()->firstOrFail();
        $this->assertSame($response->json('data.receipt'), $vote->uuid);
        $this->assertSame(0, (int) $vote->scope_key);
        $this->assertNotNull($vote->voter->phone_verified_at);
        $this->assertSame(1, $this->entry('ntv')->vote_count);
        $this->assertTrue(VoteAuditLog::query()->where('vote_id', $vote->id)->where('action', 'created')->exists());

        $this->getJson('/api/v1/votes/status?competition=abg-media-cup&receipt='.$vote->uuid)
            ->assertOk()->assertJsonPath('data.receipt.participant.slug', 'ntv');
    }

    public function test_one_vote_per_phone_per_competition(): void
    {
        $this->castVote('ntv')->assertCreated();

        // Different participant, same phone — blocked at OTP request time…
        $this->requestOtp('btv')->assertStatus(409)->assertJsonPath('code', 'already_voted');
        // …and in a different number format too.
        $this->requestOtp('btv', '+880 1712-345678')->assertStatus(409);

        $this->assertSame(1, Vote::query()->count());
    }

    public function test_duplicate_blocked_at_submission_even_with_a_second_verified_token(): void
    {
        // Obtain two verified tokens before any vote exists (simulates two tabs / a race).
        $first = $this->verifiedToken('ntv');
        $this->travel(61)->seconds();
        $second = $this->verifiedToken('btv');

        $this->postJson('/api/v1/votes/submit', ['vote_token' => $first])->assertCreated();
        $this->postJson('/api/v1/votes/submit', ['vote_token' => $second])->assertStatus(409)->assertJsonPath('code', 'already_voted');

        $this->assertSame(1, Vote::query()->count());
        $this->assertSame(0, $this->entry('btv')->vote_count);
        $this->assertDatabaseHas('security_events', ['type' => 'duplicate_vote_attempt']);
    }

    public function test_per_participant_mode_allows_one_vote_per_participant(): void
    {
        $this->setCompetitionSettings(['vote_mode' => 'per_participant']);

        $this->castVote('ntv')->assertCreated();
        $this->travel(61)->seconds();
        $this->castVote('btv')->assertCreated();
        $this->travel(61)->seconds();
        $this->requestOtp('ntv')->assertStatus(409);

        $this->assertSame(2, Vote::query()->count());
    }

    public function test_database_unique_constraint_prevents_duplicates(): void
    {
        $this->castVote('ntv')->assertCreated();
        $vote = Vote::query()->first();

        $this->expectException(UniqueConstraintViolationException::class);
        Vote::query()->create([
            'uuid' => (string) Str::uuid(),
            'competition_id' => $vote->competition_id,
            'participant_id' => Participant::query()->where('slug', 'btv')->value('id'),
            'voter_id' => $vote->voter_id,
            'scope_key' => 0,
            'status' => 'valid',
            'voted_at' => now(),
        ]);
    }

    public function test_vote_token_is_single_use_and_retries_are_idempotent(): void
    {
        $token = $this->verifiedToken('ntv');
        $receipt = $this->postJson('/api/v1/votes/submit', ['vote_token' => $token], ['Idempotency-Key' => 'abc-12345'])->assertCreated()->json('data.receipt');

        // Same key → same receipt, no second vote.
        $this->postJson('/api/v1/votes/submit', ['vote_token' => $token], ['Idempotency-Key' => 'abc-12345'])->assertCreated()->assertJsonPath('data.receipt', $receipt);
        // Retry without key → still the same vote (token already consumed).
        $this->postJson('/api/v1/votes/submit', ['vote_token' => $token])->assertCreated()->assertJsonPath('data.receipt', $receipt);

        $this->assertSame(1, Vote::query()->count());
        $this->assertSame(1, $this->entry('ntv')->vote_count);
    }

    public function test_invalid_or_expired_token_is_rejected(): void
    {
        $this->postJson('/api/v1/votes/submit', ['vote_token' => str_repeat('x', 64)])->assertStatus(401);

        $token = $this->verifiedToken('ntv');
        $this->travel(config('voting.otp.vote_token_ttl_seconds') + 1)->seconds();
        $this->postJson('/api/v1/votes/submit', ['vote_token' => $token])->assertStatus(401)->assertJsonPath('code', 'vote_token_expired');
    }

    public function test_voting_disabled_globally(): void
    {
        $token = $this->verifiedToken('ntv');
        $this->competition()->update(['voting_enabled' => false]);

        $this->postJson('/api/v1/votes/submit', ['vote_token' => $token])->assertStatus(403)->assertJsonPath('code', 'voting_closed');
        $this->requestOtp('btv', '01812345678')->assertStatus(403);
        $this->getJson('/api/v1/competitions/abg-media-cup/leaderboard')->assertOk();   // leaderboard stays public
        $this->assertSame(0, Vote::query()->count());
    }

    public function test_voting_paused(): void
    {
        $this->competition()->update(['status' => CompetitionStatus::Paused]);
        $this->requestOtp()->assertStatus(403)->assertJsonPath('code', 'voting_paused');
    }

    public function test_voting_disabled_for_a_single_participant(): void
    {
        $this->castVote('ntv', '01912345678')->assertCreated();
        $this->entry('ntv')->update(['voting_enabled' => false]);

        $this->requestOtp('ntv')->assertStatus(403)->assertJsonPath('code', 'participant_voting_disabled');
        $this->castVote('btv')->assertCreated();   // others unaffected

        // Disabled participant stays visible with existing votes.
        $this->getJson('/api/v1/participants/ntv')->assertOk()
            ->assertJsonPath('data.participant.can_vote', false)
            ->assertJsonPath('data.participant.votes', 1);
    }

    public function test_participant_disabled_between_verification_and_submission(): void
    {
        $token = $this->verifiedToken('ntv');
        $this->entry('ntv')->update(['voting_enabled' => false]);
        $this->postJson('/api/v1/votes/submit', ['vote_token' => $token])->assertStatus(403);
    }

    public function test_voting_before_start_date(): void
    {
        $this->competition()->update(['starts_at' => now()->addDay()]);
        $this->requestOtp()->assertStatus(403)->assertJsonPath('code', 'voting_not_started');
        $this->getJson('/api/v1/competitions/abg-media-cup')->assertJsonPath('data.competition.voting.state', 'not_started');
    }

    public function test_voting_after_end_date(): void
    {
        $token = $this->verifiedToken('ntv');
        $this->competition()->update(['ends_at' => now()->subSecond()]);

        $this->postJson('/api/v1/votes/submit', ['vote_token' => $token])->assertStatus(403)->assertJsonPath('code', 'voting_ended');
        $this->requestOtp('btv', '01812345678')->assertStatus(403)->assertJsonPath('code', 'voting_ended');
    }

    public function test_blocked_after_verification_cannot_submit(): void
    {
        $token = $this->verifiedToken('ntv');
        BlockedPhoneNumber::query()->create(['phone' => '+8801712345678', 'reason' => 'fraud']);
        $this->postJson('/api/v1/votes/submit', ['vote_token' => $token])->assertStatus(403)->assertJsonPath('code', 'phone_blocked');
    }
}
