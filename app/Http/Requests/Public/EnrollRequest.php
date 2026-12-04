<?php

namespace App\Http\Requests\Public;

use App\Support\Locale;
use App\Support\PhoneNumber;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class EnrollRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** A filled honeypot means a bot: the controller fakes success without touching the database. */
    public function isBot(): bool
    {
        return trim((string) $this->input('website')) !== '';
    }

    public function rules(): array
    {
        if ($this->isBot()) {
            return [];
        }

        return [
            'name' => ['required', 'string', 'max:120'],
            'phone' => ['nullable', 'string', 'max:32'],
            'email' => ['nullable', 'email', 'max:190'],
            'locale' => ['nullable', 'string', Rule::in(Locale::SUPPORTED)],
            'marketing_consent' => ['nullable', 'boolean'],
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator) {
                if ($this->isBot() || $validator->errors()->isNotEmpty()) {
                    return;
                }
                $phone = trim((string) $this->input('phone'));
                $email = trim((string) $this->input('email'));

                if ($phone === '' && $email === '') {
                    $validator->errors()->add('phone', __('Enter a valid phone number or email address.'));
                } elseif ($phone !== '' && PhoneNumber::normalize($phone) === null) {
                    $validator->errors()->add('phone', __('Enter a valid phone number.'));
                }
            },
        ];
    }
}
