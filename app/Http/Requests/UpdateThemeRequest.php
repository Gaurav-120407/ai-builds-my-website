<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UpdateThemeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $hex = 'regex:/^#([0-9a-fA-F]{3}|[0-9a-fA-F]{6})$/';

        return [
            'preset' => ['required', 'in:luxury,modern,warm,bold,classic'],
            'layout_style' => ['nullable', 'in:bento_tech,menu_atelier,catalog_grid,editorial_split,bold_studio'],
            'font_pairing' => ['nullable', 'in:geometric,warm_serif,editorial,modern,bold_display'],
            'primary_color' => ['required', 'string', $hex],
            'accent_color' => ['required', 'string', $hex],
            'secondary_color' => ['nullable', 'string', $hex],
            'surface_color' => ['nullable', 'string', $hex],
            'surface_alt_color' => ['nullable', 'string', $hex],
            'card_color' => ['nullable', 'string', $hex],
            'text_color' => ['nullable', 'string', $hex],
            'muted_color' => ['nullable', 'string', $hex],
        ];
    }
}
