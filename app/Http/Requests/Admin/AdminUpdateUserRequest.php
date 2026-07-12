<?php

namespace App\Http\Requests\Admin;

use App\Enums\UserRole;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Enum;
use Illuminate\Validation\Rules\Password;
use OpenApi\Attributes as OA;

#[OA\Schema(
    schema: 'AdminUpdateUserRequest',
    title: 'Admin Update User Request',
    description: 'Admin user update form data (Admin only)',
    properties: [
        new OA\Property(property: 'name', type: 'string', maxLength: 255, nullable: true, example: 'John Doe Updated'),
        new OA\Property(property: 'email', type: 'string', format: 'email', maxLength: 255, nullable: true, example: 'john.updated@example.com'),
        new OA\Property(property: 'role', type: 'string', enum: ['job_seeker', 'company', 'admin'], nullable: true, example: 'job_seeker'),
        new OA\Property(property: 'is_active', type: 'boolean', nullable: true, example: true),
        new OA\Property(property: 'phone', type: 'string', maxLength: 20, nullable: true, example: '+628123456789'),
        new OA\Property(property: 'password', type: 'string', format: 'password', minLength: 8, nullable: true, example: 'NewSecurePass123!'),
    ],
    type: 'object'
)]
class AdminUpdateUserRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->isAdmin();
    }

    public function rules(): array
    {
        $userId = $this->route('user')?->id;

        return [
            'name'      => ['sometimes', 'string', 'max:255'],
            'email'     => ['sometimes', 'email', 'max:255', 'unique:users,email,' . $userId],
            'role'      => ['sometimes', new Enum(UserRole::class)],
            'is_active' => ['sometimes', 'boolean'],
            'phone'     => ['nullable', 'string', 'max:20'],
            'password'  => ['sometimes', 'nullable', Password::min(8)->mixedCase()->numbers()],
        ];
    }
}