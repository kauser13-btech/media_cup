<?php

namespace App\Http\Resources;

use App\Services\Settings\CompetitionSettings;
use App\Services\Voting\VotingEligibility;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Storage;

/** Public competition payload, including the voting state and public-facing settings. */
class CompetitionResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $settings = app(CompetitionSettings::class)->all($this->resource);
        $state = app(VotingEligibility::class)->competitionState($this->resource);
        $disk = Storage::disk(config('filesystems.media_disk'));

        return [
            'id' => $this->id,
            'name' => $this->name,
            'slug' => $this->slug,
            'tagline' => $this->tagline,
            'description' => $this->description,
            'logo_url' => $this->logo_path ? $disk->url($this->logo_path) : null,
            'banner_url' => $this->banner_path ? $disk->url($this->banner_path) : null,
            'status' => $this->status->value,
            'starts_at' => $this->starts_at?->toIso8601String(),
            'ends_at' => $this->ends_at?->toIso8601String(),
            'server_time' => now()->toIso8601String(),
            'voting' => [
                'state' => $state['state'],
                'is_open' => $state['is_open'],
                'message' => $state['message'],
            ],
            'rules' => [
                'vote_mode' => $settings['vote_mode'],
                'otp_required' => (bool) $settings['otp_required'],
                'email_required' => (bool) $settings['email_required'],
                'captcha_enabled' => (bool) $settings['captcha_enabled'] && config('voting.captcha.turnstile_secret'),
                'number_captcha_enabled' => (bool) $settings['number_captcha_enabled'],
                'number_captcha_length' => (int) config('voting.number_captcha.length', 4),
                'captcha_site_key' => $settings['captcha_enabled'] ? config('voting.captcha.turnstile_site_key') : null,
                'otp_resend_cooldown_seconds' => (int) config('voting.otp.resend_cooldown_seconds'),
                'otp_length' => (int) config('voting.otp.length'),
            ],
            'leaderboard' => [
                'public' => (bool) $settings['leaderboard_public'],
                'show_vote_counts' => (bool) $settings['show_vote_counts'],
                'refresh_seconds' => max(5, (int) $settings['leaderboard_refresh_seconds']),
            ],
            'content' => [
                'terms_and_conditions' => $settings['terms_and_conditions'],
                'voting_rules' => $settings['voting_rules'],
                'success_message' => $settings['success_message'],
            ],
        ];
    }
}
