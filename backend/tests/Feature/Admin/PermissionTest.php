<?php

namespace Tests\Feature\Admin;

use App\Models\Permission;
use App\Models\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class PermissionTest extends TestCase
{
    use RefreshDatabase;

    public function test_analyst_has_read_only_access(): void
    {
        $this->actingAsAdmin(Role::ANALYST);

        $this->getJson('/api/v1/admin/dashboard')->assertOk();
        $this->getJson('/api/v1/admin/reports/overview')->assertOk();
        $this->getJson('/api/v1/admin/leaderboard')->assertOk();

        $this->getJson('/api/v1/admin/voters')->assertForbidden();
        $this->getJson('/api/v1/admin/votes')->assertForbidden();
        $this->postJson('/api/v1/admin/participants', ['name' => 'X', 'category_id' => 1])->assertForbidden();
        $this->putJson('/api/v1/admin/settings', ['otp_required' => false])->assertForbidden();
        $this->getJson('/api/v1/admin/admin-users')->assertForbidden();
        $this->getJson('/api/v1/admin/audit-logs')->assertForbidden();
    }

    public function test_moderator_can_investigate_but_not_manage(): void
    {
        $this->actingAsAdmin(Role::MODERATOR);

        $this->getJson('/api/v1/admin/voters')->assertOk();
        $this->getJson('/api/v1/admin/votes')->assertOk();
        $this->getJson('/api/v1/admin/reports/suspicious')->assertOk();

        $this->putJson('/api/v1/admin/participants/1', ['name' => 'Changed'])->assertForbidden();
        $this->patchJson('/api/v1/admin/settings/voting', ['action' => 'close'])->assertForbidden();
        $this->getJson('/api/v1/admin/reports/export?type=participants')->assertForbidden();
    }

    public function test_admin_cannot_manage_admin_users_but_super_admin_can(): void
    {
        $this->actingAsAdmin(Role::ADMIN);
        $this->getJson('/api/v1/admin/admin-users')->assertForbidden();
        $this->putJson('/api/v1/admin/settings', ['otp_required' => false])->assertOk();

        $this->app['auth']->forgetGuards();
        $this->actingAsAdmin(Role::SUPER_ADMIN);
        $this->getJson('/api/v1/admin/admin-users')->assertOk();
        $this->postJson('/api/v1/admin/admin-users', [
            'name' => 'New Moderator', 'email' => 'mod@example.test',
            'password' => 'Strong#Password123', 'role_id' => Role::query()->where('name', Role::MODERATOR)->value('id'),
        ])->assertCreated();
    }

    public function test_permissions_come_from_the_database_not_role_names(): void
    {
        $analystRole = Role::query()->where('name', Role::ANALYST)->first();
        $this->actingAsAdmin(Role::ANALYST);
        $this->getJson('/api/v1/admin/votes')->assertForbidden();

        // Grant votes.view to the analyst role through the API as a super admin.
        $this->app['auth']->forgetGuards();
        $this->actingAsAdmin(Role::SUPER_ADMIN);
        $perms = $analystRole->permissions()->pluck('name')->push('votes.view')->all();
        $this->putJson("/api/v1/admin/roles/{$analystRole->id}", ['permissions' => $perms])->assertOk();

        $this->app['auth']->forgetGuards();
        $this->actingAsAdmin(Role::ANALYST);
        $this->getJson('/api/v1/admin/votes')->assertOk();
    }

    public function test_voter_contact_details_are_masked_without_sensitive_permission(): void
    {
        $this->castVote()->assertCreated();
        $moderatorRole = Role::query()->where('name', Role::MODERATOR)->first();
        $moderatorRole->permissions()->detach(Permission::query()->where('name', 'voters.view_sensitive')->value('id'));
        Cache::flush();

        $this->actingAsAdmin(Role::MODERATOR);
        $this->getJson('/api/v1/admin/voters')->assertOk()
            ->assertJsonPath('data.0.phone', '+88017*****678')
            ->assertJsonPath('data.0.email', 'r****@example.com');
    }

    public function test_super_admin_role_cannot_be_granted_by_admin(): void
    {
        $this->actingAsAdmin(Role::SUPER_ADMIN);
        $this->putJson('/api/v1/admin/roles/'.Role::query()->where('name', Role::SUPER_ADMIN)->value('id'), ['permissions' => []])
            ->assertStatus(422);
    }
}
