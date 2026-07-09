<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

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