<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UpdateClimbRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('update', $this->route('climb')) ?? false;
    }

    public function rules(): array
    {
        return [
            'grade' => ['sometimes', 'required', 'string', 'max:20'],
            'grade_system' => ['sometimes', 'required', 'string', 'max:30'],
            'colour' => ['sometimes', 'nullable', 'string', 'max:50'],
            'retired' => ['sometimes', 'boolean'],
        ];
    }
}
