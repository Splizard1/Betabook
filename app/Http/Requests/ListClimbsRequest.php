<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ListClimbsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'gym_id' => ['nullable', 'integer', 'min:1'],
            'grade' => ['nullable', 'string', 'max:20'],
            'grade_system' => ['nullable', 'string', 'max:30'],
            'colour' => ['nullable', 'string', 'max:50'],
            'status' => ['nullable', Rule::in(['active', 'retired', 'all'])],
        ];
    }
}
