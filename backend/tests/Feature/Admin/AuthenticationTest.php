<?php

namespace Tests\Feature\Admin;

use App\Models\AdminAuditLog;
use App\Notifications\AdminResetPasswordNotification;
use App\Services\Auth\Totp;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class AuthenticationTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_login_and_receives_token(): void
    {
        $admin = $this->admin();
        $response = $this->postJson('/api/v1/admin/login', ['email' => $admin->email, 'password' => 'Secret#Password123'])
            ->assertOk()
            ->assertJsonStructure(['data' => ['token', 'expires_at', 'admin' => ['id', 'email', 'role', 'permissions']]]);

        $this->withHeader('Authorization', 'Bearer '.$response->json('data.token'))
            ->getJson('/api/v1/admin/me')->assertOk()->assertJsonPath('data.email', $admin->email);

        $this->assertDatabaseHas('admin_audit_logs', ['admin_user_id' => $admin->id, 'action' => 'auth.login']);
    }

    public function test_login_rejects_wrong_password_and_inactive_accounts(): void
    {
        $admin = $this->admin();
        $this->postJson('/api/v1/admin/login', ['email' => $admin->email, 'password' => 'wrong'])->assertStatus(401);

        $inactive = $this->admin(attributes: ['is_active' => false]);
        $this->postJson('/api/v1/admin/login', ['email' => $inactive->email, 'password' => 'Secret#Password123'])->assertStatus(401);

        $this->assertDatabaseHas('security_events', ['type' => 'admin_login_failed']);
    }

    public function test_unauthenticated_requests_are_rejected(): void
    {
        $this->getJson('/api/v1/admin/dashboard')->assertStatus(401)->assertJsonPath('code', 'unauthenticated');
        $this->get('/api/v1/admin/dashboard')->assertStatus(401);
    }

    public function test_logout_revokes_the_token(): void
    {
        $admin = $this->admin();
        $token = $this->postJson('/api/v1/admin/login', ['email' => $admin->email, 'password' => 'Secret#Password123'])->json('data.token');

        $this->withHeader('Authorization', "Bearer {$token}")->postJson('/api/v1/admin/logout')->assertOk();
        $this->assertSame(0, $admin->tokens()->count());
    }

    public function test_deactivated_admin_token_stops_working(): void
    {
        $admin = $this->admin();
        $token = $admin->createToken('t', ['admin:full'])->plainTextToken;
        $admin->update(['is_active' => false]);

        $this->withHeader('Authorization', "Bearer {$token}")->getJson('/api/v1/admin/me')->assertStatus(401);
    }

    public function test_two_factor_login_flow(): void
    {
        $totp = new Totp;
        $secret = $totp->generateSecret();
        $admin = $this->admin();
        $admin->forceFill(['two_factor_secret' => $secret, 'two_factor_confirmed_at' => now()])->save();

        $challenge = $this->postJson('/api/v1/admin/login', ['email' => $admin->email, 'password' => 'Secret#Password123'])
            ->assertOk()->assertJsonPath('data.two_factor_required', true)->json('data.challenge_token');

        // The challenge token alone cannot access the admin API.
        $this->withHeader('Authorization', "Bearer {$challenge}")->getJson('/api/v1/admin/me')->assertStatus(401);

        $this->withHeader('Authorization', "Bearer {$challenge}")
            ->postJson('/api/v1/admin/two-factor-challenge', ['code' => $totp->code($secret) === '000000' ? '111111' : '000000'])
            ->assertStatus(422);

        $full = $this->withHeader('Authorization', "Bearer {$challenge}")
            ->postJson('/api/v1/admin/two-factor-challenge', ['code' => $totp->code($secret)])
            ->assertOk()->json('data.token');

        $this->app['auth']->forgetGuards();
        $this->withHeader('Authorization', "Bearer {$full}")->getJson('/api/v1/admin/me')->assertOk();
    }

    public function test_password_reset_flow(): void
    {
        Notification::fake();
        $admin = $this->admin();

        $this->postJson('/api/v1/admin/forgot-password', ['email' => $admin->email])->assertOk();
        $this->postJson('/api/v1/admin/forgot-password', ['email' => 'nobody@example.test'])->assertOk(); // no enumeration

        $token = null;
        Notification::assertSentTo($admin, AdminResetPasswordNotification::class, function ($n) use (&$token) {
            $token = $n->token;

            return true;
        });

        $this->postJson('/api/v1/admin/reset-password', [
            'token' => $token, 'email' => $admin->email,
            'password' => 'New#Password4567', 'password_confirmation' => 'New#Password4567',
        ])->assertOk();

        $this->postJson('/api/v1/admin/login', ['email' => $admin->email, 'password' => 'New#Password4567'])->assertOk();
        $this->assertTrue(AdminAuditLog::query()->where('action', 'auth.password_reset')->exists());
    }

    public function test_login_is_rate_limited(): void
    {
        $admin = $this->admin();
        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/v1/admin/login', ['email' => $admin->email, 'password' => 'wrong']);
        }
        $this->postJson('/api/v1/admin/login', ['email' => $admin->email, 'password' => 'wrong'])->assertStatus(429);
    }
}
