<?php

namespace App\Services\Security;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Cloudflare Turnstile server-side verification.
 */
class TurnstileVerifier
{
    public function isConfigured(): bool
    {
        return ! empty(config('voting.captcha.turnstile_secret'));
    }

    public function verify(?string $token, ?string $ip = null): bool
    {
        if (! $token) {
            return false;
        }

        try {
            $response = Http::asForm()->timeout(5)->post(config('voting.captcha.verify_url'), [
                'secret' => config('voting.captcha.turnstile_secret'),
                'response' => $token,
                'remoteip' => $ip,
            ]);

            return (bool) $response->json('success', false);
        } catch (Throwable $e) {
            Log::error('Turnstile verification error', ['error' => $e->getMessage()]);

            return false;   // fail closed
        }
    }
}
