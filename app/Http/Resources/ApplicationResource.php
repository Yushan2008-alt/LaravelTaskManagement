<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use OpenApi\Attributes as OA;

#[OA\Schema(
    schema: 'ApplicationResource',
    title: 'Application Resource',
    description: 'Job application resource representation',
    properties: [
        new OA\Property(property: 'id', type: 'integer', format: 'int64', example: 1),
        new OA\Property(property: 'job_listing_id', type: 'integer', format: 'int64', example: 1),
        new OA\Property(property: 'user_id', type: 'integer', format: 'int64', example: 1),
        new OA\Property(property: 'status', type: 'string', enum: ['pending', 'reviewing', 'shortlisted', 'rejected', 'accepted', 'withdrawn'], example: 'pending'),
        new OA\Property(property: 'cover_letter', type: 'string', nullable: true, example: 'I am very interested in this position...'),
        new OA\Property(property: 'expected_salary', type: 'integer', nullable: true, example: 20000000),
        new OA\Property(property: 'availability', type: 'string', nullable: true, example: 'immediate'),
        new OA\Property(property: 'notes', type: 'string', nullable: true, description: 'Employer notes (internal)', example: 'Good candidate, schedule interview'),
        new OA\Property(property: 'applicant_notes', type: 'string', nullable: true, description: 'Applicant additional notes', example: 'Available for interview next week'),
        new OA\Property(property: 'rejection_reason', type: 'string', nullable: true, example: 'Position filled'),
        new OA\Property(property: 'resume_url', type: 'string', format: 'uri', nullable: true, example: 'https://api.example.com/api/v1/applications/1/resume'),
        new OA\Property(property: 'cover_letter_url', type: 'string', format: 'uri', nullable: true, example: 'https://api.example.com/api/v1/applications/1/cover-letter'),
        new OA\Property(property: 'reviewed_at', type: 'string', format: 'date-time', nullable: true, example: '2024-01-16T10:00:00Z'),
        new OA\Property(property: 'shortlisted_at', type: 'string', format: 'date-time', nullable: true, example: '2024-01-17T14:00:00Z'),
        new OA\Property(property: 'rejected_at', type: 'string', format: 'date-time', nullable: true, example: '2024-01-18T09:00:00Z'),
        new OA\Property(property: 'accepted_at', type: 'string', format: 'date-time', nullable: true, example: '2024-01-20T11:00:00Z'),
        new OA\Property(property: 'withdrawn_at', type: 'string', format: 'date-time', nullable: true, example: '2024-01-19T16:00:00Z'),
        new OA\Property(property: 'created_at', type: 'string', format: 'date-time', example: '2024-01-15T10:30:00Z'),
        new OA\Property(property: 'updated_at', type: 'string', format: 'date-time', example: '2024-01-16T10:00:00Z'),
        new OA\Property(property: 'applicant', ref: '#/components/schemas/UserResource', nullable: true),
        new OA\Property(property: 'job', ref: '#/components/schemas/JobListingResource', nullable: true),
    ],
    type: 'object'
)]
class ApplicationResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id'                 => $this->id,
            'job_listing_id'     => $this->job_listing_id,
            'user_id'            => $this->user_id,
            'status'             => $this->status instanceof \BackedEnum ? $this->status->value : $this->status,
            'cover_letter'       => $this->cover_letter,
            'expected_salary'    => $this->expected_salary,
            'availability'       => $this->availability,
            'notes'              => $this->when($request->user()?->isAdmin() || $request->user()?->isCompany(), $this->notes),
            'applicant_notes'    => $this->when($request->user()?->id === $this->user_id, $this->applicant_notes),
            'rejection_reason'   => $this->when(
                in_array($this->status?->value ?? $this->status, ['rejected']),
                $this->rejection_reason
            ),
            'resume_url'         => $this->cvFile ? url("/api/v1/applications/{$this->id}/resume") : null,
            'cover_letter_url'   => $this->cover_letter_path ? url("/api/v1/applications/{$this->id}/cover-letter") : null,
            'reviewed_at'        => $this->reviewed_at?->toISOString(),
            'shortlisted_at'     => $this->shortlisted_at?->toISOString(),
            'rejected_at'        => $this->rejected_at?->toISOString(),
            'accepted_at'        => $this->accepted_at?->toISOString(),
            'withdrawn_at'       => $this->withdrawn_at?->toISOString(),
            'created_at'         => $this->created_at->toISOString(),
            'updated_at'         => $this->updated_at->toISOString(),
            // Relations
            'applicant'          => new UserResource($this->whenLoaded('user')),
            'job'                => new JobListingResource($this->whenLoaded('jobListing')),
        ];
    }
}