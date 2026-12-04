<?php

namespace App\Http\Requests;

use App\Models\Gym;
use Illuminate\Foundation\Http\FormRequest;

class StoreGymRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', Gym::class) ?? false;
    }

    public function rules(): array
    {
        $rules = [
            'name' => ['required', 'string', 'max:255'],
            'city' => ['required', 'string', 'max:255'],
            'address' => ['nullable', 'string', 'max:255'],
            'website' => ['nullable', 'url:http,https', 'max:255'],
        ];

        if ($this->user()->role?->name === 'admin') {
            $rules['owner_id'] = ['sometimes', 'nullable', 'integer', 'exists:users,id'];
        }

        return $rules;
    }
}
