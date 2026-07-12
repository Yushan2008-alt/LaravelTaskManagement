<?php

namespace App\Http\Requests\Company;

use Illuminate\Foundation\Http\FormRequest;
use OpenApi\Attributes as OA;

#[OA\Schema(
    schema: 'UpdateCompanyRequest',
    title: 'Update Company Request',
    description: 'Company profile update form data',
    properties: [
        new OA\Property(property: 'name', type: 'string', maxLength: 255, example: 'TechCorp Indonesia'),
        new OA\Property(property: 'description', type: 'string', maxLength: 5000, nullable: true, example: 'A leading technology company...'),
        new OA\Property(property: 'website', type: 'string', format: 'uri', maxLength: 255, nullable: true, example: 'https://techcorp.example.com'),
        new OA\Property(property: 'industry', type: 'string', maxLength: 100, nullable: true, example: 'Information Technology'),
        new OA\Property(property: 'company_size', type: 'string', enum: ['1-10', '11-50', '51-200', '201-500', '501-1000', '1000+'], nullable: true, example: '51-200'),
        new OA\Property(property: 'founded_year', type: 'integer', minimum: 1800, maximum: 2024, nullable: true, example: 2010),
        new OA\Property(property: 'location', type: 'string', maxLength: 255, nullable: true, example: 'Jl. Sudirman No. 123'),
        new OA\Property(property: 'city', type: 'string', maxLength: 100, nullable: true, example: 'Jakarta'),
        new OA\Property(property: 'country', type: 'string', maxLength: 100, nullable: true, example: 'Indonesia'),
        new OA\Property(property: 'email', type: 'string', format: 'email', maxLength: 255, nullable: true, example: 'hr@techcorp.example.com'),
        new OA\Property(property: 'phone', type: 'string', maxLength: 20, nullable: true, example: '+62215551234'),
        new OA\Property(property: 'logo', type: 'string', format: 'binary', nullable: true, description: 'Image file (jpeg, png, jpg, webp) max 2MB'),
    ],
    type: 'object'
)]
class UpdateCompanyRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // handled by policy
    }

    public function rules(): array
    {
        $companyId = $this->route('company')?->id;

        return [
            'name'          => ['sometimes', 'string', 'max:255', 'unique:companies,name,' . $companyId],
            'description'   => ['nullable', 'string', 'max:5000'],
            'website'       => ['nullable', 'url', 'max:255'],
            'industry'      => ['nullable', 'string', 'max:100'],
            'company_size'  => ['nullable', 'string', 'in:1-10,11-50,51-200,201-500,501-1000,1000+'],
            'founded_year'  => ['nullable', 'integer', 'min:1800', 'max:' . date('Y')],
            'location'      => ['nullable', 'string', 'max:255'],
            'city'          => ['nullable', 'string', 'max:100'],
            'country'       => ['nullable', 'string', 'max:100'],
            'email'         => ['nullable', 'email', 'max:255'],
            'phone'         => ['nullable', 'string', 'max:20'],
            'logo'          => ['nullable', 'image', 'mimes:jpeg,png,jpg,webp', 'max:2048'],
        ];
    }
}