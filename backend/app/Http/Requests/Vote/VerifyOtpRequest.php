<?php

namespace App\Http\Requests\Vote;

use Illuminate\Foundation\Http\FormRequest;

class VerifyOtpRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->otp)) {
            $this->merge(['otp' => preg_replace('/\s+/', '', $this->otp)]);
        }
    }

    public function rules(): array
    {
        return [
            'verification_id' => ['required', 'uuid'],
            'otp' => ['required', 'string', 'regex:/^\d{4,8}$/'],
        ];
    }
}
