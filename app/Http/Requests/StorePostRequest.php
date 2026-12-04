<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\Attributes\ErrorBag;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\File;

#[ErrorBag('post')]
class StorePostRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            'body' => ['required', 'string', 'max:5000'],
            'media' => ['nullable', File::types(['jpg', 'jpeg', 'png', 'webp', 'mp4', 'webm'])->max(51200)],
        ];
    }

    public function messages(): array
    {
        return [
            'body.required' => 'Add a caption, a question, or a little beta before posting.',
            'media.mimes' => 'Choose a JPG, PNG, WebP photo, or an MP4 or WebM video.',
            'media.max' => 'Your photo or video must be no larger than 50 MB.',
        ];
    }
}
