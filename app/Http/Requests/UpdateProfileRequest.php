<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateProfileRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            'bio' => ['sometimes', 'nullable', 'string', 'max:1000'],
            'climbing_grade' => ['sometimes', 'nullable', 'string', 'max:20'],
            'climbing_since' => ['sometimes', 'nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
            'main_gym_id' => ['sometimes', 'nullable', 'integer', 'exists:gyms,id'],
            'avatar' => [
                Rule::prohibitedIf(fn (): bool => $this->boolean('remove_avatar')),
                'nullable',
                'image',
                'mimes:jpg,jpeg,png,webp',
                'max:2048',
            ],
            'remove_avatar' => ['sometimes', 'boolean'],
        ];
    }
}
