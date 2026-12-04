<?php

namespace App\Http\Requests\Admin\Concerns;

use App\Support\Branding\Contrast;
use Illuminate\Validation\Validator;

/**
 * Contrast guard for card colours (spec §10.1): foreground and label must reach 4.5:1 on the
 * background. On failure the error bag also carries `suggested_foreground` / `suggested_label`
 * with the nearest compliant colour, which the editor offers as a one-click fix.
 */
trait ValidatesCardColors
{
    public const MIN_CONTRAST = 4.5;

    public const HEX = 'regex:/^#[0-9A-Fa-f]{6}$/';

    protected function guardContrast(Validator $validator, ?string $background, array $colors): void
    {
        if (! $this->isHex($background) || $validator->errors()->hasAny(array_keys($colors))) {
            return;
        }

        foreach ($colors as $field => $value) {
            if (! $this->isHex($value)) {
                continue;
            }
            $ratio = Contrast::ratio($value, $background);
            if ($ratio < self::MIN_CONTRAST) {
                $suggestion = Contrast::nearestCompliant($value, $background, self::MIN_CONTRAST);
                $short = str_replace('_color', '', $field);
                $validator->errors()->add($field, __('Contrast is :ratio:1, below the 4.5:1 needed to read it on the card. Try :suggestion.', [
                    'ratio' => number_format($ratio, 1),
                    'suggestion' => $suggestion,
                ]));
                $validator->errors()->add("suggested_{$short}", $suggestion);
            }
        }
    }

    private function isHex(?string $value): bool
    {
        return is_string($value) && preg_match('/^#[0-9A-Fa-f]{6}$/', $value) === 1;
    }
}
