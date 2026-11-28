<?php

namespace App\Services\Settings;

use App\Enums\VoteMode;
use App\Models\Competition;
use App\Models\CompetitionSetting;
use Illuminate\Support\Facades\Cache;

/**
 * Typed, cached access to per-competition settings stored in competition_settings.
 */
class CompetitionSettings
{
    /** Default values and their types. Keys not listed here are rejected. */
    public const DEFAULTS = [
        'vote_mode' => VoteMode::PerCompetition->value,
        'otp_required' => true,
        'email_required' => true,
        'captcha_enabled' => false,
        'number_captcha_enabled' => true,
        'leaderboard_public' => true,
        'show_vote_counts' => true,
        'leaderboard_refresh_seconds' => 15,
        'closed_message' => 'Voting is currently closed. Thank you for your interest in ABG MEDIA CUP.',
        'paused_message' => 'Voting is temporarily paused. Please check back shortly.',
        'not_started_message' => 'Voting has not started yet. Please come back when voting opens.',
        'success_message' => 'Thank you! Your vote has been recorded successfully.',
        'terms_and_conditions' => "1. Each verified mobile number may vote according to the published voting rules.\n2. A valid mobile number and the security check (plus SMS verification, when enabled) are required.\n3. Votes found to be fraudulent or automated will be invalidated.\n4. The organisers' decision on vote validity is final.\n5. Personal information is used only to verify and administer votes.",
        'voting_rules' => "• Select your favourite media organisation and press Vote.\n• Enter your full name, mobile number and email address.\n• Complete the security check by typing the number shown in the image.\n• Each mobile number can cast one vote in the competition.\n• Votes are counted only after they are validated by our servers.",
    ];

    public function all(Competition $competition): array
    {
        // Only stored values are cached; defaults are merged on read so that settings
        // added in a new release are available immediately, even with a warm cache.
        $stored = Cache::remember($this->cacheKey($competition), now()->addMinutes(10), fn () => CompetitionSetting::query()
            ->where('competition_id', $competition->id)
            ->pluck('value', 'key')
            ->all());

        return array_merge(self::DEFAULTS, array_intersect_key((array) $stored, self::DEFAULTS));
    }

    public function get(Competition $competition, string $key): mixed
    {
        return $this->all($competition)[$key] ?? self::DEFAULTS[$key] ?? null;
    }

    public function voteMode(Competition $competition): VoteMode
    {
        return VoteMode::tryFrom((string) $this->get($competition, 'vote_mode')) ?? VoteMode::PerCompetition;
    }

    /** @return array{old: array, new: array} changed values only */
    public function update(Competition $competition, array $values): array
    {
        $current = $this->all($competition);
        $old = [];
        $new = [];

        foreach (array_intersect_key($values, self::DEFAULTS) as $key => $value) {
            if ($current[$key] === $value) {
                continue;
            }
            CompetitionSetting::query()->updateOrCreate(
                ['competition_id' => $competition->id, 'key' => $key],
                ['value' => $value]
            );
            $old[$key] = $current[$key];
            $new[$key] = $value;
        }

        $this->flush($competition);

        return ['old' => $old, 'new' => $new];
    }

    public function flush(Competition $competition): void
    {
        Cache::forget($this->cacheKey($competition));
    }

    private function cacheKey(Competition $competition): string
    {
        return "competition:{$competition->id}:settings:v2";
    }
}
