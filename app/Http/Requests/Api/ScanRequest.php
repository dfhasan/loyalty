<?php

namespace App\Http\Requests\Api;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Shared by lookup / stamp / redeem. The token is validated loosely here on purpose:
 * malformed tokens must surface as `invalid_card` (counted by the failure limiter), not as 422.
 */
class ScanRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // `can:scan` middleware guards the route
    }

    public function rules(): array
    {
        $mutating = ! $this->routeIs('*.lookup');

        return [
            'qr_token' => ['required', 'string', 'max:2048'],
            'idempotency_key' => $mutating ? ['required', 'uuid'] : ['prohibited'],
            'program_item_id' => ['nullable', 'integer'],
            'reward_id' => ['nullable', 'integer'],
        ];
    }

    public function employee(): \App\Models\Employee
    {
        return $this->user()->employee;
    }
}
