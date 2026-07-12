<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use OpenApi\Attributes as OA;

#[OA\Schema(
    schema: 'JobListingResource',
    title: 'Job Listing Resource',
    description: 'Job listing resource representation',
    properties: [
        new OA\Property(property: 'id', type: 'integer', format: 'int64', example: 1),
        new OA\Property(property: 'title', type: 'string', example: 'Senior PHP Developer'),
        new OA\Property(property: 'slug', type: 'string', example: 'senior-php-developer-abc123'),
        new OA\Property(property: 'description', type: 'string', example: 'We are looking for a senior PHP developer...'),
        new OA\Property(property: 'requirements', type: 'string', nullable: true, example: '5+ years PHP experience...'),
        new OA\Property(property: 'responsibilities', type: 'string', nullable: true, example: 'Develop and maintain...'),
        new OA\Property(property: 'benefits', type: 'string', nullable: true, example: 'Health insurance, remote work...'),
        new OA\Property(property: 'job_type', type: 'string', enum: ['full_time', 'part_time', 'contract', 'freelance', 'internship', 'remote'], example: 'full_time'),
        new OA\Property(property: 'experience_level', type: 'string', enum: ['entry', 'junior', 'mid', 'senior', 'lead', 'executive'], example: 'senior'),
        new OA\Property(property: 'status', type: 'string', enum: ['draft', 'pending', 'published', 'closed', 'archived', 'rejected'], example: 'published'),
        new OA\Property(property: 'location', type: 'string', nullable: true, example: 'Jl. Sudirman No. 123'),
        new OA\Property(property: 'city', type: 'string', nullable: true, example: 'Jakarta'),
        new OA\Property(property: 'country', type: 'string', nullable: true, example: 'Indonesia'),
        new OA\Property(property: 'is_remote', type: 'boolean', example: false),
        new OA\Property(property: 'salary', type: 'object', nullable: true, properties: [
            new OA\Property(property: 'min', type: 'integer', example: 15000000),
            new OA\Property(property: 'max', type: 'integer', example: 25000000),
            new OA\Property(property: 'currency', type: 'string', example: 'IDR'),
            new OA\Property(property: 'period', type: 'string', example: 'monthly'),
        ]),
        new OA\Property(property: 'deadline_at', type: 'string', format: 'date', nullable: true, example: '2024-12-31'),
        new OA\Property(property: 'is_featured', type: 'boolean', example: false),
        new OA\Property(property: 'is_urgent', type: 'boolean', example: false),
        new OA\Property(property: 'tags', type: 'array', items: new OA\Items(type: 'string'), example: ['php', 'laravel', 'api']),
        new OA\Property(property: 'views_count', type: 'integer', example: 150),
        new OA\Property(property: 'applications_count', type: 'integer', example: 12),
        new OA\Property(property: 'published_at', type: 'string', format: 'date-time', nullable: true, example: '2024-01-15T10:30:00Z'),
        new OA\Property(property: 'created_at', type: 'string', format: 'date-time', example: '2024-01-10T08:00:00Z'),
        new OA\Property(property: 'updated_at', type: 'string', format: 'date-time', example: '2024-01-15T10:30:00Z'),
        new OA\Property(property: 'company', ref: '#/components/schemas/CompanyResource', nullable: true),
        new OA\Property(property: 'category', ref: '#/components/schemas/CategoryResource', nullable: true),
        new OA\Property(property: 'has_applied', type: 'boolean', nullable: true, example: false),
    ],
    type: 'object'
)]
class JobListingResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id'                  => $this->id,
            'title'               => $this->title,
            'slug'                => $this->slug,
            'description'         => $this->description,
            'requirements'        => $this->requirements,
            'responsibilities'    => $this->responsibilities,
            'benefits'            => $this->benefits,
            'job_type'            => $this->job_type instanceof \BackedEnum ? $this->job_type->value : $this->job_type,
            'experience_level'    => $this->experience_level instanceof \BackedEnum ? $this->experience_level->value : $this->experience_level,
            'status'              => $this->status instanceof \BackedEnum ? $this->status->value : $this->status,
            'location'            => $this->location,
            'city'                => $this->city,
            'country'             => $this->country,
            'is_remote'           => $this->is_remote,
            'salary'              => $this->when($this->is_salary_visible, [
                'min'      => $this->salary_min,
                'max'      => $this->salary_max,
                'currency' => $this->salary_currency,
                'period'   => $this->salary_period,
            ]),
            'deadline_at'         => $this->deadline_at?->toDateString(),
            'is_featured'         => $this->is_featured,
            'is_urgent'           => $this->is_urgent,
            'tags'                => $this->tags ?? [],
            'views_count'         => $this->views_count,
            'applications_count'  => $this->applications_count,
            'published_at'        => $this->published_at?->toISOString(),
            'created_at'          => $this->created_at->toISOString(),
            'updated_at'          => $this->updated_at->toISOString(),
            // Relations
            'company'             => new CompanyResource($this->whenLoaded('company')),
            'category'            => new CategoryResource($this->whenLoaded('category')),
            'has_applied'         => $this->when(
                $request->user()?->isJobSeeker(),
                fn() => $this->applications->where('user_id', $request->user()?->id)->isNotEmpty()
            ),
        ];
    }
}