<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class StoreProjectRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'business_name' => ['nullable', 'string', 'max:180'],
            'city' => ['nullable', 'string', 'max:120'],
            'google_business_url' => ['nullable', 'string', 'max:1000'],
            'social_links_text' => ['nullable', 'string', 'max:3000'],
            'notes' => ['nullable', 'string', 'max:5000'],
            'attachments' => ['nullable', 'array'],
            'attachments.*' => ['nullable', 'file', 'max:10240', 'mimes:jpg,jpeg,png,webp,gif,pdf,txt,csv,tsv,md,json,docx,xlsx,xml,rtf'],
            'documents.*' => ['nullable', 'file', 'max:10240', 'mimes:jpg,jpeg,png,webp,gif,pdf,txt,csv,tsv,md,json,docx,xlsx,xml,rtf'],
            'photos.*' => ['nullable', 'file', 'max:10240', 'mimes:jpg,jpeg,png,webp,gif'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $businessName = trim((string) $this->input('business_name', ''));
            $googleUrl = trim((string) $this->input('google_business_url', ''));
            $socialRaw = trim((string) $this->input('social_links_text', ''));
            $notes = trim((string) $this->input('notes', ''));
            $hasFiles = ! empty($this->file('attachments'))
                || ! empty($this->file('documents'))
                || ! empty($this->file('photos'));

            if ($businessName === '' && $googleUrl === '' && $socialRaw === '' && $notes === '' && ! $hasFiles) {
                $validator->errors()->add(
                    'business_name',
                    'Please share at least a business name, link, note, or file to get started.'
                );
            }
        });
    }
}
