<?php

namespace App\Http\Requests\Category;

use Illuminate\Foundation\Http\FormRequest;
use OpenApi\Attributes as OA;

#[OA\Schema(
    schema: 'StoreCategoryRequest',
    title: 'Create Category Request',
    description: 'Job category creation form data (Admin only)',
    required: ['name'],
    properties: [
        new OA\Property(property: 'name', type: 'string', maxLength: 100, example: 'Software Development'),
        new OA\Property(property: 'description', type: 'string', maxLength: 1000, nullable: true, example: 'Software development and engineering roles'),
        new OA\Property(property: 'icon', type: 'string', maxLength: 100, nullable: true, example: 'code'),
        new OA\Property(property: 'is_active', type: 'boolean', nullable: true, example: true),
    ],
    type: 'object'
)]
class StoreCategoryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->isAdmin();
    }

    public function rules(): array
    {
        return [
            'name'        => ['required', 'string', 'max:100', 'unique:categories,name'],
            'description' => ['nullable', 'string', 'max:1000'],
            'icon'        => ['nullable', 'string', 'max:100'],
            'is_active'   => ['boolean'],
        ];
    }
}