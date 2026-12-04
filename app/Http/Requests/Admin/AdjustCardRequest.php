<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

class AdjustCardRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('update', $this->route('card'));
    }

    public function rules(): array
    {
        return [
            'quantity' => ['required', 'integer', 'between:-50,50', 'not_in:0'],
            'note' => ['required', 'string', 'min:3', 'max:500'],
        ];
    }

    public function messages(): array
    {
        return ['note.required' => __('Add a short note saying why. It is kept in the audit log.')];
    }
}
