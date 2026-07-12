<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use OpenApi\Attributes as OA;

#[OA\Schema(
    schema: 'CompanyResource',
    title: 'Company Resource',
    description: 'Company resource representation',
    properties: [
        new OA\Property(property: 'id', type: 'integer', format: 'int64', example: 1),
        new OA\Property(property: 'user_id', type: 'integer', format: 'int64', example: 1),
        new OA\Property(property: 'name', type: 'string', example: 'TechCorp Indonesia'),
        new OA\Property(property: 'slug', type: 'string', example: 'techcorp-indonesia'),
        new OA\Property(property: 'logo', type: 'string', format: 'uri', nullable: true, example: 'https://api.example.com/api/v1/companies/1/logo'),
        new OA\Property(property: 'description', type: 'string', nullable: true, example: 'A leading technology company...'),
        new OA\Property(property: 'website', type: 'string', format: 'uri', nullable: true, example: 'https://techcorp.example.com'),
        new OA\Property(property: 'industry', type: 'string', nullable: true, example: 'Information Technology'),
        new OA\Property(property: 'company_size', type: 'string', nullable: true, example: '51-200'),
        new OA\Property(property: 'founded_year', type: 'integer', nullable: true, example: 2010),
        new OA\Property(property: 'location', type: 'string', nullable: true, example: 'Jl. Sudirman No. 123'),
        new OA\Property(property: 'city', type: 'string', nullable: true, example: 'Jakarta'),
        new OA\Property(property: 'country', type: 'string', nullable: true, example: 'Indonesia'),
        new OA\Property(property: 'email', type: 'string', format: 'email', nullable: true, example: 'hr@techcorp.example.com'),
        new OA\Property(property: 'phone', type: 'string', nullable: true, example: '+62215551234'),
        new OA\Property(property: 'status', type: 'string', enum: ['pending', 'approved', 'rejected', 'suspended'], example: 'approved'),
        new OA\Property(property: 'is_verified', type: 'boolean', example: true),
        new OA\Property(property: 'verified_at', type: 'string', format: 'date-time', nullable: true, example: '2024-01-10T08:00:00Z'),
        new OA\Property(property: 'rejection_reason', type: 'string', nullable: true, example: 'Incomplete documentation'),
        new OA\Property(property: 'created_at', type: 'string', format: 'date-time', example: '2024-01-01T00:00:00Z'),
        new OA\Property(property: 'updated_at', type: 'string', format: 'date-time', example: '2024-01-15T10:30:00Z'),
        new OA\Property(property: 'owner', ref: '#/components/schemas/UserResource', nullable: true),
        new OA\Property(property: 'job_listings_count', type: 'integer', nullable: true, example: 5),
    ],
    type: 'object'
)]
class CompanyResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id'               => $this->id,
            'user_id'          => $this->user_id,
            'name'             => $this->name,
            'slug'             => $this->slug,
            'logo'             => $this->logo ? url("/api/v1/companies/{$this->id}/logo") : null,
            'description'      => $this->description,
            'website'          => $this->website,
            'industry'         => $this->industry,
            'company_size'     => $this->company_size,
            'founded_year'     => $this->founded_year,
            'location'         => $this->location,
            'city'             => $this->city,
            'country'          => $this->country,
            'email'            => $this->when(
                $request->user()?->isAdmin() || $request->user()?->id === $this->user_id,
                $this->email
            ),
            'phone'            => $this->when(
                $request->user()?->isAdmin() || $request->user()?->id === $this->user_id,
                $this->phone
            ),
            'status'           => $this->status,
            'is_verified'      => $this->is_verified,
            'verified_at'      => $this->verified_at?->toISOString(),
            'rejection_reason' => $this->when(
                $request->user()?->isAdmin(),
                $this->rejection_reason
            ),
            'created_at'       => $this->created_at->toISOString(),
            'updated_at'       => $this->updated_at->toISOString(),
            // Conditional
            'owner'            => new UserResource($this->whenLoaded('user')),
            'job_listings_count' => $this->whenCounted('jobListings'),
        ];
    }
}