<?php

namespace App\Services\Customers;

use App\Models\Business;
use App\Models\Customer;
use App\Support\Locale;
use App\Support\PhoneNumber;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * One customer per business per phone/email. Matches on normalized phone first, then
 * lowercased email; fills in missing contact details and restores soft-deleted matches.
 */
class CustomerRegistrar
{
    /**
     * @param  array{name: string, phone?: ?string, email?: ?string, locale?: ?string, marketing_consent?: bool}  $data
     * @param  bool  $completeContact  Fill a matched customer's missing phone/email. Public (unauthenticated)
     *                                 enrollment passes false so a stranger cannot attach their address to someone else.
     */
    public function findOrCreate(Business $business, array $data, bool $completeContact = true): Customer
    {
        $phone = PhoneNumber::normalize($data['phone'] ?? null);
        $email = isset($data['email']) && trim((string) $data['email']) !== '' ? Str::lower(trim($data['email'])) : null;

        if (! $phone && ! $email) {
            throw ValidationException::withMessages([
                'phone' => __('Enter a valid phone number or email address.'),
            ]);
        }

        $customer = $this->match($business, $phone, $email);

        if ($customer) {
            if ($customer->trashed()) {
                $customer->restore();
            }
            if ($completeContact) {
                $customer->fill(array_filter([
                    'phone' => $customer->phone ?: $phone,
                    'email' => $customer->email ?: $email,
                ]))->save();
            }

            return $customer;
        }

        try {
            return Customer::create([
                'business_id' => $business->id,
                'name' => trim($data['name']),
                'phone' => $phone,
                'email' => $email,
                'locale' => Locale::isSupported($data['locale'] ?? null) ? $data['locale'] : $business->default_locale,
                'marketing_consent' => (bool) ($data['marketing_consent'] ?? false),
            ]);
        } catch (UniqueConstraintViolationException) {
            return $this->match($business, $phone, $email);
        }
    }

    private function match(Business $business, ?string $phone, ?string $email): ?Customer
    {
        $query = fn () => Customer::withoutGlobalScope('business')->withTrashed()->where('business_id', $business->id);

        return ($phone ? $query()->where('phone', $phone)->first() : null)
            ?? ($email ? $query()->where('email', $email)->first() : null);
    }
}
