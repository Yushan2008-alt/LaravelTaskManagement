<?php

namespace App\Http\Requests\Company;

use Illuminate\Foundation\Http\FormRequest;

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