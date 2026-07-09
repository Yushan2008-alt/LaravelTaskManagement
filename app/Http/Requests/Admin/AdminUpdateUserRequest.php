<?php

namespace App\Http\Requests\Admin;

use App\Enums\UserRole;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Enum;
use Illuminate\Validation\Rules\Password;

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