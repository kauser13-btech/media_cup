<?php

namespace Tests\Feature\Admin;

use App\Models\AdminAuditLog;
use App\Models\CompetitionParticipant;
use App\Models\Participant;
use App\Models\ParticipantCategory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ParticipantManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_seeded_participants_and_categories(): void
    {
        $this->assertSame(48, Participant::query()->count());
        $this->assertSame(48, CompetitionParticipant::query()->count());
        $this->assertSame(['newspaper' => 16, 'online-media' => 10, 'radio' => 1, 'television' => 21],
            Participant::query()->join('participant_categories as c', 'c.id', '=', 'participants.category_id')
                ->groupBy('c.slug')->orderBy('c.slug')->selectRaw('c.slug, COUNT(*) n')->pluck('n', 'slug')->map(fn ($n) => (int) $n)->all());
        // Every participant gets its official logo from database/seeders/assets/participant-logos.
        $this->assertSame(48, Participant::query()->whereNotNull('logo_path')->count());
        Storage::disk('public')->assertExists(Participant::query()->where('slug', 'ntv')->value('logo_path'));
    }

    public function test_logo_import_keeps_existing_logos_unless_forced(): void
    {
        $ntv = Participant::query()->where('slug', 'ntv')->first();
        $ntv->forceFill(['logo_path' => 'participants/admin-uploaded.webp'])->save();

        $this->artisan('participants:import-logos')->assertSuccessful();
        $this->assertSame('participants/admin-uploaded.webp', $ntv->refresh()->logo_path);

        $this->artisan('participants:import-logos', ['--force' => true])->assertSuccessful();
        $this->assertNotSame('participants/admin-uploaded.webp', $ntv->refresh()->logo_path);
        Storage::disk('public')->assertExists($ntv->logo_path);
        $this->assertDatabaseHas('admin_audit_logs', ['action' => 'participant.logo_imported', 'subject_id' => $ntv->id]);
    }

    public function test_public_api_returns_logo_urls(): void
    {
        $this->getJson('/api/v1/participants/ntv')->assertOk()
            ->assertJsonPath('data.participant.logo_url', fn ($url) => is_string($url) && str_ends_with($url, '.webp'));
    }

    public function test_create_participant_with_logo(): void
    {
        Storage::fake('public');
        $this->actingAsAdmin();

        $response = $this->post('/api/v1/admin/participants', [
            'name' => 'Channel 24',
            'category_id' => ParticipantCategory::query()->where('slug', 'television')->value('id'),
            'description' => 'A news channel.',
            'is_featured' => 'true',
            'logo' => UploadedFile::fake()->image('logo.png', 200, 200),
        ], ['Accept' => 'application/json']);
        $response->assertCreated();

        $participant = Participant::query()->where('slug', 'channel-24')->firstOrFail();
        Storage::disk('public')->assertExists($participant->logo_path);
        $this->assertNotNull($response->json('data.logo_url'));
        $this->assertTrue((bool) $response->json('data.competition.is_featured'));
        $this->assertDatabaseHas('admin_audit_logs', ['action' => 'participant.created', 'subject_id' => $participant->id]);
    }

    public function test_validation_errors_are_returned(): void
    {
        $this->actingAsAdmin();
        $this->postJson('/api/v1/admin/participants', ['name' => ''])->assertStatus(422)
            ->assertJsonPath('code', 'validation_failed')->assertJsonValidationErrors(['name', 'category_id']);
    }

    public function test_update_participant_and_audit_changes(): void
    {
        $this->actingAsAdmin();
        $ntv = Participant::query()->where('slug', 'ntv')->first();

        $this->putJson("/api/v1/admin/participants/{$ntv->id}", [
            'name' => 'NTV Bangladesh', 'category_id' => $ntv->category_id, 'display_order' => 99, 'is_featured' => false,
        ])->assertOk()->assertJsonPath('data.name', 'NTV Bangladesh');

        $log = AdminAuditLog::query()->where('action', 'participant.updated')->latest('id')->first();
        $this->assertSame('NTV', $log->old_values['name']);
        $this->assertSame('NTV Bangladesh', $log->new_values['name']);
    }

    public function test_archiving_preserves_votes_and_hides_from_public(): void
    {
        $this->castVote('ntv')->assertCreated();
        $this->actingAsAdmin();
        $ntv = Participant::query()->where('slug', 'ntv')->first();

        $this->deleteJson("/api/v1/admin/participants/{$ntv->id}")->assertOk();

        $this->assertSoftDeleted('participants', ['id' => $ntv->id]);
        $this->assertDatabaseHas('votes', ['participant_id' => $ntv->id]);
        $this->getJson('/api/v1/participants/ntv')->assertNotFound();

        $this->postJson("/api/v1/admin/participants/{$ntv->id}/restore")->assertOk();
        $this->getJson('/api/v1/participants/ntv')->assertOk()->assertJsonPath('data.participant.votes', 1);
    }

    public function test_deactivated_participant_is_hidden_and_not_votable(): void
    {
        $this->actingAsAdmin();
        $ntv = Participant::query()->where('slug', 'ntv')->first();
        $this->putJson("/api/v1/admin/participants/{$ntv->id}", ['is_active' => false])->assertOk();

        $this->getJson('/api/v1/participants/ntv')->assertNotFound();
        $this->requestOtp('ntv')->assertStatus(403);
    }

    public function test_admin_participant_listing_filters(): void
    {
        $this->actingAsAdmin();
        $this->getJson('/api/v1/admin/participants')->assertOk()->assertJsonCount(48, 'data')->assertJsonPath('meta.total', 48);
        $this->getJson('/api/v1/admin/participants?search=tv')->assertOk()
            ->assertJsonPath('meta.total', Participant::query()->where('name', 'like', '%tv%')->count());
        $radio = ParticipantCategory::query()->where('slug', 'radio')->value('id');
        $this->getJson("/api/v1/admin/participants?category_id={$radio}")->assertOk()->assertJsonPath('meta.total', 1);
    }
}
