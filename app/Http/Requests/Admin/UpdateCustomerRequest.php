<?php

namespace App\Http\Requests\Admin;

use App\Models\Customer;
use App\Support\Locale;
use App\Support\PhoneNumber;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class UpdateCustomerRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('update', $this->route('customer'));
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:120'],
            'email' => ['nullable', 'required_without:phone', 'email', 'max:190'],
            'phone' => ['nullable', 'required_without:email', 'string', 'max:32', StoreCustomerRequest::validPhone()],
            'locale' => ['required', Rule::in(Locale::SUPPORTED)],
            'marketing_consent' => ['sometimes', 'boolean'],
        ];
    }

    /** One customer per phone and per email in a business; compare normalized values. */
    public function after(): array
    {
        return [function (Validator $v) {
            /** @var Customer $customer */
            $customer = $this->route('customer');
            $others = fn () => Customer::query()->withTrashed()->whereKeyNot($customer->id);

            $phone = PhoneNumber::normalize($this->input('phone'));
            if ($phone && $others()->where('phone', $phone)->exists()) {
                $v->errors()->add('phone', __('Another customer already uses this phone number.'));
            }
            $email = filled($this->input('email')) ? Str::lower(trim($this->input('email'))) : null;
            if ($email && $others()->where('email', $email)->exists()) {
                $v->errors()->add('email', __('Another customer already uses this email address.'));
            }
        }];
    }
}
