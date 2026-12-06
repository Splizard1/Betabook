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
        return [
            'name' => ['required', 'string', 'max:255'],
            'city' => ['required', 'string', 'max:255'],
            'address' => ['required', 'string', 'max:255'],
            'website' => ['required', 'url:http,https', 'max:255'],
            'postcode' => ['required', 'string', 'max:20'],
            'reason' => ['nullable', 'string', 'max:2000'],
            'owner_id' => ['missing'],
        ];
    }
}
