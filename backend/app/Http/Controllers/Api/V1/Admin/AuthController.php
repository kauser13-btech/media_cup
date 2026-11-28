<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\LoginRequest;
use App\Http\Resources\AdminUserResource;
use App\Models\AdminUser;
use App\Services\Audit\AuditLogger;
use App\Services\Auth\Totp;
use App\Services\Security\SecurityMonitor;
use App\Support\ApiResponse;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Validation\Rules\Password as PasswordRule;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    public function __construct(private readonly AuditLogger $audit, private readonly Totp $totp) {}

    /** POST /admin/login */
    public function login(LoginRequest $request, SecurityMonitor $monitor): JsonResponse
    {
        $admin = AdminUser::query()->where('email', strtolower($request->input('email')))->first();

        if (! $admin || ! Hash::check($request->input('password'), $admin->password) || ! $admin->is_active) {
            $monitor->record(SecurityMonitor::ADMIN_LOGIN_FAILED, 'medium', null, $request->ip(), null, ['email' => $request->input('email')]);
            if ($admin) {
                $this->audit->log('auth.login_failed', $admin, admin: $admin);
            }

            return response()->json(['success' => false, 'message' => 'These credentials do not match our records.', 'code' => 'invalid_credentials'], 401);
        }

        if ($admin->hasTwoFactorEnabled()) {
            $challenge = $admin->createToken('2fa-challenge', ['admin:2fa-challenge'], now()->addMinutes(5));

            return ApiResponse::ok(['two_factor_required' => true, 'challenge_token' => $challenge->plainTextToken], 'Enter the code from your authenticator app.');
        }

        return $this->issueToken($admin, $request);
    }

    /** POST /admin/two-factor-challenge  (Bearer: challenge token) */
    public function twoFactorChallenge(Request $request): JsonResponse
    {
        $request->validate(['code' => ['required', 'string', 'max:10']]);
        /** @var AdminUser $admin */
        $admin = $request->user();
        if (! $admin->tokenCan('admin:2fa-challenge') || $admin->tokenCan('admin:full')) {
            return response()->json(['success' => false, 'message' => 'Invalid challenge.', 'code' => 'invalid_challenge'], 401);
        }
        if (! $admin->hasTwoFactorEnabled() || ! $this->totp->verify($admin->two_factor_secret, $request->input('code'))) {
            $this->audit->log('auth.two_factor_failed', $admin, admin: $admin);
            throw ValidationException::withMessages(['code' => 'The authentication code is invalid.']);
        }

        $admin->currentAccessToken()->delete();

        return $this->issueToken($admin, $request);
    }

    /** POST /admin/logout */
    public function logout(Request $request): JsonResponse
    {
        $this->audit->log('auth.logout', $request->user());
        $request->user()->currentAccessToken()?->delete();

        return ApiResponse::ok(null, 'Logged out.');
    }

    /** GET /admin/me */
    public function me(Request $request): JsonResponse
    {
        return ApiResponse::ok(new AdminUserResource($request->user()->load('role')));
    }

    /** POST /admin/forgot-password — always returns the same response (no account enumeration). */
    public function forgotPassword(Request $request): JsonResponse
    {
        $request->validate(['email' => ['required', 'email', 'max:190']]);
        Password::broker('admins')->sendResetLink(['email' => strtolower($request->input('email'))]);

        return ApiResponse::ok(null, 'If an account exists for that email address, a password reset link has been sent.');
    }

    /** POST /admin/reset-password */
    public function resetPassword(Request $request): JsonResponse
    {
        $request->validate([
            'token' => ['required', 'string'],
            'email' => ['required', 'email'],
            'password' => ['required', 'confirmed', PasswordRule::min(12)->letters()->mixedCase()->numbers()->symbols()],
        ]);

        $status = Password::broker('admins')->reset(
            $request->only('email', 'password', 'password_confirmation', 'token'),
            function (AdminUser $admin, string $password) {
                $admin->forceFill(['password' => $password])->save();
                $admin->tokens()->delete();          // revoke every session
                $this->audit->log('auth.password_reset', $admin, admin: $admin);
                event(new PasswordReset($admin));
            }
        );

        if ($status !== Password::PASSWORD_RESET) {
            throw ValidationException::withMessages(['email' => __($status)]);
        }

        return ApiResponse::ok(null, 'Your password has been reset. Please sign in.');
    }

    /** PUT /admin/profile/password */
    public function changePassword(Request $request): JsonResponse
    {
        $request->validate([
            'current_password' => ['required', 'string'],
            'password' => ['required', 'confirmed', PasswordRule::min(12)->letters()->mixedCase()->numbers()->symbols()],
        ]);
        $admin = $request->user();
        if (! Hash::check($request->input('current_password'), $admin->password)) {
            throw ValidationException::withMessages(['current_password' => 'The current password is incorrect.']);
        }
        $admin->forceFill(['password' => $request->input('password')])->save();
        $admin->tokens()->where('id', '!=', $admin->currentAccessToken()->id)->delete();
        $this->audit->log('auth.password_changed', $admin);

        return ApiResponse::ok(null, 'Password updated. Other sessions have been signed out.');
    }

    /** POST /admin/profile/two-factor — begin setup */
    public function enableTwoFactor(Request $request): JsonResponse
    {
        $admin = $request->user();
        if ($admin->hasTwoFactorEnabled()) {
            return response()->json(['success' => false, 'message' => 'Two-factor authentication is already enabled.', 'code' => 'two_factor_enabled'], 409);
        }
        $secret = $this->totp->generateSecret();
        $admin->forceFill(['two_factor_secret' => $secret, 'two_factor_confirmed_at' => null])->save();

        return ApiResponse::ok([
            'secret' => $secret,
            'otpauth_url' => $this->totp->provisioningUri($secret, $admin->email),
        ], 'Scan the code with your authenticator app, then confirm with a code.');
    }

    /** POST /admin/profile/two-factor/confirm */
    public function confirmTwoFactor(Request $request): JsonResponse
    {
        $request->validate(['code' => ['required', 'string', 'max:10']]);
        $admin = $request->user();
        if (! $admin->two_factor_secret || ! $this->totp->verify($admin->two_factor_secret, $request->input('code'))) {
            throw ValidationException::withMessages(['code' => 'The authentication code is invalid.']);
        }
        $admin->forceFill(['two_factor_confirmed_at' => now()])->save();
        $this->audit->log('auth.two_factor_enabled', $admin);

        return ApiResponse::ok(null, 'Two-factor authentication enabled.');
    }

    /** DELETE /admin/profile/two-factor */
    public function disableTwoFactor(Request $request): JsonResponse
    {
        $request->validate(['password' => ['required', 'string']]);
        $admin = $request->user();
        if (! Hash::check($request->input('password'), $admin->password)) {
            throw ValidationException::withMessages(['password' => 'The password is incorrect.']);
        }
        $admin->forceFill(['two_factor_secret' => null, 'two_factor_confirmed_at' => null])->save();
        $this->audit->log('auth.two_factor_disabled', $admin);

        return ApiResponse::ok(null, 'Two-factor authentication disabled.');
    }

    private function issueToken(AdminUser $admin, Request $request): JsonResponse
    {
        $ttl = (int) config('voting.admin.token_ttl_minutes');
        $token = $admin->createToken('admin-panel', ['admin:full'], now()->addMinutes($ttl));
        $admin->forceFill(['last_login_at' => now(), 'last_login_ip' => $request->ip()])->save();
        $this->audit->log('auth.login', $admin, admin: $admin);

        return ApiResponse::ok([
            'token' => $token->plainTextToken,
            'expires_at' => $token->accessToken->expires_at?->toIso8601String(),
            'admin' => (new AdminUserResource($admin->load('role')))->toArray($request->setUserResolver(fn () => $admin)),
        ], 'Signed in.');
    }
}
