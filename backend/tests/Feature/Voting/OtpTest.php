<?php

namespace Tests\Feature\Voting;

use App\Jobs\SendSmsJob;
use App\Models\BlockedPhoneNumber;
use App\Models\SmsDeliveryLog;
use App\Models\Voter;
use App\Models\VoteVerification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class OtpTest extends TestCase
{
    use RefreshDatabase;

    public function test_otp_is_generated_hashed_and_queued_for_sms(): void
    {
        Queue::fake();
        $this->requestOtp()->assertOk()
            ->assertJsonPath('data.otp_required', true)
            ->assertJsonPath('data.phone_masked', '+88017*****678');

        Queue::assertPushed(SendSmsJob::class, fn ($job) => $job->phone === '+8801712345678');
        $otp = $this->lastOtp();
        $verification = VoteVerification::query()->firstOrFail();

        $this->assertSame('+8801712345678', $verification->phone);
        $this->assertNotSame($otp, $verification->otp_hash);
        $this->assertStringNotContainsString($otp, (string) $verification->otp_hash);
        $this->assertSame(64, strlen($verification->otp_hash));
        $this->assertDatabaseHas('sms_delivery_logs', ['phone' => '+8801712345678', 'status' => 'queued']);
    }

    public function test_sms_job_records_delivery_status(): void
    {
        $this->requestOtp()->assertOk();   // sync queue + log driver
        $this->assertSame('sent', SmsDeliveryLog::query()->first()->status);
    }

    public function test_correct_otp_issues_vote_token_and_cannot_be_reused(): void
    {
        Queue::fake();
        $id = $this->requestOtp()->json('data.verification_id');
        $otp = $this->lastOtp();

        $this->postJson('/api/v1/votes/verify-otp', ['verification_id' => $id, 'otp' => $otp])
            ->assertOk()->assertJsonStructure(['data' => ['vote_token', 'vote_token_expires_at']]);
        $this->postJson('/api/v1/votes/verify-otp', ['verification_id' => $id, 'otp' => $otp])->assertStatus(409);
    }

    public function test_invalid_otp_is_rejected_and_attempts_counted(): void
    {
        Queue::fake();
        $id = $this->requestOtp()->json('data.verification_id');
        $wrong = $this->lastOtp() === '123456' ? '654321' : '123456';

        $this->postJson('/api/v1/votes/verify-otp', ['verification_id' => $id, 'otp' => $wrong])
            ->assertStatus(422)->assertJsonPath('code', 'otp_invalid')->assertJsonPath('meta.attempts_remaining', 4);
        $this->assertSame(1, VoteVerification::query()->first()->attempts);
        $this->assertDatabaseHas('security_events', ['type' => 'otp_failed']);
    }

    public function test_max_attempts_locks_the_verification(): void
    {
        Queue::fake();
        $id = $this->requestOtp()->json('data.verification_id');
        $otp = $this->lastOtp();
        $wrong = $otp === '123456' ? '654321' : '123456';

        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/v1/votes/verify-otp', ['verification_id' => $id, 'otp' => $wrong]);
        }
        // Even the correct code is refused once locked.
        $this->postJson('/api/v1/votes/verify-otp', ['verification_id' => $id, 'otp' => $otp])
            ->assertStatus(429)->assertJsonPath('code', 'otp_locked');
    }

    public function test_expired_otp_is_rejected(): void
    {
        Queue::fake();
        $id = $this->requestOtp()->json('data.verification_id');
        $otp = $this->lastOtp();

        $this->travel(config('voting.otp.ttl_seconds') + 1)->seconds();
        $this->postJson('/api/v1/votes/verify-otp', ['verification_id' => $id, 'otp' => $otp])
            ->assertStatus(422)->assertJsonPath('code', 'otp_expired');
    }

    public function test_resend_cooldown_is_enforced(): void
    {
        Queue::fake();
        $id = $this->requestOtp()->json('data.verification_id');

        $this->postJson('/api/v1/votes/resend-otp', ['verification_id' => $id])->assertStatus(429)->assertJsonPath('code', 'otp_cooldown');
        $this->requestOtp()->assertStatus(429)->assertJsonPath('code', 'otp_cooldown');

        $this->travel(config('voting.otp.resend_cooldown_seconds') + 1)->seconds();
        $this->postJson('/api/v1/votes/resend-otp', ['verification_id' => $id])->assertOk();
        Queue::assertPushed(SendSmsJob::class, 2);
    }

    public function test_phone_rate_limit(): void
    {
        Queue::fake();
        config(['voting.otp.resend_cooldown_seconds' => 0]);
        for ($i = 0; $i < 5; $i++) {
            $this->requestOtp()->assertOk();
        }
        $this->requestOtp()->assertStatus(429)->assertJsonPath('code', 'rate_limited');
    }

    public function test_invalid_input_is_rejected(): void
    {
        $this->requestOtp(phone: '12345')->assertStatus(422)->assertJsonValidationErrors('phone_e164');
        $this->requestOtp(overrides: ['email' => ''])->assertStatus(422)->assertJsonValidationErrors('email');
        $this->requestOtp(overrides: ['terms_accepted' => false])->assertStatus(422)->assertJsonValidationErrors('terms_accepted');
        $this->requestOtp('does-not-exist')->assertNotFound();
    }

    public function test_blocked_phone_cannot_request_otp(): void
    {
        BlockedPhoneNumber::query()->create(['phone' => '+8801712345678', 'reason' => 'fraud']);
        $this->requestOtp()->assertStatus(403)->assertJsonPath('code', 'phone_blocked');
    }

    public function test_otp_can_be_disabled(): void
    {
        $this->setCompetitionSettings(['otp_required' => false]);
        $token = $this->requestOtp()->assertOk()->assertJsonPath('data.otp_required', false)->json('data.vote_token');

        $this->postJson('/api/v1/votes/submit', ['vote_token' => $token])->assertCreated();
        $this->assertNull(Voter::query()->first()->phone_verified_at, 'Unverified voters must not be flagged as verified');
    }

    public function test_email_can_be_optional(): void
    {
        $this->setCompetitionSettings(['email_required' => false]);
        Queue::fake();
        $this->requestOtp(overrides: ['email' => null])->assertOk();
    }
}
