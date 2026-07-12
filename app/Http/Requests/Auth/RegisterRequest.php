<?php

namespace App\Http\Requests\Auth;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Password;
use OpenApi\Attributes as OA;

#[OA\Schema(
    schema: 'RegisterRequest',
    title: 'Generic Registration Request',
    description: 'Generic user registration form data',
    required: ['name', 'email', 'password', 'password_confirmation'],
    properties: [
        new OA\Property(property: 'name', type: 'string', maxLength: 255, example: 'John Doe'),
        new OA\Property(property: 'email', type: 'string', format: 'email', maxLength: 255, example: 'john@example.com'),
        new OA\Property(property: 'password', type: 'string', format: 'password', minLength: 10, example: 'SecurePass123!'),
        new OA\Property(property: 'password_confirmation', type: 'string', format: 'password', example: 'SecurePass123!'),
        new OA\Property(property: 'phone', type: 'string', maxLength: 20, nullable: true, example: '+628123456789'),
    ],
    type: 'object'
)]
class RegisterRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'name'     => ['required', 'string', 'max:255'],
            'email'    => ['required', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'confirmed', Password::min(10)->mixedCase()->numbers()->symbols()->uncompromised()],
            'phone'    => ['nullable', 'string', 'max:20'],
        ];
    }
}
