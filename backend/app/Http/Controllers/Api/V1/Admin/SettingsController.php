<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\SettingsRequest;
use App\Http\Resources\CompetitionResource;
use App\Models\Competition;
use App\Services\Audit\AuditLogger;
use App\Services\Leaderboard\LeaderboardService;
use App\Services\Settings\CompetitionSettings;
use App\Support\ApiResponse;
use App\Support\CurrentCompetition;
use App\Support\MediaStorage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Competition settings and voting controls (global switch, pause, schedule, rules).
 */
class SettingsController extends Controller
{
    private const COMPETITION_FIELDS = ['name', 'tagline', 'description', 'status', 'starts_at', 'ends_at'];

    private const CONTROL_FIELDS = ['status', 'voting_enabled', 'starts_at', 'ends_at'];

    public function __construct(
        private readonly CompetitionSettings $settings,
        private readonly AuditLogger $audit,
        private readonly LeaderboardService $leaderboard,
    ) {}

    public function show(Request $request): JsonResponse
    {
        return ApiResponse::ok($this->payload(CurrentCompetition::resolve($request)));
    }

    public function update(SettingsRequest $request): JsonResponse
    {
        $competition = CurrentCompetition::resolve($request);
        $data = $request->validated();
        $user = $request->user();

        // Voting controls require voting.control; everything else requires settings.manage.
        $touchesControls = (bool) array_intersect_key($data, array_flip(self::CONTROL_FIELDS));
        $touchesSettings = (bool) array_diff_key($data, array_flip(self::CONTROL_FIELDS));
        if (($touchesControls && ! $user->hasPermission('voting.control')) || ($touchesSettings && ! $user->hasPermission('settings.manage'))) {
            return response()->json(['success' => false, 'message' => 'You do not have permission to change these settings.', 'code' => 'forbidden'], 403);
        }

        DB::transaction(function () use ($competition, $data, $request) {
            $original = $competition->getAttributes();
            $fields = array_intersect_key($data, array_flip([...self::COMPETITION_FIELDS, 'voting_enabled']));
            if ($request->hasFile('logo')) {
                MediaStorage::delete($competition->logo_path);
                $fields['logo_path'] = MediaStorage::store($request->file('logo'), 'competitions');
            } elseif (! empty($data['remove_logo'])) {
                MediaStorage::delete($competition->logo_path);
                $fields['logo_path'] = null;
            }
            $competition->fill($fields)->save();
            $this->audit->logChanges('competition.updated', $competition, $original);

            $changes = $this->settings->update($competition, array_intersect_key($data, CompetitionSettings::DEFAULTS));
            if ($changes['new']) {
                $this->audit->log('competition.settings_updated', $competition, $changes['old'], $changes['new']);
            }
        });

        $this->leaderboard->invalidate($competition);

        return ApiResponse::ok($this->payload($competition->refresh()), 'Settings saved.');
    }

    /** PATCH /admin/settings/voting  { action: open|close|pause|resume } — quick voting controls */
    public function votingControl(Request $request): JsonResponse
    {
        $data = $request->validate(['action' => ['required', 'in:open,close,pause,resume,end']]);
        $competition = CurrentCompetition::resolve($request);
        $original = $competition->getAttributes();

        match ($data['action']) {
            'open' => $competition->fill(['voting_enabled' => true, 'status' => 'active']),
            'close' => $competition->fill(['voting_enabled' => false]),
            'pause' => $competition->fill(['status' => 'paused']),
            'resume' => $competition->fill(['status' => 'active']),
            'end' => $competition->fill(['status' => 'ended', 'voting_enabled' => false]),
        };
        $competition->save();
        $this->audit->logChanges('competition.voting_'.$data['action'], $competition, $original);
        $this->leaderboard->invalidate($competition);

        return ApiResponse::ok($this->payload($competition), 'Voting controls updated.');
    }

    private function payload(Competition $competition): array
    {
        return [
            'competition' => [
                'id' => $competition->id,
                'name' => $competition->name,
                'slug' => $competition->slug,
                'tagline' => $competition->tagline,
                'description' => $competition->description,
                'status' => $competition->status->value,
                'voting_enabled' => $competition->voting_enabled,
                'starts_at' => $competition->starts_at?->toIso8601String(),
                'ends_at' => $competition->ends_at?->toIso8601String(),
            ],
            'public' => new CompetitionResource($competition),
            'settings' => $this->settings->all($competition),
            'environment' => [
                'sms_driver' => config('voting.sms.driver'),
                'captcha_configured' => ! empty(config('voting.captcha.turnstile_secret')),
                'otp_ttl_seconds' => (int) config('voting.otp.ttl_seconds'),
                'otp_max_attempts' => (int) config('voting.otp.max_attempts'),
                'display_timezone' => config('voting.display_timezone'),
            ],
            'competitions' => Competition::query()->orderByDesc('is_default')->get(['id', 'name', 'slug', 'is_default']),
        ];
    }
}
