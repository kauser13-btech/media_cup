<?php

namespace Tests\Feature\Admin;

use App\Models\AdminAuditLog;
use App\Models\CompetitionParticipant;
use App\Models\Participant;
use App\Models\Role;
use App\Models\Vote;
use App\Models\VoteAuditLog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class VoteInvalidationTest extends TestCase
{
    use RefreshDatabase;

    public function test_invalidation_is_recorded_with_full_audit_trail(): void
    {
        $this->castVote('ntv')->assertCreated();
        $vote = Vote::query()->first();
        $admin = $this->actingAsAdmin(Role::MODERATOR);

        $this->patchJson("/api/v1/admin/votes/{$vote->id}/invalidate", ['reason' => 'Bulk votes from one device'])
            ->assertOk()->assertJsonPath('data.status', 'invalidated');

        $vote->refresh();
        $this->assertSame('invalidated', $vote->status->value);
        $this->assertSame($admin->id, $vote->invalidated_by);
        $this->assertSame('Bulk votes from one device', $vote->invalidation_reason);
        $this->assertNotNull($vote->invalidated_at);

        $log = VoteAuditLog::query()->where('vote_id', $vote->id)->where('action', 'invalidated')->firstOrFail();
        $this->assertSame($admin->id, $log->admin_user_id);
        $this->assertSame('valid', $log->previous_status);
        $this->assertSame('invalidated', $log->new_status);
        $this->assertSame('Bulk votes from one device', $log->reason);
        $this->assertNotNull($log->created_at);

        $this->assertSame(0, CompetitionParticipant::query()->where('participant_id', $vote->participant_id)->value('vote_count'));
        $this->assertTrue(AdminAuditLog::query()->where('action', 'vote.invalidated')->where('subject_id', $vote->id)->exists());
        $this->assertDatabaseCount('votes', 1);   // votes are never deleted
    }

    public function test_reason_is_required_and_double_invalidation_is_rejected(): void
    {
        $this->castVote('ntv')->assertCreated();
        $vote = Vote::query()->first();
        $this->actingAsAdmin();

        $this->patchJson("/api/v1/admin/votes/{$vote->id}/invalidate", [])->assertStatus(422);
        $this->patchJson("/api/v1/admin/votes/{$vote->id}/invalidate", ['reason' => 'Confirmed fraud'])->assertOk();
        $this->patchJson("/api/v1/admin/votes/{$vote->id}/invalidate", ['reason' => 'Confirmed fraud'])->assertStatus(409);
        $this->assertSame(0, CompetitionParticipant::query()->where('participant_id', $vote->participant_id)->value('vote_count'));
    }

    public function test_analyst_cannot_invalidate(): void
    {
        $this->castVote('ntv')->assertCreated();
        $this->actingAsAdmin(Role::ANALYST);
        $this->patchJson('/api/v1/admin/votes/'.Vote::query()->value('id').'/invalidate', ['reason' => 'Trying it out'])->assertForbidden();
    }

    public function test_invalidated_voter_still_cannot_vote_again(): void
    {
        $this->castVote('ntv')->assertCreated();
        $this->actingAsAdmin();
        $this->patchJson('/api/v1/admin/votes/'.Vote::query()->value('id').'/invalidate', ['reason' => 'Confirmed fraud'])->assertOk();

        $this->travel(61)->seconds();
        $this->requestOtp('btv')->assertStatus(409);
    }

    public function test_admin_actions_are_audit_logged_and_listable(): void
    {
        $this->actingAsAdmin();
        $ntvId = Participant::query()->where('slug', 'ntv')->value('id');
        $this->patchJson("/api/v1/admin/participants/{$ntvId}/voting-status", ['voting_enabled' => false])->assertOk();
        $this->patchJson('/api/v1/admin/settings/voting', ['action' => 'pause'])->assertOk();
        $this->postJson('/api/v1/admin/blocked-phones', ['phone' => '01999999999', 'reason' => 'Abuse'])->assertCreated();

        $actions = AdminAuditLog::query()->pluck('action')->all();
        $this->assertContains('participant.voting_disabled', $actions);
        $this->assertContains('competition.voting_pause', $actions);
        $this->assertContains('phone.blocked', $actions);

        $this->getJson('/api/v1/admin/audit-logs?action=participant')->assertOk()->assertJsonPath('data.0.action', 'participant.voting_disabled');

        // Blocked number data in the audit log is masked.
        $blocked = AdminAuditLog::query()->where('action', 'phone.blocked')->first();
        $this->assertStringContainsString('*', $blocked->new_values['phone']);
    }

    public function test_reports_and_exports(): void
    {
        $this->castVote('ntv')->assertCreated();
        $this->actingAsAdmin();

        $this->getJson('/api/v1/admin/dashboard')->assertOk()->assertJsonPath('data.kpis.total_votes', 1)->assertJsonPath('data.kpis.votes_today', 1);
        $this->getJson('/api/v1/admin/reports/votes')->assertOk()->assertJsonCount(24, 'data.hourly');
        $this->getJson('/api/v1/admin/reports/participants')->assertOk()->assertJsonPath('data.0.name', 'NTV');

        $csv = $this->get('/api/v1/admin/reports/export?type=votes&format=csv')->assertOk();
        $this->assertStringContainsString('text/csv', $csv->headers->get('Content-Type'));
        $this->get('/api/v1/admin/reports/export?type=participants&format=xlsx')->assertOk()
            ->assertHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        $this->assertTrue(AdminAuditLog::query()->where('action', 'report.exported')->exists());
    }
}
