<?php

namespace App\Providers;

use App\Models\AdminUser;
use App\Services\Security\SecurityMonitor;
use App\Support\PhoneNumber;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        Model::shouldBeStrict(! $this->app->isProduction());

        // Behind Cloudflare + Nginx: trust the configured proxies so $request->ip() is the real client IP.
        if ($proxies = config('voting.trusted_proxies')) {
            TrustProxies::at($proxies === '*' ? '*' : array_map('trim', explode(',', $proxies)));
        }

        // Permission-based authorisation: every ability maps to a permission name.
        Gate::before(function ($user, string $ability) {
            if ($user instanceof AdminUser && str_contains($ability, '.')) {
                return $user->is_active && $user->hasPermission($ability) ? true : null;
            }

            return null;
        });

        $this->configureRateLimiting();
    }

    private function configureRateLimiting(): void
    {
        $limit = fn (string $key) => (int) config("voting.rate_limits.{$key}");
        $onLimit = function (string $scope) {
            return function (Request $request, array $headers) use ($scope) {
                app(SecurityMonitor::class)->record(SecurityMonitor::RATE_LIMITED, 'medium', PhoneNumber::normalize($request->input('phone')), $request->ip(), null, ['scope' => $scope]);

                return response()->json([
                    'success' => false,
                    'message' => 'Too many requests. Please slow down and try again shortly.',
                    'code' => 'rate_limited',
                    'meta' => ['retry_after' => (int) ($headers['Retry-After'] ?? 60)],
                ], 429, $headers);
            };
        };

        RateLimiter::for('public-api', fn (Request $r) => Limit::perMinute($limit('public_api_per_minute'))->by($r->ip()));

        RateLimiter::for('otp-request', function (Request $r) use ($limit, $onLimit) {
            $phone = PhoneNumber::normalize($r->input('phone')) ?? 'invalid';

            return [
                Limit::perHour($limit('otp_per_ip_per_hour'))->by('otp-ip:'.$r->ip())->response($onLimit('otp-ip')),
                Limit::perHour($limit('otp_per_phone_per_hour'))->by('otp-phone:'.$phone)->response($onLimit('otp-phone')),
            ];
        });

        RateLimiter::for('captcha', fn (Request $r) => Limit::perMinute((int) config('voting.number_captcha.per_ip_per_minute'))->by('captcha:'.$r->ip()));
        RateLimiter::for('otp-verify', fn (Request $r) => Limit::perMinute($limit('verify_per_ip_per_minute'))->by('verify:'.$r->ip())->response($onLimit('otp-verify')));
        RateLimiter::for('vote-submit', fn (Request $r) => Limit::perMinute($limit('submit_per_ip_per_minute'))->by('submit:'.$r->ip())->response($onLimit('vote-submit')));

        RateLimiter::for('admin-login', fn (Request $r) => [
            Limit::perMinute($limit('admin_login_per_minute'))->by('admin-login:'.$r->ip()),
            Limit::perMinute($limit('admin_login_per_minute'))->by('admin-login-email:'.strtolower((string) $r->input('email'))),
        ]);

        RateLimiter::for('admin-api', fn (Request $r) => Limit::perMinute(300)->by('admin:'.($r->user()?->id ?? $r->ip())));
    }
}
