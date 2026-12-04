<?php

namespace App\Http\Requests\Admin;

class UpdateProgramRequest extends StoreProgramRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('update', $this->route('program'));
    }

    public function rules(): array
    {
        $rules = parent::rules();
        // An existing program may already have passed its end date; only require a valid order.
        $rules['ends_at'] = ['nullable', 'date', 'after:starts_at'];

        return $rules;
    }
}
