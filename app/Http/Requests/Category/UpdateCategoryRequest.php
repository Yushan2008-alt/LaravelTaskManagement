<?php

namespace App\Http\Requests\Category;

use Illuminate\Foundation\Http\FormRequest;
use OpenApi\Attributes as OA;

#[OA\Schema(
    schema: 'UpdateCategoryRequest',
    title: 'Update Category Request',
    description: 'Job category update form data (Admin only)',
    properties: [
        new OA\Property(property: 'name', type: 'string', maxLength: 100, example: 'Software Development'),
        new OA\Property(property: 'description', type: 'string', maxLength: 1000, nullable: true, example: 'Software development and engineering roles'),
        new OA\Property(property: 'icon', type: 'string', maxLength: 100, nullable: true, example: 'code'),
        new OA\Property(property: 'is_active', type: 'boolean', nullable: true, example: true),
    ],
    type: 'object'
)]
class UpdateCategoryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->isAdmin();
    }

    public function rules(): array
    {
        $categoryId = $this->route('category')?->id;

        return [
            'name'        => ['sometimes', 'string', 'max:100', 'unique:categories,name,' . $categoryId],
            'description' => ['nullable', 'string', 'max:1000'],
            'icon'        => ['nullable', 'string', 'max:100'],
            'is_active'   => ['boolean'],
        ];
    }
}