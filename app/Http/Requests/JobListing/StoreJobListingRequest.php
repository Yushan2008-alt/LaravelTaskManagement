<?php

namespace App\Http\Requests\JobListing;

use App\Enums\ExperienceLevel;
use App\Enums\JobType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Enum;
use OpenApi\Attributes as OA;

#[OA\Schema(
    schema: 'StoreJobListingRequest',
    title: 'Create Job Listing Request',
    description: 'Job listing creation form data',
    required: ['title', 'description', 'category_id', 'job_type', 'experience_level'],
    properties: [
        new OA\Property(property: 'title', type: 'string', maxLength: 255, example: 'Senior PHP Developer'),
        new OA\Property(property: 'description', type: 'string', minLength: 50, example: 'We are looking for a senior PHP developer...'),
        new OA\Property(property: 'requirements', type: 'string', nullable: true, example: '5+ years PHP, Laravel, MySQL...'),
        new OA\Property(property: 'responsibilities', type: 'string', nullable: true, example: 'Develop and maintain web applications...'),
        new OA\Property(property: 'benefits', type: 'string', nullable: true, example: 'Health insurance, remote work, flexible hours...'),
        new OA\Property(property: 'category_id', type: 'integer', example: 1),
        new OA\Property(property: 'job_type', type: 'string', enum: ['full_time', 'part_time', 'contract', 'freelance', 'internship', 'remote'], example: 'full_time'),
        new OA\Property(property: 'experience_level', type: 'string', enum: ['entry', 'junior', 'mid', 'senior', 'lead', 'executive'], example: 'senior'),
        new OA\Property(property: 'location', type: 'string', maxLength: 255, nullable: true, example: 'Jl. Sudirman No. 123'),
        new OA\Property(property: 'city', type: 'string', maxLength: 100, nullable: true, example: 'Jakarta'),
        new OA\Property(property: 'country', type: 'string', maxLength: 100, nullable: true, example: 'Indonesia'),
        new OA\Property(property: 'is_remote', type: 'boolean', nullable: true, example: false),
        new OA\Property(property: 'salary_min', type: 'integer', minimum: 0, nullable: true, example: 15000000),
        new OA\Property(property: 'salary_max', type: 'integer', minimum: 0, nullable: true, example: 25000000),
        new OA\Property(property: 'salary_currency', type: 'string', maxLength: 10, nullable: true, example: 'IDR'),
        new OA\Property(property: 'salary_period', type: 'string', enum: ['hourly', 'daily', 'weekly', 'monthly', 'yearly'], nullable: true, example: 'monthly'),
        new OA\Property(property: 'is_salary_visible', type: 'boolean', nullable: true, example: true),
        new OA\Property(property: 'deadline_at', type: 'string', format: 'date', nullable: true, example: '2024-12-31'),
        new OA\Property(property: 'is_featured', type: 'boolean', nullable: true, example: false),
        new OA\Property(property: 'is_urgent', type: 'boolean', nullable: true, example: false),
        new OA\Property(property: 'tags', type: 'array', items: new OA\Items(type: 'string', maxLength: 50), nullable: true, example: ['php', 'laravel', 'api']),
    ],
    type: 'object'
)]
class StoreJobListingRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->isCompany() && ! $this->user()->isSuspended();
    }

public function rules(): array
    {
        $isAdmin = $this->user()->isAdmin();

        return [
            'title'              => ['required', 'string', 'max:255'],
            'description'        => ['required', 'string', 'min:50'],
            'requirements'       => ['nullable', 'string'],
            'responsibilities'   => ['nullable', 'string'],
            'benefits'           => ['nullable', 'string'],
            'category_id'        => ['required', 'integer', 'exists:categories,id'],
            'job_type'           => ['required', new Enum(JobType::class)],
            'experience_level'   => ['required', new Enum(ExperienceLevel::class)],
            'location'           => ['nullable', 'string', 'max:255'],
            'city'               => ['nullable', 'string', 'max:100'],
            'country'            => ['nullable', 'string', 'max:100'],
            'is_remote'          => ['boolean'],
            'salary_min'         => ['nullable', 'integer', 'min:0'],
            'salary_max'         => ['nullable', 'integer', 'min:0', 'gte:salary_min'],
            'salary_currency'    => ['nullable', 'string', 'max:10'],
            'salary_period'      => ['nullable', 'string', 'in:hourly,daily,weekly,monthly,yearly'],
            'is_salary_visible'  => ['boolean'],
            'deadline_at'        => ['nullable', 'date', 'after:today'],
            'is_featured'        => $isAdmin ? ['boolean'] : ['prohibited'],
            'is_urgent'          => $isAdmin ? ['boolean'] : ['prohibited'],
            'tags'               => ['nullable', 'array'],
            'tags.*'             => ['string', 'max:50'],
        ];
    }
}