<?php

namespace App\Http\Requests;

use App\Models\Ascent;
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
            'sent' => ['sometimes', 'boolean'],
            'attempts' => ['nullable', 'integer', 'min:1', 'max:'.Ascent::MAX_ATTEMPTS],
            'notes' => ['nullable', 'string', 'max:5000'],
        ];
    }
}
