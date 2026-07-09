<?php

namespace App\Http\Requests\Profile;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Password;

class UpdateProfileRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'name'         => ['sometimes', 'string', 'max:255'],
            'phone'        => ['nullable', 'string', 'max:20'],
            'avatar'       => ['nullable', 'image', 'mimes:jpeg,png,jpg,webp', 'max:2048'],
            'current_password' => ['required_with:password', 'string'],
            'password'     => ['nullable', 'confirmed', Password::min(10)->mixedCase()->numbers()->symbols()->uncompromised()],
        ];
    }
}