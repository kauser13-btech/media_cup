<?php

namespace Tests\Feature\Admin;

use App\Models\Permission;
use App\Models\Role;
use App\Services\Settings\CompetitionSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class CompetitionManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_settings_can_be_read_and_updated(): void
    {
        $this->actingAsAdmin();
        $this->getJson('/api/v1/admin/settings')->assertOk()
            ->assertJsonPath('data.settings.vote_mode', 'per_competition')
            ->assertJsonPath('data.settings.otp_required', true);

        $this->putJson('/api/v1/admin/settings', [
            'name' => 'ABG MEDIA CUP 2026',
            'vote_mode' => 'per_participant',
            'email_required' => false,
            'closed_message' => 'Closed for now.',
            'leaderboard_refresh_seconds' => 30,
        ])->assertOk()->assertJsonPath('data.competition.name', 'ABG MEDIA CUP 2026');

        $settings = app(CompetitionSettings::class)->all($this->competition());
        $this->assertSame('per_participant', $settings['vote_mode']);
        $this->assertFalse($settings['email_required']);
        $this->assertDatabaseHas('admin_audit_logs', ['action' => 'competition.settings_updated']);
        $this->assertDatabaseHas('admin_audit_logs', ['action' => 'competition.updated']);
    }

    public function test_invalid_settings_are_rejected(): void
    {
        $this->actingAsAdmin();
        $this->putJson('/api/v1/admin/settings', ['vote_mode' => 'unlimited'])->assertStatus(422);
        $this->putJson('/api/v1/admin/settings', ['starts_at' => '2026-12-10', 'ends_at' => '2026-12-01'])->assertStatus(422);
    }

    public function test_voting_controls(): void
    {
        $this->actingAsAdmin();
        foreach (['pause' => 'paused', 'resume' => 'open', 'close' => 'closed', 'open' => 'open', 'end' => 'ended'] as $action => $state) {
            $this->patchJson('/api/v1/admin/settings/voting', ['action' => $action])->assertOk();
            $this->getJson('/api/v1/competitions/abg-media-cup')->assertJsonPath('data.competition.voting.state', $state);
        }
    }

    public function test_settings_and_voting_control_require_separate_permissions(): void
    {
        // Remove voting.control from Admin role: may edit messages but not flip the switch.
        $role = Role::query()->where('name', Role::ADMIN)->first();
        $role->permissions()->detach(Permission::query()->where('name', 'voting.control')->value('id'));
        Cache::flush();

        $this->actingAsAdmin(Role::ADMIN);
        $this->putJson('/api/v1/admin/settings', ['closed_message' => 'Bye'])->assertOk();
        $this->putJson('/api/v1/admin/settings', ['voting_enabled' => false])->assertForbidden();
    }

    public function test_hidden_leaderboard_returns_403_publicly_but_admin_can_view(): void
    {
        $this->actingAsAdmin();
        $this->putJson('/api/v1/admin/settings', ['leaderboard_public' => false])->assertOk();
        $this->getJson('/api/v1/competitions/abg-media-cup/leaderboard')->assertForbidden();
        $this->getJson('/api/v1/admin/leaderboard')->assertOk();
    }

    public function test_scheduler_command_ends_competition_after_end_date(): void
    {
        $this->competition()->update(['ends_at' => now()->subMinute()]);
        $this->artisan('competitions:sync-status')->assertSuccessful();
        $this->assertSame('ended', $this->competition()->status->value);
    }
}
