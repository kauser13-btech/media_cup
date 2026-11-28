<?php

namespace Tests;

use App\Jobs\SendSmsJob;
use App\Models\AdminUser;
use App\Models\Competition;
use App\Models\Role;
use App\Services\Settings\CompetitionSettings;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;

abstract class TestCase extends BaseTestCase
{
    protected bool $seedBaseData = true;

    /**
     * The seeder applies the launch configuration (OTP off, number CAPTCHA on).
     * Most tests exercise the full OTP flow, so they switch to it explicitly;
     * NumberCaptchaTest sets this to false to test the launch configuration.
     */
    protected bool $useOtpFlow = true;

    protected function setUp(): void
    {
        parent::setUp();
        // Never write uploaded/imported media to the real disk during tests.
        Storage::fake(config('filesystems.media_disk'));
        if ($this->seedBaseData) {
            $this->seed(DatabaseSeeder::class);
            if ($this->useOtpFlow) {
                $this->setCompetitionSettings(['otp_required' => true, 'number_captcha_enabled' => false, 'email_required' => true]);
            }
        }
    }

    protected function setCompetitionSettings(array $values): void
    {
        app(CompetitionSettings::class)->update($this->competition(), $values);
    }

    protected function competition(): Competition
    {
        return Competition::query()->where('slug', 'abg-media-cup')->firstOrFail();
    }

    protected function admin(string $role = Role::SUPER_ADMIN, array $attributes = []): AdminUser
    {
        return AdminUser::query()->create(array_merge([
            'role_id' => Role::query()->where('name', $role)->value('id'),
            'name' => ucfirst($role).' User',
            'email' => $role.uniqid().'@example.test',
            'password' => 'Secret#Password123',
            'is_active' => true,
        ], $attributes));
    }

    /** Authenticates as an admin holding a full-access token. */
    protected function actingAsAdmin(string $role = Role::SUPER_ADMIN): AdminUser
    {
        $admin = $this->admin($role);
        $token = $admin->createToken('test', ['admin:full'])->plainTextToken;
        $this->withHeader('Authorization', 'Bearer '.$token);

        return $admin;
    }

    protected function requestOtp(string $participant = 'ntv', string $phone = '01712345678', array $overrides = []): TestResponse
    {
        return $this->postJson('/api/v1/votes/request-otp', array_merge([
            'competition' => 'abg-media-cup',
            'participant' => $participant,
            'name' => 'Rahim Uddin',
            'phone' => $phone,
            'email' => 'rahim@example.com',
            'terms_accepted' => true,
        ], $overrides));
    }

    /** Runs request → verify and returns a vote token. */
    protected function verifiedToken(string $participant = 'ntv', string $phone = '01712345678'): string
    {
        Queue::fake();
        $verificationId = $this->requestOtp($participant, $phone)->assertOk()->json('data.verification_id');
        $otp = $this->lastOtp();

        return $this->postJson('/api/v1/votes/verify-otp', ['verification_id' => $verificationId, 'otp' => $otp])
            ->assertOk()->json('data.vote_token');
    }

    protected function lastOtp(): string
    {
        $jobs = Queue::pushed(SendSmsJob::class);
        $job = $jobs->last();
        preg_match('/\b(\d{6})\b/', $job->message, $m);

        return $m[1];
    }

    protected function castVote(string $participant = 'ntv', string $phone = '01712345678', ?string $idempotencyKey = null): TestResponse
    {
        $token = $this->verifiedToken($participant, $phone);
        $headers = $idempotencyKey ? ['Idempotency-Key' => $idempotencyKey] : [];

        return $this->postJson('/api/v1/votes/submit', ['vote_token' => $token], $headers);
    }
}
