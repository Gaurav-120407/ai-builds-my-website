<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UpdateSectionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'title' => ['nullable', 'string', 'max:255'],
            'is_visible' => ['nullable', 'boolean'],
            'badge' => ['nullable', 'string', 'max:180'],
            'headline' => ['nullable', 'string', 'max:500'],
            'subheadline' => ['nullable', 'string', 'max:2000'],
            'cta_text' => ['nullable', 'string', 'max:120'],
            'cover_photo_id' => ['nullable', 'integer'],
            'heading' => ['nullable', 'string', 'max:255'],
            'story' => ['nullable', 'string', 'max:5000'],
            'highlights_text' => ['nullable', 'string', 'max:2000'],
            'subtitle' => ['nullable', 'string', 'max:500'],
            'item_name' => ['nullable', 'array'],
            'item_name.*' => ['nullable', 'string', 'max:255'],
            'item_description' => ['nullable', 'array'],
            'item_description.*' => ['nullable', 'string', 'max:1000'],
            'item_price' => ['nullable', 'array'],
            'item_price.*' => ['nullable', 'string', 'max:100'],
            'photo_ids' => ['nullable', 'array'],
            'photo_ids.*' => ['nullable', 'integer'],
            'phone' => ['nullable', 'string', 'max:80'],
            'email' => ['nullable', 'string', 'max:180'],
            'address' => ['nullable', 'string', 'max:300'],
            'city' => ['nullable', 'string', 'max:120'],
            'hours' => ['nullable', 'string', 'max:500'],
            'website' => ['nullable', 'string', 'max:300'],
            'google_business_url' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
