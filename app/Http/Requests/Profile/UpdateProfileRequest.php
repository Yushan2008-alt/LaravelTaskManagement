<?php

namespace App\Http\Requests\Profile;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Password;
use OpenApi\Attributes as OA;

#[OA\Schema(
    schema: 'UpdateProfileRequest',
    title: 'Update Profile Request',
    description: 'User profile update form data',
    properties: [
        new OA\Property(property: 'name', type: 'string', maxLength: 255, nullable: true, example: 'John Doe Updated'),
        new OA\Property(property: 'phone', type: 'string', maxLength: 20, nullable: true, example: '+628123456789'),
        new OA\Property(property: 'avatar', type: 'string', format: 'binary', nullable: true, description: 'Avatar image (jpeg, png, jpg, webp) max 2MB'),
        new OA\Property(property: 'current_password', type: 'string', format: 'password', nullable: true, example: 'CurrentPass123!', description: 'Required when changing password'),
        new OA\Property(property: 'password', type: 'string', format: 'password', minLength: 10, nullable: true, example: 'NewSecurePass123!', description: 'New password (min 10 chars, mixed case, numbers, symbols)'),
        new OA\Property(property: 'password_confirmation', type: 'string', format: 'password', nullable: true, example: 'NewSecurePass123!'),
    ],
    type: 'object'
)]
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