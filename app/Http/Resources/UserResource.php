<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use OpenApi\Attributes as OA;

#[OA\Schema(
    schema: 'UserResource',
    title: 'User Resource',
    description: 'User resource representation',
    properties: [
        new OA\Property(property: 'id', type: 'integer', format: 'int64', example: 1),
        new OA\Property(property: 'name', type: 'string', example: 'John Doe'),
        new OA\Property(property: 'email', type: 'string', format: 'email', example: 'john@example.com'),
        new OA\Property(property: 'role', type: 'string', enum: ['job_seeker', 'company', 'admin'], example: 'job_seeker'),
        new OA\Property(property: 'phone', type: 'string', nullable: true, example: '+628123456789'),
        new OA\Property(property: 'avatar', type: 'string', format: 'uri', nullable: true, example: 'https://example.com/storage/avatars/avatar.png'),
        new OA\Property(property: 'is_active', type: 'boolean', example: true),
        new OA\Property(property: 'status', type: 'string', example: 'active'),
        new OA\Property(property: 'last_login_at', type: 'string', format: 'date-time', nullable: true, example: '2024-01-15T10:30:00Z'),
        new OA\Property(property: 'email_verified_at', type: 'string', format: 'date-time', nullable: true, example: '2024-01-10T08:00:00Z'),
        new OA\Property(property: 'created_at', type: 'string', format: 'date-time', example: '2024-01-10T08:00:00Z'),
        new OA\Property(property: 'updated_at', type: 'string', format: 'date-time', example: '2024-01-15T10:30:00Z'),
        new OA\Property(property: 'company', ref: '#/components/schemas/CompanyResource', nullable: true),
    ],
    type: 'object'
)]
class UserResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id'         => $this->id,
            'name'       => $this->name,
            'email'      => $this->email,
            'role'       => $this->role instanceof \BackedEnum ? $this->role->value : $this->role,
            'phone'      => $this->when(
                $request->user()?->id === $this->id || $request->user()?->isAdmin(),
                fn() => $this->phone
            ),
            'avatar'     => $this->avatar ? asset('storage/' . $this->avatar) : null,
            'is_active'  => $this->is_active,
            'status'     => $this->status,
            'last_login_at'    => $this->last_login_at?->toISOString(),
            'email_verified_at'=> $this->email_verified_at?->toISOString(),
            'created_at' => $this->created_at->toISOString(),
            'updated_at' => $this->updated_at->toISOString(),
            // Conditional relations
            'company'    => new CompanyResource($this->whenLoaded('company')),
        ];
    }
}