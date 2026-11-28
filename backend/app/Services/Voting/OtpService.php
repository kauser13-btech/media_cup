<?php

namespace App\Services\Voting;

use App\Enums\VoteMode;
use App\Exceptions\VotingException;
use App\Jobs\SendSmsJob;
use App\Models\BlockedPhoneNumber;
use App\Models\Competition;
use App\Models\CompetitionParticipant;
use App\Models\SmsDeliveryLog;
use App\Models\Vote;
use App\Models\Voter;
use App\Models\VoteVerification;
use App\Services\Security\NumberCaptcha;
use App\Services\Security\SecurityMonitor;
use App\Services\Security\TurnstileVerifier;
use App\Services\Settings\CompetitionSettings;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Steps 2–4 of the voting workflow: collect voter details, send an OTP, verify it,
 * and issue a single-use vote token.
 */
class OtpService
{
    public function __construct(
        private readonly CompetitionSettings $settings,
        private readonly VotingEligibility $eligibility,
        private readonly SecurityMonitor $monitor,
        private readonly TurnstileVerifier $turnstile,
        private readonly NumberCaptcha $numberCaptcha,
    ) {}

    /**
     * @param  array{name: string, phone: string, email: ?string, captcha_token?: ?string, captcha_id?: ?string, captcha_answer?: ?string}  $data  phone already normalised
     * @return array{verification: VoteVerification, otp_required: bool, vote_token: ?string, debug_otp: ?string}
     */
    public function request(Competition $competition, CompetitionParticipant $entry, array $data, ?string $ip, ?string $userAgent): array
    {
        $this->eligibility->assertCanVote($competition, $entry);
        $phone = $data['phone'];

        if ($this->settings->get($competition, 'number_captcha_enabled')
            && ! $this->numberCaptcha->verify($data['captcha_id'] ?? null, $data['captcha_answer'] ?? null)) {
            $this->monitor->record(SecurityMonitor::CAPTCHA_FAILED, 'low', $phone, $ip, $competition->id, ['type' => 'number']);
            throw new VotingException('The number you typed did not match the image. Please try the new one.', 'captcha_invalid', 422);
        }

        if ($this->settings->get($competition, 'captcha_enabled') && $this->turnstile->isConfigured()
            && ! $this->turnstile->verify($data['captcha_token'] ?? null, $ip)) {
            $this->monitor->record(SecurityMonitor::CAPTCHA_FAILED, 'medium', $phone, $ip, $competition->id);
            throw new VotingException('Security verification failed. Please try again.', 'captcha_failed', 422);
        }

        if (BlockedPhoneNumber::isBlocked($phone)) {
            $this->monitor->record(SecurityMonitor::BLOCKED_PHONE, 'high', $phone, $ip, $competition->id);
            throw new VotingException('This mobile number is not allowed to vote.', 'phone_blocked', 403);
        }

        // Early, friendly duplicate check. The authoritative check is the DB constraint at submission.
        if ($this->hasAlreadyVoted($competition, $phone, $entry->participant_id)) {
            throw VotingException::duplicate();
        }

        $otpRequired = (bool) $this->settings->get($competition, 'otp_required');

        if (! $otpRequired) {
            $token = Str::random(64);
            $verification = VoteVerification::query()->create([
                'uuid' => (string) Str::uuid(),
                'competition_id' => $competition->id,
                'participant_id' => $entry->participant_id,
                'phone' => $phone,
                'name' => $data['name'],
                'email' => $data['email'] ?? null,
                'vote_token_hash' => hash('sha256', $token),
                'vote_token_expires_at' => now()->addSeconds(config('voting.otp.vote_token_ttl_seconds')),
                'ip_address' => $ip,
                'user_agent' => $userAgent ? substr($userAgent, 0, 500) : null,
            ]);

            return ['verification' => $verification, 'otp_required' => false, 'vote_token' => $token, 'debug_otp' => null];
        }

        $cooldown = (int) config('voting.otp.resend_cooldown_seconds');
        $recent = VoteVerification::query()
            ->where('phone', $phone)
            ->where('competition_id', $competition->id)
            ->whereNotNull('last_sent_at')
            ->latest('last_sent_at')
            ->first();
        if ($recent && $recent->last_sent_at->gt(now()->subSeconds($cooldown))) {
            $retry = $cooldown - (int) $recent->last_sent_at->diffInSeconds(now());
            throw new VotingException(
                "Please wait {$retry} seconds before requesting another code.",
                'otp_cooldown', 429, ['retry_after' => max(1, $retry)]
            );
        }

        $otp = $this->generateOtp();
        $verification = DB::transaction(function () use ($competition, $entry, $data, $phone, $ip, $userAgent, $otp) {
            $uuid = (string) Str::uuid();
            $verification = VoteVerification::query()->create([
                'uuid' => $uuid,
                'competition_id' => $competition->id,
                'participant_id' => $entry->participant_id,
                'phone' => $phone,
                'name' => $data['name'],
                'email' => $data['email'] ?? null,
                'otp_hash' => $this->hashOtp($uuid, $otp),
                'otp_expires_at' => now()->addSeconds(config('voting.otp.ttl_seconds')),
                'send_count' => 1,
                'last_sent_at' => now(),
                'ip_address' => $ip,
                'user_agent' => $userAgent ? substr($userAgent, 0, 500) : null,
            ]);
            $this->dispatchSms($verification, $otp);

            return $verification;
        });

        return [
            'verification' => $verification,
            'otp_required' => true,
            'vote_token' => null,
            'debug_otp' => $this->exposeDebugOtp() ? $otp : null,
        ];
    }

