<?php

namespace App\Http\Requests\Admin;

use App\Http\Requests\Admin\Concerns\ValidatesCardColors;
use App\Services\Wallet\CardDesign;
use App\Support\Branding\ThemePresets;
use App\Support\Locale;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class UpdateBrandingRequest extends FormRequest
{
    use ValidatesCardColors;

    public function authorize(): bool
    {
        return $this->user()->can('update', $this->user()->business());
    }

    public function rules(): array
    {
        // GD decodes uploads server-side; `mimes` alone would trust the extension, `image` would allow SVG.
        $image = ['nullable', 'file', 'max:2048', 'mimes:png,jpg,jpeg,webp', 'mimetypes:image/png,image/jpeg,image/webp'];

        return [
            'name' => ['required', 'string', 'max:120'],
            'theme_preset' => ['required', Rule::in([...ThemePresets::names(), 'custom'])],
            'background_color' => ['required', self::HEX],
            'foreground_color' => ['required', self::HEX],
            'label_color' => ['required', self::HEX],
            'stamp_icon' => ['required', Rule::in(CardDesign::ICONS)],
            'default_locale' => ['required', Rule::in(Locale::SUPPORTED)],
            'timezone' => ['required', 'timezone:all'],
            'contact_email' => ['nullable', 'email', 'max:190'],
            'contact_phone' => ['nullable', 'string', 'max:32'],
            'logo' => $image,
            'icon' => $image,
            'stamp_icon_file' => $image,
            'remove_logo' => ['sometimes', 'boolean'],
            'remove_icon' => ['sometimes', 'boolean'],
            'remove_stamp_icon' => ['sometimes', 'boolean'],
        ];
    }

    public function after(): array
    {
        return [fn (Validator $v) => $this->guardContrast($v, $this->input('background_color'), [
            'foreground_color' => $this->input('foreground_color'),
            'label_color' => $this->input('label_color'),
        ])];
    }

    public function attributes(): array
    {
        return [
            'foreground_color' => __('Text colour'),
            'label_color' => __('Label colour'),
            'background_color' => __('Background colour'),
            'stamp_icon_file' => __('Custom stamp'),
        ];
    }
}
