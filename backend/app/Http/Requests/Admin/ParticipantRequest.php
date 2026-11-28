<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ParticipantRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;   // route middleware enforces participants.manage
    }

    protected function prepareForValidation(): void
    {
        // multipart/form-data sends booleans as strings
        foreach (['is_active', 'voting_enabled', 'is_featured', 'remove_logo'] as $flag) {
            if ($this->has($flag)) {
                $this->merge([$flag => filter_var($this->input($flag), FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE)]);
            }
        }
    }

    public function rules(): array
    {
        $id = $this->route('participant');
        $creating = $this->isMethod('post') && ! $id;

        return [
            'name' => [$creating ? 'required' : 'sometimes', 'string', 'min:2', 'max:150'],
            'slug' => ['sometimes', 'nullable', 'string', 'max:160', 'alpha_dash', Rule::unique('participants', 'slug')->ignore($id)],
            'category_id' => [$creating ? 'required' : 'sometimes', 'integer', 'exists:participant_categories,id'],
            'description' => ['sometimes', 'nullable', 'string', 'max:5000'],
            'website_url' => ['sometimes', 'nullable', 'url:http,https', 'max:255'],
            'is_active' => ['sometimes', 'boolean'],
            'display_order' => ['sometimes', 'integer', 'min:0', 'max:100000'],
            'voting_enabled' => ['sometimes', 'boolean'],
            'is_featured' => ['sometimes', 'boolean'],
            'logo' => ['sometimes', 'nullable', 'file', 'image', 'mimes:png,jpg,jpeg,webp', 'dimensions:max_width=4000,max_height=4000', 'max:2048'],
            'remove_logo' => ['sometimes', 'boolean'],
        ];
    }
}