    /** Re-sends a fresh OTP for an existing, unverified verification. */
    public function resend(string $uuid, ?string $ip): array
    {
        $verification = VoteVerification::query()->where('uuid', $uuid)->first();
        if (! $verification || $verification->verified_at || ! $verification->otp_hash) {
            throw new VotingException('Verification request not found. Please start again.', 'verification_not_found', 404);
        }

        $this->eligibility->assertCanVote($verification->competition, $this->entryFor($verification));

        $cooldown = (int) config('voting.otp.resend_cooldown_seconds');
        if ($verification->last_sent_at && $verification->last_sent_at->gt(now()->subSeconds($cooldown))) {
            $retry = $cooldown - (int) $verification->last_sent_at->diffInSeconds(now());
            throw new VotingException("Please wait {$retry} seconds before requesting another code.", 'otp_cooldown', 429, ['retry_after' => max(1, $retry)]);
        }
        if ($verification->send_count >= config('voting.otp.max_sends_per_verification')) {
            throw new VotingException('Maximum number of codes sent. Please start again later.', 'otp_send_limit', 429);
        }
        if ($verification->attempts >= config('voting.otp.max_attempts')) {
            throw new VotingException('Too many incorrect attempts. Please start again.', 'otp_locked', 429);
        }

        $otp = $this->generateOtp();
        DB::transaction(function () use ($verification, $otp) {
            $verification->forceFill([
                'otp_hash' => $this->hashOtp($verification->uuid, $otp),
                'otp_expires_at' => now()->addSeconds(config('voting.otp.ttl_seconds')),
                'send_count' => $verification->send_count + 1,
                'last_sent_at' => now(),
            ])->save();
            $this->dispatchSms($verification, $otp);
        });

        return ['verification' => $verification->refresh(), 'debug_otp' => $this->exposeDebugOtp() ? $otp : null];
    }

