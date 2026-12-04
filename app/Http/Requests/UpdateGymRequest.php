<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UpdateGymRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('update', $this->route('gym')) ?? false;
    }

    public function rules(): array
    {
        $rules = [
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'city' => ['sometimes', 'required', 'string', 'max:255'],
            'address' => ['sometimes', 'nullable', 'string', 'max:255'],
            'website' => ['sometimes', 'nullable', 'url:http,https', 'max:255'],
        ];

        if ($this->user()->role?->name === 'admin') {
            $rules['owner_id'] = ['sometimes', 'nullable', 'integer', 'exists:users,id'];
        }

        return $rules;
    }
}
