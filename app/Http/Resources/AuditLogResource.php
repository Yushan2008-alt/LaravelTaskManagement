<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use OpenApi\Attributes as OA;

#[OA\Schema(
    schema: 'AuditLogResource',
    title: 'Audit Log Resource',
    description: 'Audit log entry resource representation',
    properties: [
        new OA\Property(property: 'id', type: 'integer', format: 'int64', example: 1),
        new OA\Property(property: 'user_id', type: 'integer', format: 'int64', nullable: true, example: 1),
        new OA\Property(property: 'action', type: 'string', example: 'job_created'),
        new OA\Property(property: 'description', type: 'string', nullable: true, example: 'Job listing created: Senior PHP Developer'),
        new OA\Property(property: 'model_type', type: 'string', nullable: true, example: 'App\Models\JobListing'),
        new OA\Property(property: 'model_id', type: 'integer', format: 'int64', nullable: true, example: 1),
        new OA\Property(property: 'old_values', type: 'object', nullable: true, example: '{}'),
        new OA\Property(property: 'new_values', type: 'object', nullable: true, example: '{"title": "Senior PHP Developer"}'),
        new OA\Property(property: 'ip_address', type: 'string', nullable: true, example: '192.168.1.1'),
        new OA\Property(property: 'user_agent', type: 'string', nullable: true, example: 'Mozilla/5.0...'),
        new OA\Property(property: 'url', type: 'string', format: 'uri', nullable: true, example: 'https://api.example.com/api/v1/jobs'),
        new OA\Property(property: 'method', type: 'string', nullable: true, example: 'POST'),
        new OA\Property(property: 'created_at', type: 'string', format: 'date-time', nullable: true, example: '2024-01-15T10:30:00Z'),
        new OA\Property(property: 'user', ref: '#/components/schemas/UserResource', nullable: true),
    ],
    type: 'object'
)]
class AuditLogResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id'          => $this->id,
            'user_id'     => $this->user_id,
            'action'      => $this->action,
            'description' => $this->description,
            'model_type'  => $this->model_type,
            'model_id'    => $this->model_id,
            'old_values'  => $this->old_values,
            'new_values'  => $this->new_values,
            'ip_address'  => $this->ip_address,
            'user_agent'  => $this->user_agent,
            'url'         => $this->url,
            'method'      => $this->method,
            'created_at'  => $this->created_at?->toISOString(),
            // Relations
            'user'        => new UserResource($this->whenLoaded('user')),
        ];
    }
}