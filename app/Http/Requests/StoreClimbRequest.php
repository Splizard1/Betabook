<?php

namespace App\Http\Requests;

use App\Models\Climb;
use Illuminate\Foundation\Http\FormRequest;

class StoreClimbRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', [Climb::class, $this->route('gym')]) ?? false;
    }

    public function rules(): array
    {
        return [
            'grade' => ['required', 'string', 'max:20'],
            'grade_system' => ['required', 'string', 'max:30'],
            'colour' => ['nullable', 'string', 'max:50'],
        ];
    }
}
