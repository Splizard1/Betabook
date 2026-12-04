<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreAscentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            'completed_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'attempts' => ['nullable', 'integer', 'min:1', 'max:4294967295'],
            'notes' => ['nullable', 'string', 'max:5000'],
        ];
    }
}
