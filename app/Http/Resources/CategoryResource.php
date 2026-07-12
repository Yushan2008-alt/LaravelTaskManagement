<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use OpenApi\Attributes as OA;

#[OA\Schema(
    schema: 'CategoryResource',
    title: 'Category Resource',
    description: 'Job category resource representation',
    properties: [
        new OA\Property(property: 'id', type: 'integer', format: 'int64', example: 1),
        new OA\Property(property: 'name', type: 'string', example: 'Software Development'),
        new OA\Property(property: 'slug', type: 'string', example: 'software-development'),
        new OA\Property(property: 'description', type: 'string', nullable: true, example: 'Software development and engineering roles'),
        new OA\Property(property: 'icon', type: 'string', nullable: true, example: 'code'),
        new OA\Property(property: 'is_active', type: 'boolean', example: true),
        new OA\Property(property: 'jobs_count', type: 'integer', nullable: true, example: 25),
        new OA\Property(property: 'created_at', type: 'string', format: 'date-time', example: '2024-01-01T00:00:00Z'),
    ],
    type: 'object'
)]
class CategoryResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id'          => $this->id,
            'name'        => $this->name,
            'slug'        => $this->slug,
            'description' => $this->description,
            'icon'        => $this->icon,
            'is_active'   => $this->is_active,
            'jobs_count'  => $this->jobs_count,
            'created_at'  => $this->created_at->toISOString(),
        ];
    }
}