    /**
     * @return array{verification: VoteVerification, vote_token: string}
     *
     * @throws VotingException
     */
    public function verify(string $uuid, string $otp, ?string $ip): array
    {
        $maxAttempts = (int) config('voting.otp.max_attempts');

        // Evaluate inside a locked transaction so the attempt counter is race-free,
        // and commit the counter even when verification fails.
        [$outcome, $verification, $token] = DB::transaction(function () use ($uuid, $otp, $maxAttempts) {
            $v = VoteVerification::query()->where('uuid', $uuid)->lockForUpdate()->first();

            if ($v?->verified_at) {
                return ['already_verified', $v, null];
            }
            if (! $v || ! $v->otp_hash) {
                return ['not_found', $v, null];
            }
            if ($v->attempts >= $maxAttempts) {
                return ['locked', $v, null];
            }
            if ($v->otp_expires_at === null || $v->otp_expires_at->isPast()) {
                return ['expired', $v, null];
            }

            $v->attempts++;
            if (! hash_equals($v->otp_hash, $this->hashOtp($v->uuid, $otp))) {
                $v->save();

                return [$v->attempts >= $maxAttempts ? 'locked' : 'invalid', $v, null];
            }

            $token = Str::random(64);
            $v->forceFill([
                'verified_at' => now(),
                'otp_hash' => null,          // an OTP can be used only once
                'vote_token_hash' => hash('sha256', $token),
                'vote_token_expires_at' => now()->addSeconds(config('voting.otp.vote_token_ttl_seconds')),
            ])->save();

            return ['ok', $v, $token];
        });

        return match ($outcome) {
            'ok' => ['verification' => $verification, 'vote_token' => $token],
            'not_found' => throw new VotingException('Verification request not found. Please start again.', 'verification_not_found', 404),
            'already_verified' => throw new VotingException('This code has already been used.', 'otp_already_used', 409),
            'expired' => throw new VotingException('The verification code has expired. Please request a new code.', 'otp_expired', 422),
            'locked' => $this->lockedFailure($verification, $ip),
            default => $this->invalidFailure($verification, $ip, $maxAttempts),
        };
    }

    public function hasAlreadyVoted(Competition $competition, string $phone, int $participantId): bool
    {
        $voterId = Voter::query()->where('phone', $phone)->value('id');
        if (! $voterId) {
            return false;
        }

        $query = Vote::query()->where('competition_id', $competition->id)->where('voter_id', $voterId);
        if ($this->settings->voteMode($competition) === VoteMode::PerParticipant) {
            $query->where('participant_id', $participantId);
        }

        return $query->exists();
    }

    private function invalidFailure(VoteVerification $v, ?string $ip, int $max): never
    {
        $this->monitor->record(SecurityMonitor::OTP_FAILED, 'low', $v->phone, $ip, $v->competition_id, ['attempts' => $v->attempts]);

        throw new VotingException('The verification code is incorrect.', 'otp_invalid', 422, ['attempts_remaining' => max(0, $max - $v->attempts)]);
    }

    private function lockedFailure(VoteVerification $v, ?string $ip): never
    {
        $this->monitor->record(SecurityMonitor::OTP_LOCKED, 'medium', $v->phone, $ip, $v->competition_id, ['attempts' => $v->attempts]);

        throw new VotingException('Too many incorrect attempts. Please request a new code.', 'otp_locked', 429);
    }

    private function entryFor(VoteVerification $v): CompetitionParticipant
    {
        return CompetitionParticipant::query()
            ->where('competition_id', $v->competition_id)
            ->where('participant_id', $v->participant_id)
            ->with('participant')
            ->firstOrFail();
    }

    private function generateOtp(): string
    {
        $length = max(4, min(8, (int) config('voting.otp.length')));

        return str_pad((string) random_int(0, 10 ** $length - 1), $length, '0', STR_PAD_LEFT);
    }

    /** HMAC with the app key, salted per verification. OTPs are never stored in plaintext. */
    private function hashOtp(string $uuid, string $otp): string
    {
        return hash_hmac('sha256', $uuid.'|'.$otp, (string) config('app.key'));
    }

    private function dispatchSms(VoteVerification $verification, string $otp): void
    {
        $log = SmsDeliveryLog::query()->create([
            'verification_id' => $verification->id,
            'phone' => $verification->phone,
            'provider' => config('voting.sms.driver'),
            'purpose' => 'otp',
            'status' => 'queued',
        ]);

        $message = strtr(config('voting.sms.message'), [
            ':code' => $otp,
            ':minutes' => (string) max(1, intdiv((int) config('voting.otp.ttl_seconds'), 60)),
        ]);

        SendSmsJob::dispatch($log->id, $verification->phone, $message)->afterCommit();
    }

    /** Only ever true for the local "log" driver in a local debug environment. */
    private function exposeDebugOtp(): bool
    {
        return config('voting.sms.driver') === 'log' && config('app.debug') && app()->environment('local', 'testing');
    }
}
