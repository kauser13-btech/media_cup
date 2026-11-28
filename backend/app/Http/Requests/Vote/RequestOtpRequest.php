<?php

namespace App\Http\Requests\Vote;

use App\Models\Competition;
use App\Services\Settings\CompetitionSettings;
use App\Support\PhoneNumber;
use Illuminate\Foundation\Http\FormRequest;

class RequestOtpRequest extends FormRequest
{
    private ?Competition $competitionModel = null;

    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'name' => is_string($this->name) ? trim(preg_replace('/\s+/', ' ', $this->name)) : $this->name,
            'email' => is_string($this->email) ? strtolower(trim($this->email)) : $this->email,
            'phone_e164' => PhoneNumber::normalize(is_string($this->phone) ? $this->phone : null),
        ]);
    }

    public function competition(): ?Competition
    {
        return $this->competitionModel ??= Competition::query()->where('slug', (string) $this->input('competition'))->first();
    }

    public function rules(): array
    {
        $competition = $this->competition();
        $settings = app(CompetitionSettings::class);
        $emailRequired = $competition ? (bool) $settings->get($competition, 'email_required') : true;
        $numberCaptcha = $competition ? (bool) $settings->get($competition, 'number_captcha_enabled') : false;
        $captchaLength = (int) config('voting.number_captcha.length', 4);

        return [
            'competition' => ['required', 'string', 'exists:competitions,slug'],
            'participant' => ['required', 'string', 'max:255'],
            'name' => ['required', 'string', 'min:2', 'max:120', 'regex:/^[\pL\pM\s.\'-]+$/u'],
            'phone' => ['required', 'string', 'max:20'],
            'phone_e164' => ['required'],
            'email' => [$emailRequired ? 'required' : 'nullable', 'string', 'email:rfc', 'max:190'],
            'terms_accepted' => ['accepted'],
            'captcha_token' => ['nullable', 'string', 'max:2048'],
            'captcha_id' => [$numberCaptcha ? 'required' : 'nullable', 'uuid'],
            'captcha_answer' => [$numberCaptcha ? 'required' : 'nullable', 'string', "regex:/^\\d{{$captchaLength}}$/"],
        ];
    }

    public function messages(): array
    {
        return [
            'phone_e164.required' => 'Please enter a valid Bangladeshi mobile number (e.g. 01712345678).',
            'name.regex' => 'Please enter your full name using letters only.',
            'terms_accepted.accepted' => 'You must accept the terms and conditions to vote.',
            'captcha_answer.required' => 'Please type the number shown in the image.',
            'captcha_answer.regex' => 'Please type the number shown in the image.',
            'captcha_id.required' => 'Please load the security check and try again.',
        ];
    }
}
