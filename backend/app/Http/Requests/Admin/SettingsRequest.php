<?php

namespace App\Http\Requests\Admin;

use App\Enums\CompetitionStatus;
use App\Enums\VoteMode;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        foreach (['voting_enabled', 'otp_required', 'email_required', 'captcha_enabled', 'number_captcha_enabled', 'leaderboard_public', 'show_vote_counts', 'remove_logo'] as $flag) {
            if ($this->has($flag)) {
                $this->merge([$flag => filter_var($this->input($flag), FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE)]);
            }
        }
        foreach (['starts_at', 'ends_at'] as $date) {
            if ($this->has($date) && $this->input($date) === '') {
                $this->merge([$date => null]);
            }
        }
    }

    public function rules(): array
    {
        return [
            // competition fields
            'name' => ['sometimes', 'string', 'min:3', 'max:150'],
            'tagline' => ['sometimes', 'nullable', 'string', 'max:255'],
            'description' => ['sometimes', 'nullable', 'string', 'max:5000'],
            'status' => ['sometimes', Rule::in(CompetitionStatus::values())],
            'voting_enabled' => ['sometimes', 'boolean'],
            'starts_at' => ['sometimes', 'nullable', 'date'],
            'ends_at' => ['sometimes', 'nullable', 'date', 'after:starts_at'],
            'logo' => ['sometimes', 'nullable', 'file', 'image', 'mimes:png,jpg,jpeg,webp', 'dimensions:max_width=4000,max_height=4000', 'max:2048'],
            'remove_logo' => ['sometimes', 'boolean'],
            // settings
            'vote_mode' => ['sometimes', Rule::in(VoteMode::values())],
            'otp_required' => ['sometimes', 'boolean'],
            'email_required' => ['sometimes', 'boolean'],
            'captcha_enabled' => ['sometimes', 'boolean'],
            'number_captcha_enabled' => ['sometimes', 'boolean'],
            'leaderboard_public' => ['sometimes', 'boolean'],
            'show_vote_counts' => ['sometimes', 'boolean'],
            'leaderboard_refresh_seconds' => ['sometimes', 'integer', 'min:5', 'max:3600'],
            'closed_message' => ['sometimes', 'string', 'max:1000'],
            'paused_message' => ['sometimes', 'string', 'max:1000'],
            'not_started_message' => ['sometimes', 'string', 'max:1000'],
            'success_message' => ['sometimes', 'string', 'max:1000'],
            'terms_and_conditions' => ['sometimes', 'string', 'max:20000'],
            'voting_rules' => ['sometimes', 'string', 'max:20000'],
        ];
    }
}
