<?php

namespace App\Services\Security;

use App\Models\SecurityEvent;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Records suspicious activity for the admin "Suspicious activity" report.
 * Writing an event must never break the user-facing request.
 */
class SecurityMonitor
{
    public const OTP_FAILED = 'otp_failed';

    public const OTP_LOCKED = 'otp_locked';

    public const RATE_LIMITED = 'rate_limited';

    public const BLOCKED_PHONE = 'blocked_phone_attempt';

    public const DUPLICATE_VOTE = 'duplicate_vote_attempt';

    public const CAPTCHA_FAILED = 'captcha_failed';

    public const HIGH_IP_VOLUME = 'high_ip_vote_volume';

    public const ADMIN_LOGIN_FAILED = 'admin_login_failed';

    public function record(
        string $type,
        string $severity = 'low',
        ?string $phone = null,
        ?string $ip = null,
        ?int $competitionId = null,
        array $context = [],
    ): void {
        try {
            SecurityEvent::query()->create([
                'competition_id' => $competitionId,
                'type' => $type,
                'severity' => $severity,
                'phone' => $phone,
                'ip_address' => $ip ?? request()?->ip(),
                'context' => $context ?: null,
            ]);
        } catch (Throwable $e) {
            Log::warning('Failed to record security event', ['type' => $type, 'error' => $e->getMessage()]);
        }
    }
}
