<?php

namespace App\Http\Requests\Auth;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Password;
use OpenApi\Attributes as OA;

#[OA\Schema(
    schema: 'StoreCompanyRequest',
    title: 'Company Registration Request',
    description: 'Employer company registration form data',
    required: ['name', 'email', 'password', 'password_confirmation', 'company_name'],
    properties: [
        new OA\Property(property: 'name', type: 'string', maxLength: 255, example: 'John Doe'),
        new OA\Property(property: 'email', type: 'string', format: 'email', maxLength: 255, example: 'john@company.com'),
        new OA\Property(property: 'password', type: 'string', format: 'password', minLength: 10, example: 'SecurePass123!'),
        new OA\Property(property: 'password_confirmation', type: 'string', format: 'password', example: 'SecurePass123!'),
        new OA\Property(property: 'phone', type: 'string', maxLength: 20, nullable: true, example: '+628123456789'),
        new OA\Property(property: 'company_name', type: 'string', maxLength: 255, example: 'TechCorp Indonesia'),
        new OA\Property(property: 'website', type: 'string', format: 'uri', maxLength: 255, nullable: true, example: 'https://techcorp.example.com'),
    ],
    type: 'object'
)]
class StoreCompanyRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'name'           => ['required', 'string', 'max:255'],
            'email'          => ['required', 'email', 'max:255', 'unique:users,email'],
            'password'       => [
                'required',
                'confirmed',
                Password::min(10)
                    ->mixedCase()
                    ->numbers()
                    ->symbols()
                    ->uncompromised(),
            ],
            'phone'          => ['nullable', 'string', 'max:20'],
            'company_name'   => ['required', 'string', 'max:255'],
            'website'        => ['nullable', 'url', 'max:255'],
        ];
    }

    public function messages(): array
    {
        return [
            'password.uncompromised' => 'This password has appeared in a data breach. Please choose a different password.',
        ];
    }
}