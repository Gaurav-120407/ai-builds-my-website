<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class ConfirmClarifyRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'business_name' => ['required', 'string', 'max:180'],
            'tagline' => ['nullable', 'string', 'max:250'],
            'category' => ['nullable', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:4000'],
            'address' => ['nullable', 'string', 'max:300'],
            'city' => ['nullable', 'string', 'max:120'],
            'phone' => ['nullable', 'string', 'max:80'],
            'email' => ['nullable', 'email', 'max:180'],
            'website' => ['nullable', 'string', 'max:300'],
            'hours' => ['nullable', 'string', 'max:500'],
            'social_links_text' => ['nullable', 'string', 'max:3000'],
            'conflicts' => ['nullable', 'array'],
            'conflict_custom' => ['nullable', 'array'],
            'services_name' => ['nullable', 'array'],
            'services_description' => ['nullable', 'array'],
            'services_price' => ['nullable', 'array'],
            'highlights_text' => ['nullable', 'string', 'max:2000'],
        ];
    }
}
