<?php

namespace App\Http\Requests\Admin;

use App\Enums\CardStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateCardStatusRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('update', $this->route('card'));
    }

    public function rules(): array
    {
        // Expired is set by the system only.
        return ['status' => ['required', Rule::in([CardStatus::Active->value, CardStatus::Suspended->value])]];
    }
}
