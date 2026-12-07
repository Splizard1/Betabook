<?php

namespace App\Http\Requests;

use App\Models\Ascent;
use Illuminate\Foundation\Http\FormRequest;

class UpdateAscentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('update', $this->route('ascent')) ?? false;
    }

    public function rules(): array
    {
        return [
            'climb_id' => ['sometimes', 'required', 'integer', 'exists:climbs,id'],
            'completed_on' => ['sometimes', 'required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'sent' => ['sometimes', 'boolean'],
            'attempts' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:'.Ascent::MAX_ATTEMPTS],
            'notes' => ['sometimes', 'nullable', 'string', 'max:5000'],
        ];
    }
}
