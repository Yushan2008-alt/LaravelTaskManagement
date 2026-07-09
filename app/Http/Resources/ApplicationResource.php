<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ApplicationResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id'                 => $this->id,
            'job_listing_id'     => $this->job_listing_id,
            'user_id'            => $this->user_id,
            'status'             => $this->status instanceof \BackedEnum ? $this->status->value : $this->status,
            'cover_letter_text'  => $this->cover_letter_text,
            'expected_salary'    => $this->expected_salary,
            'availability'       => $this->availability,
            'notes'              => $this->when($request->user()?->isAdmin() || $request->user()?->isCompany(), $this->notes),
            'applicant_notes'    => $this->when($request->user()?->id === $this->user_id, $this->applicant_notes),
            'rejection_reason'   => $this->when(
                in_array($this->status?->value ?? $this->status, ['rejected']),
                $this->rejection_reason
            ),
            'resume_url'         => $this->cvFile ? url("/api/v1/applications/{$this->id}/resume") : null,
            'cover_letter_url'   => $this->cover_letter_path ? url("/api/v1/applications/{$this->id}/resume") : null,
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