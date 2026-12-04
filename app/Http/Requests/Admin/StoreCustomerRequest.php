<?php

namespace App\Http\Requests\Admin;

use App\Models\Customer;
use App\Models\LoyaltyProgram;
use App\Support\Locale;
use App\Support\PhoneNumber;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreCustomerRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('create', Customer::class);
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:120'],
            'email' => ['nullable', 'required_without:phone', 'email', 'max:190'],
            'phone' => ['nullable', 'required_without:email', 'string', 'max:32', self::validPhone()],
            'locale' => ['nullable', Rule::in(Locale::SUPPORTED)],
            'marketing_consent' => ['sometimes', 'boolean'],
            'program_id' => ['nullable', 'integer', self::ownProgram()],
        ];
    }

    public function attributes(): array
    {
        return ['program_id' => __('program')];
    }

    public function program(): ?LoyaltyProgram
    {
        return $this->filled('program_id') ? LoyaltyProgram::findOrFail($this->integer('program_id')) : null;
    }

    public static function validPhone(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) {
            if (filled($value) && PhoneNumber::normalize((string) $value) === null) {
                $fail(__('Enter a valid phone number.'));
            }
        };
    }

    /** Scoped lookup: a program id from another business does not exist. */
    public static function ownProgram(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) {
            if (! LoyaltyProgram::query()->whereKey($value)->exists()) {
                $fail(__('Choose one of your programs.'));
            }
        };
    }
}
